<?php
session_start();

// 1. 資料庫連線設定（XAMPP 預設：root、無密碼、資料庫 testdb）
$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("資料庫連線失敗: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// 2. 處理登出
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

$toastMsg = "";
$authMsg = "";
$authMsgType = "";
$showModal = false;
$isLogin = isset($_SESSION["user_id"]);
$myRole = $_SESSION["role"] ?? "";
$myId = $_SESSION["user_id"] ?? "";

// 幫主辦找到自己的 organizer 編號（沒有就用 O01）
function myOrganizerId($conn, $myId) {
    if ($myId === "") return "O01";
    $s = $conn->prepare("SELECT o_id FROM organizer WHERE user_id = ? LIMIT 1");
    $s->bind_param("s", $myId);
    $s->execute();
    $r = $s->get_result();
    $oid = "O01";
    if ($r->num_rows > 0) $oid = $r->fetch_assoc()["o_id"];
    $s->close();
    return $oid;
}

// 檢查這場活動是不是登入主辦自己建立的（沒登入 / 不是主辦就回 false）
function isMyEvent($conn, $myId, $myRole, $e_id) {
    if ($myRole !== "organizer" || $e_id === "") return false;
    $s = $conn->prepare("SELECT o_id FROM event WHERE e_id = ? LIMIT 1");
    $s->bind_param("s", $e_id);
    $s->execute();
    $r = $s->get_result();
    if ($r->num_rows === 0) { $s->close(); return false; }
    $ok = ($r->fetch_assoc()["o_id"] === myOrganizerId($conn, $myId));
    $s->close();
    return $ok;
}

// 3. 處理所有表單 POST 動作
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // --- A. 會員登入與註冊（註冊分 主辦 / 參加） ---
    if (isset($_POST["auth_action"])) {
        $showModal = true;
        $action = $_POST["auth_action"];

        if ($action === "login") {
            $uid = trim($_POST["login_user"] ?? "");
            $pwd = trim($_POST["login_pass"] ?? "");
            $stmt = $conn->prepare("SELECT password, gmail, role FROM member WHERE user_id = ?");
            $stmt->bind_param("s", $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res->num_rows > 0) {
                $row = $res->fetch_assoc();
                if (password_verify($pwd, $row["password"])) { // 整合 GitHub 版：密碼雜湊驗證，不存明文
                    $_SESSION["user_id"] = $uid;
                    $_SESSION["gmail"] = $row["gmail"];
                    $_SESSION["role"] = $row["role"];
                    $myId = $uid;
                    $myRole = $row["role"];
                    $isLogin = true;
                    $showModal = false;
                } else {
                    $authMsg = "密碼錯誤！";
                    $authMsgType = "error";
                }
            } else {
                $authMsg = "查無此 User ID，請先註冊！";
                $authMsgType = "error";
            }
            $stmt->close();
        } elseif ($action === "register") {
            $uid = trim($_POST["reg_user"] ?? "");
            $pwd = trim($_POST["reg_pass"] ?? "");
            $gmail = trim($_POST["reg_gmail"] ?? "");
            $role = ($_POST["reg_role"] ?? "participant") === "organizer" ? "organizer" : "participant";
            $check = $conn->prepare("SELECT user_id FROM member WHERE user_id = ?");
            $check->bind_param("s", $uid);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $authMsg = "此 User ID 已被使用！";
                $authMsgType = "error";
            } else {
                $pwdHash = password_hash($pwd, PASSWORD_DEFAULT); // 整合 GitHub 版：註冊時雜湊密碼
                $ins = $conn->prepare("INSERT INTO member (user_id, password, gmail, role) VALUES (?, ?, ?, ?)");
                $ins->bind_param("ssss", $uid, $pwdHash, $gmail, $role);
                if ($ins->execute()) {
                    // 註冊成主辦時，順便建立一筆 organizer，o_id 就是帳號
                    if ($role === "organizer") {
                        $og = $conn->prepare("INSERT IGNORE INTO organizer (o_id, o_name, user_id) VALUES (?, ?, ?)");
                        $og->bind_param("sss", $uid, $uid, $uid);
                        $og->execute();
                        $og->close();
                    }
                    $authMsg = "🎉 註冊成功！請切換至登入分頁登入。";
                    $authMsgType = "success";
                }
                $ins->close();
            }
            $check->close();
        }
    }

    // --- B. 主辦建立新活動（只有主辦可以） ---
    if (isset($_POST["add_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以建立活動，請先用主辦帳號登入。";
        } else {
            $e_id = trim($_POST["e_id"]);
            $e_name = trim($_POST["e_name"]);
            $e_date = $_POST["e_date"];
            $e_p_num = intval($_POST["e_p_num"]);
            $o_id = myOrganizerId($conn, $myId);
            $is_public = isset($_POST["is_public"]) ? 1 : 0;
            $secret_key = trim($_POST["secret_key"] ?? "");
            $target_duration = max(5, intval($_POST["target_duration_mins"] ?? 15)); // 整合 GitHub 版：推薦計分用
            $location_type = trim($_POST["location_type"] ?? "室內");
            if ($is_public === 1) $secret_key = "";
            if ($e_id !== "" && $e_name !== "") {
                if ($secret_key === "") {
                    $stmt = $conn->prepare("INSERT INTO event (e_id, e_name, e_date, e_p_num, o_id, is_public, secret_key, target_duration_mins, location_type) VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?)");
                    $stmt->bind_param("sssisiis", $e_id, $e_name, $e_date, $e_p_num, $o_id, $is_public, $target_duration, $location_type);
                } else {
                    $stmt = $conn->prepare("INSERT INTO event (e_id, e_name, e_date, e_p_num, o_id, is_public, secret_key, target_duration_mins, location_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssisisis", $e_id, $e_name, $e_date, $e_p_num, $o_id, $is_public, $secret_key, $target_duration, $location_type);
                }
                if ($stmt->execute()) {
                    $toastMsg = "✅ 已成功建立新活動：「" . htmlspecialchars($e_name) . "」！";
                } else {
                    $toastMsg = "❌ 建立活動失敗（活動編號可能重複）：" . $conn->error;
                }
                $stmt->close();
            }
        }
    }

    // --- C. 主辦修改活動 ---
    if (isset($_POST["edit_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以修改活動。";
        } else {
            $e_id = trim($_POST["e_id"]);
            $e_name = trim($_POST["e_name"]);
            $e_date = $_POST["e_date"];
            $e_p_num = intval($_POST["e_p_num"]);
            $o_id = myOrganizerId($conn, $myId);
            $is_public = isset($_POST["is_public"]) ? 1 : 0;
            $secret_key = trim($_POST["secret_key"] ?? "");
            $target_duration = max(5, intval($_POST["target_duration_mins"] ?? 15));
            $location_type = trim($_POST["location_type"] ?? "室內");
            if ($is_public === 1) $secret_key = "";
            if ($secret_key === "") {
                $stmt = $conn->prepare("UPDATE event SET e_name=?, e_date=?, e_p_num=?, is_public=?, secret_key=NULL, target_duration_mins=?, location_type=? WHERE e_id=? AND o_id=?");
                $stmt->bind_param("ssiisiss", $e_name, $e_date, $e_p_num, $is_public, $target_duration, $location_type, $e_id, $o_id);
            } else {
                $stmt = $conn->prepare("UPDATE event SET e_name=?, e_date=?, e_p_num=?, is_public=?, secret_key=?, target_duration_mins=?, location_type=? WHERE e_id=? AND o_id=?");
                $stmt->bind_param("ssiississ", $e_name, $e_date, $e_p_num, $is_public, $secret_key, $target_duration, $location_type, $e_id, $o_id);
            }
            if ($stmt->execute() && $stmt->affected_rows >= 0) {
                $toastMsg = "✅ 已更新活動：「" . htmlspecialchars($e_name) . "」！";
            } else {
                $toastMsg = "❌ 修改活動失敗：" . $conn->error;
            }
            $stmt->close();
        }
    }

    // --- D. 主辦刪除活動（底下的參與人、選的遊戲、評分會一起刪掉） ---
    if (isset($_POST["delete_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以刪除活動。";
        } else {
            $e_id = $_POST["e_id"];
            $o_id = myOrganizerId($conn, $myId);
            $stmt = $conn->prepare("DELETE FROM event WHERE e_id=? AND o_id=?");
            $stmt->bind_param("ss", $e_id, $o_id);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
                $toastMsg = "✅ 已刪除活動。";
            } else {
                $toastMsg = "❌ 刪除失敗：只能刪除自己建立的活動。";
            }
            $stmt->close();
        }
    }

    // --- E. 參加人自己報名參加活動（不再由主辦手動加人） ---
    if (isset($_POST["join_event"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再報名參加活動。";
        } else {
            $e_id = $_POST["join_e_id"];
            $p_id = $myId . "-" . $e_id;
            $chk = $conn->prepare("SELECT p_id FROM participant WHERE e_id=? AND user_id=?");
            $chk->bind_param("ss", $e_id, $myId);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $toastMsg = "⚠️ 你已經報名過這場活動了。";
            } else {
                $stmt = $conn->prepare("INSERT INTO participant (p_id, p_name, e_id, user_id) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $p_id, $myId, $e_id, $myId);
                if ($stmt->execute()) {
                    $toastMsg = "✅ 報名成功！主辦那邊已經可以看到你了。";
                } else {
                    $toastMsg = "❌ 報名失敗：" . $conn->error;
                }
                $stmt->close();
            }
            $chk->close();
        }
    }

    // --- F. 在遊戲圖鑑中將遊戲加入目前安排的活動（只有該活動的主辦可以） ---
    if (isset($_POST["assign_game_to_event"])) {
        $e_id = $_POST["assign_e_id"];
        $g_id = $_POST["assign_g_id"];
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入，才能把遊戲排進活動。";
        } elseif (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能把遊戲排進自己建立的活動。";
        } elseif ($e_id !== "" && $g_id !== "") {
            // 整合 GitHub 版：可選變體 + 遊玩順序；新 SQL 用講義寫法（逗號合併 + WHERE）
            $v_id = trim($_POST["assign_v_id"] ?? "");
            $play_order = max(1, intval($_POST["play_order"] ?? 1));
            if ($v_id !== "") {
                $vc = $conn->prepare("SELECT v.v_id FROM game_variant v, game g WHERE v.g_id = g.g_id AND v.v_id = ? AND g.g_id = ?");
                $vc->bind_param("ss", $v_id, $g_id);
                $vc->execute();
                if ($vc->get_result()->num_rows === 0) $v_id = "";
                $vc->close();
            }
            if ($v_id === "") {
                $stmt = $conn->prepare("INSERT INTO event_game (e_id, g_id, v_id, play_order) VALUES (?, ?, NULL, ?) ON DUPLICATE KEY UPDATE v_id=NULL, play_order=VALUES(play_order)");
                $stmt->bind_param("ssi", $e_id, $g_id, $play_order);
            } else {
                $stmt = $conn->prepare("INSERT INTO event_game (e_id, g_id, v_id, play_order) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE v_id=VALUES(v_id), play_order=VALUES(play_order)");
                $stmt->bind_param("sssi", $e_id, $g_id, $v_id, $play_order);
            }
            if ($stmt->execute()) {
                // 整合 GitHub 版：自動把遊戲預設道具複製到這場活動的道具清單（數量/備註可再改）
                $ap = $conn->prepare("INSERT IGNORE INTO event_prop (e_id, g_id, prop_name, quantity, note) SELECT ?, gp.g_id, p.prop_name, 1, '' FROM game_prop gp, prop p WHERE gp.prop_id = p.prop_id AND gp.g_id = ?");
                $ap->bind_param("ss", $e_id, $g_id);
                $ap->execute();
                $ap->close();
                $toastMsg = "🎯 已成功將該遊戲安排進活動清單中，所需道具也自動帶入活動道具清單！";
            }
            $stmt->close();
        }
    }

    // --- G. 從活動移除一個遊戲（只有該活動的主辦可以） ---
    if (isset($_POST["remove_game_from_event"])) {
        $e_id = $_POST["e_id"];
        $g_id = $_POST["g_id"];
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入。";
        } elseif (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能修改自己建立的活動。";
        } else {
            $stmt = $conn->prepare("DELETE FROM event_game WHERE e_id=? AND g_id=?");
            $stmt->bind_param("ss", $e_id, $g_id);
            $stmt->execute();
            $dp = $conn->prepare("DELETE FROM event_prop WHERE e_id=? AND g_id=?");
            $dp->bind_param("ss", $e_id, $g_id);
            $dp->execute();
            $dp->close();
            $toastMsg = "✅ 已從活動移除該遊戲，自動帶入的活動道具也一併清掉。";
            $stmt->close();
        }
    }

    // --- H. 新增遊戲變體（只有主辦可以） ---
    if (isset($_POST["add_variant"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入，才能新增遊戲變體。";
        } else {
        $v_id = trim($_POST["v_id"]);
        $v_name = trim($_POST["v_name"]);
        $v_rules = trim($_POST["v_rules"]);
        $g_id = $_POST["base_g_id"];
        $has_prop = isset($_POST["has_prop"]) ? 1 : 0;
        if ($v_id !== "" && $v_name !== "" && $g_id !== "") {
            $stmt = $conn->prepare("INSERT INTO game_variant (v_id, v_name, v_rules, g_id, has_prop) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssi", $v_id, $v_name, $v_rules, $g_id, $has_prop);
            if ($stmt->execute()) {
                $toastMsg = "🧬 已成功新增遊戲變體：「" . htmlspecialchars($v_name) . "」！";
            } else {
                $toastMsg = "❌ 新增變體失敗（編號可能重複）：" . $conn->error;
            }
            $stmt->close();
        }
        }
    }

    // --- I. 在活動頁新增道具並綁定到這場活動的某個遊戲（只有主辦可以） ---
    if (isset($_POST["add_prop_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入，才能新增道具。";
        } else {
        $prop_id = trim($_POST["prop_id"]);
        $prop_name = trim($_POST["prop_name"]);
        $bind_g_id = $_POST["bind_g_id"] ?? "";
        if ($prop_id !== "" && $prop_name !== "") {
            $stmt = $conn->prepare("INSERT INTO prop (prop_id, prop_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE prop_name=VALUES(prop_name)");
            $stmt->bind_param("ss", $prop_id, $prop_name);
            if ($stmt->execute()) {
                if ($bind_g_id !== "") {
                    $gp = $conn->prepare("INSERT IGNORE INTO game_prop (g_id, prop_id) VALUES (?, ?)");
                    $gp->bind_param("ss", $bind_g_id, $prop_id);
                    $gp->execute();
                    $gp->close();
                    $ev_id = trim($_POST["e_id"] ?? "");
                    if ($ev_id !== "" && isMyEvent($conn, $myId, $myRole, $ev_id)) {
                        $ep = $conn->prepare("INSERT IGNORE INTO event_prop (e_id, g_id, prop_name, quantity, note) VALUES (?, ?, ?, 1, '')");
                        $ep->bind_param("sss", $ev_id, $bind_g_id, $prop_name);
                        $ep->execute();
                        $ep->close();
                    }
                }
                $toastMsg = "🧰 已成功新增道具：「" . htmlspecialchars($prop_name) . "」！";
            } else {
                $toastMsg = "❌ 新增道具失敗：" . $conn->error;
            }
            $stmt->close();
        }
        }
    }

    // --- J. 修改道具名稱（只有主辦可以） ---
    if (isset($_POST["rename_prop"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入。";
        } else {
        $prop_id = $_POST["prop_id"];
        $prop_name = trim($_POST["prop_name"]);
        if ($prop_name !== "") {
            $stmt = $conn->prepare("UPDATE prop SET prop_name=? WHERE prop_id=?");
            $stmt->bind_param("ss", $prop_name, $prop_id);
            $stmt->execute();
            $toastMsg = "✅ 已更新道具名稱。";
            $stmt->close();
        }
        }
    }

    // --- K. 移除某個遊戲和道具的綁定（只有主辦可以） ---
    if (isset($_POST["remove_prop_binding"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入。";
        } else {
        $g_id = $_POST["g_id"];
        $prop_id = $_POST["prop_id"];
        $stmt = $conn->prepare("DELETE FROM game_prop WHERE g_id=? AND prop_id=?");
        $stmt->bind_param("ss", $g_id, $prop_id);
        $stmt->execute();
        $toastMsg = "✅ 已移除該道具綁定。";
        $stmt->close();
        }
    }

    // --- L. 活動評分（保底）：一個人對一場活動只能留一次，再評就更新 ---
    if (isset($_POST["add_event_rating"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再評分。";
        } else {
            $e_id = $_POST["e_id"];
            $score = intval($_POST["score"]);
            if ($score < 1) $score = 1;
            if ($score > 5) $score = 5;
            $comment = trim($_POST["comment"] ?? "");
            $stmt = $conn->prepare("INSERT INTO event_rating (e_id, user_id, score, comment) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score=VALUES(score), comment=VALUES(comment)");
            $stmt->bind_param("ssis", $e_id, $myId, $score, $comment);
            if ($stmt->execute()) {
                $toastMsg = "✅ 活動評分已送出，謝謝你的回饋！";
            } else {
                $toastMsg = "❌ 評分失敗：" . $conn->error;
            }
            $stmt->close();
        }
    }

    // --- M. 遊戲評分（理想）：一個人對一場活動裡的一個遊戲只能留一次 ---
    if (isset($_POST["add_game_rating"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再評分。";
        } else {
            $g_id = $_POST["g_id"];
            $e_id = $_POST["e_id"] ?? "";
            if ($e_id === "") $e_id = null;
            $score = intval($_POST["score"]);
            if ($score < 1) $score = 1;
            if ($score > 5) $score = 5;
            $comment = trim($_POST["comment"] ?? "");
            $stmt = $conn->prepare("INSERT INTO game_rating (g_id, e_id, user_id, score, comment) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score=VALUES(score), comment=VALUES(comment)");
            $stmt->bind_param("sssis", $g_id, $e_id, $myId, $score, $comment);
            if ($stmt->execute()) {
                $toastMsg = "✅ 遊戲評分已送出，謝謝你的回饋！";
            } else {
                $toastMsg = "❌ 評分失敗：" . $conn->error;
            }
            $stmt->close();
        }
    }
    // --- N. 整合 GitHub 版：修改活動道具數量/備註、刪除活動道具（只有該活動主辦） ---
    if (isset($_POST["update_event_prop"])) {
        $e_id = $_POST["e_id"] ?? "";
        if (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能修改自己建立的活動的道具。";
        } else {
            $stmt = $conn->prepare("UPDATE event_prop SET quantity=?, note=? WHERE id=? AND e_id=?");
            $qty = max(1, intval($_POST["quantity"] ?? 1));
            $note = trim($_POST["note"] ?? "");
            $epid = intval($_POST["event_prop_id"] ?? 0);
            $stmt->bind_param("isis", $qty, $note, $epid, $e_id);
            $stmt->execute();
            $stmt->close();
            $toastMsg = "✅ 已更新活動道具數量/備註。";
        }
    }
    if (isset($_POST["delete_event_prop"])) {
        $e_id = $_POST["e_id"] ?? "";
        if (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能修改自己建立的活動的道具。";
        } else {
            $stmt = $conn->prepare("DELETE FROM event_prop WHERE id=? AND e_id=?");
            $epid = intval($_POST["event_prop_id"] ?? 0);
            $stmt->bind_param("is", $epid, $e_id);
            $stmt->execute();
            $stmt->close();
            $toastMsg = "✅ 已刪除該活動道具。";
        }
    }

    // --- O. 整合 GitHub 版概念：收藏遊戲（登入後可收藏/取消） ---
    if (isset($_POST["toggle_favorite"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再收藏遊戲。";
        } else {
            $g_id = $_POST["g_id"] ?? "";
            $chk = $conn->prepare("SELECT g_id FROM game_favorite WHERE user_id=? AND g_id=?");
            $chk->bind_param("ss", $myId, $g_id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $d = $conn->prepare("DELETE FROM game_favorite WHERE user_id=? AND g_id=?");
                $d->bind_param("ss", $myId, $g_id); $d->execute(); $d->close();
                $toastMsg = "已取消收藏。";
            } else {
                $i = $conn->prepare("INSERT IGNORE INTO game_favorite (user_id, g_id) VALUES (?, ?)");
                $i->bind_param("ss", $myId, $g_id); $i->execute(); $i->close();
                $toastMsg = "⭐ 已收藏這個遊戲。";
            }
            $chk->close();
        }
    }
}

$page = isset($_GET['page']) ? $_GET['page'] : 'home';
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PARTY LAB 團康遊戲推薦與活動策劃系統</title>
<style>
  :root {
    --bg-dark: #0f172a;
    --bg-card: #1e293b;
    --bg-card-hover: #273549;
    --primary: #f59e0b;
    --primary-hover: #d97706;
    --accent: #38bdf8;
    --purple: #c084fc;
    --success: #10b981;
    --text-main: #f8fafc;
    --text-muted: #94a3b8;
    --border: #334155;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: "Microsoft JhengHei", "Segoe UI", sans-serif; background-color: var(--bg-dark); color: var(--text-main); min-height: 100vh; display: flex; flex-direction: column; }
  header { background-color: rgba(15, 23, 42, 0.96); border-bottom: 1px solid var(--border); padding: 0 36px; height: 70px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
  .brand { display: flex; align-items: center; gap: 12px; text-decoration: none; color: var(--text-main); }
  .brand-icon { font-size: 28px; }
  .brand-title { font-size: 20px; font-weight: 800; letter-spacing: 1px; color: var(--primary); }
  .brand-sub { font-size: 12px; color: var(--text-muted); display: block; }
  nav.main-menu { display: flex; gap: 8px; flex-wrap: wrap; }
  nav.main-menu a { text-decoration: none; color: var(--text-muted); font-size: 14px; font-weight: 600; padding: 8px 16px; border-radius: 8px; transition: all 0.2s; }
  nav.main-menu a:hover { color: var(--text-main); background-color: var(--bg-card); }
  nav.main-menu a.active { background-color: var(--primary); color: #0f172a; font-weight: 700; }
  .auth-area { display: flex; align-items: center; gap: 12px; }
  .user-badge { background: var(--bg-card); border: 1px solid var(--border); padding: 6px 14px; border-radius: 99px; font-size: 13px; color: var(--accent); }
  .btn-login { background: transparent; border: 1.5px solid var(--primary); color: var(--primary); padding: 7px 18px; border-radius: 8px; font-weight: 700; cursor: pointer; }
  .btn-login:hover { background: var(--primary); color: #0f172a; }
  .btn-logout { color: var(--text-muted); text-decoration: none; font-size: 13px; }
  .toast { background: rgba(16, 185, 129, 0.15); border-bottom: 1px solid var(--success); color: #6ee7b7; padding: 12px 36px; text-align: center; font-weight: 600; font-size: 14px; }
  .hero { height: 340px; background: linear-gradient(to right, rgba(15, 23, 42, 0.92) 35%, rgba(15, 23, 42, 0.45) 100%), url('https://images.unsplash.com/photo-1610890716171-6b1bb98ffd09?auto=format&fit=crop&w=1600&q=80') center/cover no-repeat; display: flex; align-items: center; padding: 0 60px; border-bottom: 1px solid var(--border); }
  .hero-content { max-width: 620px; }
  .hero-tag { display: inline-block; background: rgba(245, 158, 11, 0.15); color: var(--primary); border: 1px solid rgba(245, 158, 11, 0.4); padding: 4px 12px; border-radius: 99px; font-size: 12px; font-weight: 700; margin-bottom: 14px; }
  .hero h1 { font-size: 34px; line-height: 1.3; margin-bottom: 14px; }
  .hero p { color: #cbd5e1; font-size: 15px; line-height: 1.6; margin-bottom: 24px; }
  .btn-primary { background: var(--primary); color: #0f172a; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 700; font-size: 14px; border: none; cursor: pointer; display: inline-block; }
  .btn-primary:hover { background: var(--primary-hover); }
  .btn-secondary { background: rgba(255,255,255,0.1); color: var(--text-main); border: 1px solid rgba(255,255,255,0.2); padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 14px; }
  .btn-secondary:hover { background: rgba(255,255,255,0.18); }
  .btn-danger { background: transparent; color: #f87171; border: 1px solid #f87171; padding: 7px 14px; border-radius: 8px; font-size: 13px; cursor: pointer; }
  main { max-width: 1200px; width: 100%; margin: 32px auto; padding: 0 24px; flex: 1; }
  .section-title { font-size: 22px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
  .section-title span { color: var(--primary); }
  .menu-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 22px; }
  .menu-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 26px; text-decoration: none; color: var(--text-main); transition: all 0.25s ease; display: flex; flex-direction: column; justify-content: space-between; }
  .menu-card:hover { transform: translateY(-4px); background: var(--bg-card-hover); border-color: var(--primary); }
  .card-icon { font-size: 34px; margin-bottom: 14px; }
  .menu-card h3 { font-size: 19px; margin-bottom: 10px; color: var(--primary); }
  .menu-card p { font-size: 13.5px; color: var(--text-muted); line-height: 1.6; margin-bottom: 18px; }
  .card-fields { font-size: 12px; font-family: Consolas, monospace; background: rgba(15, 23, 42, 0.6); padding: 8px 10px; border-radius: 6px; color: #cbd5e1; }
  .filter-panel { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 20px 24px; margin-bottom: 24px; }
  .filter-row { display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end; }
  .filter-item { display: flex; flex-direction: column; gap: 6px; min-width: 180px; }
  .filter-item label { font-size: 13px; color: #cbd5e1; font-weight: 600; }
  select, textarea, input[type="text"], input[type="number"], input[type="date"], input[type="password"], input[type="email"] { background: var(--bg-dark); border: 1px solid var(--border); color: #fff; padding: 9px 12px; border-radius: 7px; font-size: 14px; font-family: inherit; }
  .game-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 22px; }
  .game-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 22px; display: flex; flex-direction: column; justify-content: space-between; }
  .game-card.recommended { border: 2px solid var(--primary); box-shadow: 0 0 20px rgba(245, 158, 11, 0.15); background: linear-gradient(180deg, rgba(245, 158, 11, 0.08) 0%, var(--bg-card) 45%); }
  .rec-badge { display: inline-block; background: var(--primary); color: #0f172a; font-size: 12px; font-weight: 800; padding: 4px 10px; border-radius: 6px; margin-bottom: 10px; }
  .badges { display: flex; gap: 6px; flex-wrap: wrap; margin: 10px 0 14px; }
  .badge { font-size: 12px; padding: 3px 9px; border-radius: 99px; background: rgba(15, 23, 42, 0.7); border: 1px solid var(--border); color: #cbd5e1; }
  .badge-no-prop { border-color: #10b981; color: #6ee7b7; background: rgba(16, 185, 129, 0.12); }
  .badge-has-prop { border-color: #38bdf8; color: #7dd3fc; background: rgba(56, 189, 248, 0.12); }
  .variant-box { background: rgba(192, 132, 252, 0.07); border: 1px solid rgba(192, 132, 252, 0.35); border-radius: 8px; padding: 12px 14px; margin-top: 12px; }
  .variant-box-title { font-size: 12.5px; font-weight: 700; color: var(--purple); margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
  .variant-item { font-size: 12.5px; color: #e2e8f0; padding: 6px 0; border-top: 1px dashed rgba(192, 132, 252, 0.25); line-height: 1.5; }
  .variant-item:first-of-type { border-top: none; padding-top: 0; }
  details { background: rgba(15, 23, 42, 0.45); border: 1px solid var(--border); border-radius: 8px; padding: 10px 14px; margin-top: 10px; }
  details summary { cursor: pointer; font-weight: 700; font-size: 13.5px; color: var(--accent); }
  .organizer-banner { background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); border: 1px solid var(--primary); border-radius: 12px; padding: 22px 26px; margin-bottom: 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px; }
  .two-col-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(460px, 1fr)); gap: 24px; }
  .box-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 24px; }
  .box-header { border-bottom: 1px solid var(--border); padding-bottom: 14px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; }
  .sub-section { background: rgba(15, 23, 42, 0.45); border: 1px solid var(--border); border-radius: 10px; padding: 16px; margin-bottom: 16px; }
  .sub-section:last-child { margin-bottom: 0; }
  .sub-title { font-size: 14px; font-weight: 700; color: var(--accent); margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; }
  .item-list { list-style: none; margin-bottom: 12px; }
  .item-list li { padding: 8px 12px; background: var(--bg-card); border: 1px solid rgba(51, 65, 85, 0.7); border-radius: 7px; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center; font-size: 13.5px; }
  table.data-table { width: 100%; border-collapse: collapse; background: var(--bg-card); border-radius: 12px; overflow: hidden; }
  table.data-table th, table.data-table td { padding: 14px 18px; text-align: left; border-bottom: 1px solid var(--border); font-size: 14px; }
  table.data-table th { background: rgba(15, 23, 42, 0.8); color: var(--primary); }
  .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0, 0, 0, 0.75); z-index: 999; align-items: center; justify-content: center; }
  .modal-overlay.open { display: flex; }
  .modal-box { background: var(--bg-card); border: 1px solid var(--border); width: 100%; max-width: 420px; border-radius: 14px; padding: 28px; position: relative; }
  .modal-close { position: absolute; top: 16px; right: 18px; background: none; border: none; color: var(--text-muted); font-size: 22px; cursor: pointer; }
  .tabs { display: flex; border-bottom: 1px solid var(--border); margin-bottom: 20px; }
  .tab-btn { flex: 1; padding: 10px; background: none; border: none; color: var(--text-muted); font-size: 15px; font-weight: 700; cursor: pointer; border-bottom: 2px solid transparent; }
  .tab-btn.active { color: var(--primary); border-bottom-color: var(--primary); }
  .form-group { margin-bottom: 14px; }
  .form-group label { display: block; font-size: 13px; margin-bottom: 6px; color: #cbd5e1; }
  .form-group input { width: 100%; }
  footer { text-align: center; padding: 20px; border-top: 1px solid var(--border); color: var(--text-muted); font-size: 13px; margin-top: 40px; }
</style>
</head>
<body>
  <header>
    <a href="?page=home" class="brand">
      <span class="brand-icon">🎲</span>
      <div>
        <span class="brand-title">PARTY LAB 團康資料庫</span>
        <span class="brand-sub">Group Game & Event Planner</span>
      </div>
    </a>
    <nav class="main-menu">
      <a href="?page=home" class="<?= $page === 'home' ? 'active' : '' ?>">首頁大廳</a>
      <a href="?page=games" class="<?= $page === 'games' ? 'active' : '' ?>">遊戲圖鑑與變體 (Game)</a>
      <a href="?page=events" class="<?= $page === 'events' ? 'active' : '' ?>">活動與人員總覽 (Event)</a>
      <a href="?page=join" class="<?= $page === 'join' ? 'active' : '' ?>">參加活動 (Join)</a>
      <a href="?page=ratings" class="<?= $page === 'ratings' ? 'active' : '' ?>">評分 (Rating)</a>
    </nav>
    <div class="auth-area">
      <?php if ($isLogin): ?>
        <span class="user-badge">👤 <?= htmlspecialchars($myId) ?><?= $myRole !== "" ? "（" . ($myRole === "organizer" ? "主辦" : "參加") . "）" : "" ?></span>
        <a href="?logout=1" class="btn-logout">登出</a>
      <?php else: ?>
        <button class="btn-login" onclick="openModal('login')">會員登入 / 註冊</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($toastMsg !== ""): ?>
    <div class="toast"><?= $toastMsg ?></div>
  <?php endif; ?>

  <?php if ($page === 'home'): ?>
    <section class="hero">
      <div class="hero-content">
        <span class="hero-tag">DB TERM PROJECT · 團康破冰與活動管理平台</span>
        <h1>尋找最適合你們的<br>破冰與團隊團康遊戲</h1>
        <p>支援主辦人建立多場活動、依活動人數自動優先推薦合適遊戲、整合查看原版遊戲與衍生變體規則，輕鬆完成活動企劃！</p>
      </div>
    </section>
    <main>
      <h2 class="section-title"><span>❖</span> 系統核心功能選單</h2>
      <div class="menu-grid">
        <a href="?page=games" class="menu-card">
          <div>
            <div class="card-icon">🎮</div>
            <h3>1. 遊戲圖鑑與變體 (Game & Variant)</h3>
            <p>依活動人數優先推薦合適遊戲、篩選「有道具/無道具」與人數，並可直接在遊戲卡片內檢視與新增「遊戲變體」規則。</p>
          </div>
          <div class="card-fields">資料表：game / game_variant / game_prop</div>
        </a>
        <a href="?page=events" class="menu-card">
          <div>
            <div class="card-icon">📋</div>
            <h3>2. 活動與人員總覽 (Event & People)</h3>
            <p>單一主辦人可建立多場活動，同一頁面整合管理各場活動的「參與人名單」與「已安排遊戲清單」，並在活動頁直接管理所需道具。</p>
          </div>
          <div class="card-fields">資料表：organizer / event / participant / event_game</div>
        </a>
      </div>
    </main>

<?php elseif ($page === 'games'):?>
<main>
<h2 class="section-title"><span>🎮</span> 遊戲圖鑑、活動推薦與衍生變體</h2>
<?php
$eventsList = [];
$evRes = $conn->query("SELECT e_id, e_name, e_p_num, target_duration_mins, location_type FROM event ORDER BY e_id ASC");
while ($ev = $evRes->fetch_assoc()) {
$eventsList[$ev['e_id']] = $ev;
}
$selected_event_id = $_GET['target_event']?? '';
$prop_filter = $_GET['prop_filter']?? 'all';
$people_input = isset($_GET['people']) && $_GET['people']!== ''? intval($_GET['people']): null;
$target_event_num = null;
$target_event_name = "";
$top_n = max(1, min(10, intval($_GET['top_n'] ?? 3))); // 整合 GitHub 版：推薦顯示前幾名
$myFavorites = [];
if ($isLogin) {
    $fv = $conn->prepare("SELECT g_id FROM game_favorite WHERE user_id = ?");
    $fv->bind_param("s", $myId); $fv->execute();
    $fr = $fv->get_result();
    while ($frow = $fr->fetch_assoc()) $myFavorites[$frow['g_id']] = true;
    $fv->close();
}
if ($selected_event_id!== '' && isset($eventsList[$selected_event_id])) {
$target_event_num = intval($eventsList[$selected_event_id]['e_p_num']);
$target_event_name = $eventsList[$selected_event_id]['e_name'];
}
?>
<div class="filter-panel">
<form method="get" action="index.php" class="filter-row">
<input type="hidden" name="page" value="games">
<div class="filter-item" style="min-width: 260px;">
<label>📅 目前要安排的活動（依人數優先推薦）：</label>
<select name="target_event" onchange="this.form.submit()">
<option value="">-- 不指定活動（顯示全部） --</option>
<?php foreach ($eventsList as $eid => $ev):?>
<option value="<?= htmlspecialchars($eid)?>" <?= $selected_event_id === $eid? 'selected': ''?>>
<?= htmlspecialchars($ev['e_name'])?>（預計 <?= $ev['e_p_num']?> 人）
</option>
<?php endforeach;?>
</select>
</div>
<div class="filter-item">
<label>🧰 道具需求篩選：</label>
<select name="prop_filter">
<option value="all" <?= $prop_filter === 'all'? 'selected': ''?>>全部（有/無道具皆可）</option>
<option value="none" <?= $prop_filter === 'none'? 'selected': ''?>>✨ 無道具（免準備直接玩）</option>
<option value="has" <?= $prop_filter === 'has'? 'selected': ''?>>📦 有道具（需準備道具）</option>
</select>
</div>
<div class="filter-item" style="min-width: 150px;">
<label>👥 篩選遊玩人數：</label>
<input type="number" name="people" min="1" max="200" value="<?= $people_input!== null? $people_input: ''?>" placeholder="輸入人數 (例: 10)">
</div>
<div class="filter-item">
<label>🏆 推薦前幾名：</label>
<select name="top_n">
<?php foreach ([3,5,10] as $tn): ?><option value="<?= $tn ?>" <?= $top_n === $tn ? 'selected' : '' ?>>前 <?= $tn ?> 名</option><?php endforeach; ?>
</select>
</div>
<div>
<button type="submit" class="btn-primary">套用篩選</button>
<a href="?page=games" class="btn-secondary" style="margin-left:6px;">重置</a>
</div>
</form>
</div>

<?php if ($myRole === "organizer"): ?>
<details class="filter-panel" style="border-color: rgba(192, 132, 252, 0.5);">
<summary style="cursor: pointer; font-weight: 700; color: var(--purple); font-size: 15px;">
🧬 點擊展開：＋ 新增衍生遊戲變體（針對特定活動改寫規則）
</summary>
<form method="post" class="filter-row" style="margin-top: 16px;">
<div class="filter-item" style="min-width: 110px;">
<label>變體編號 (v_id)</label>
<input type="text" name="v_id" placeholder="例: V04" required>
</div>
<div class="filter-item" style="min-width: 210px;">
<label>原版遊戲 (g_id)</label>
<select name="base_g_id" required>
<?php
$allGames = $conn->query("SELECT g_id, g_name FROM game ORDER BY g_id ASC");
while ($gm = $allGames->fetch_assoc()):
?>
<option value="<?= htmlspecialchars($gm['g_id'])?>"><?= htmlspecialchars($gm['g_id']. ' - '. $gm['g_name'])?></option>
<?php endwhile;?>
</select>
</div>
<div class="filter-item" style="min-width: 220px;">
<label>變體名稱 (v_name)</label>
<input type="text" name="v_name" placeholder="例: 終極密碼（英語單字版）" required>
</div>
<div class="filter-item" style="flex: 1; min-width: 260px;">
<label>改寫規則說明 (v_rules)</label>
<input type="text" name="v_rules" placeholder="輸入與原版不同的特殊規則或懲罰方式" required>
</div>
<label style="font-size: 13px; color: #cbd5e1;"><input type="checkbox" name="has_prop" value="1"> 這個變體需要道具</label>
<button type="submit" name="add_variant" class="btn-primary" style="background: var(--purple); color: #0f172a;">儲存變體</button>
</form>
</details>
<?php endif; ?>

<?php
$variantsByGame = [];
$vRes = $conn->query("SELECT * FROM game_variant ORDER BY v_id ASC");
while ($v = $vRes->fetch_assoc()) {
$variantsByGame[$v['g_id']][] = $v;
}
// 講義寫法：不用 JOIN ... ON，道具名稱與數量用子查詢（子查詢內逗號合併、條件放 WHERE），無道具的遊戲也會顯示
$sql = "SELECT g.*, (SELECT GROUP_CONCAT(DISTINCT p.prop_name SEPARATOR '、') FROM game_prop gp, prop p WHERE gp.g_id = g.g_id AND gp.prop_id = p.prop_id) AS prop_names, (SELECT COUNT(DISTINCT gp2.prop_id) FROM game_prop gp2 WHERE gp2.g_id = g.g_id) AS prop_count";
if ($target_event_num!== null) {
$sql.= ", CASE WHEN g.p_min <= $target_event_num AND g.p_max >= $target_event_num THEN 1 ELSE 0 END AS is_match";
} else {
$sql.= ", 0 AS is_match";
}
$sql.= " FROM game g WHERE 1=1";
if ($people_input!== null) {
$sql.= " AND g.p_min <= $people_input AND g.p_max >= $people_input";
}
if ($prop_filter === 'none') {
$sql.= " AND (SELECT COUNT(DISTINCT gp3.prop_id) FROM game_prop gp3 WHERE gp3.g_id = g.g_id) = 0";
} elseif ($prop_filter === 'has') {
$sql.= " AND (SELECT COUNT(DISTINCT gp3.prop_id) FROM game_prop gp3 WHERE gp3.g_id = g.g_id) > 0";
}
$sql.= " ORDER BY is_match DESC, g.g_id ASC";
$gamesRes = $conn->query($sql);
?>

<?php if ($target_event_num!== null):?>
<p style="margin-bottom: 18px; color: var(--primary); font-weight: 600;">
💡 目前正在為「<?= htmlspecialchars($target_event_name)?>（<?= $target_event_num?> 人）」挑選遊戲，已將人數介於區間內的遊戲置頂優先推薦！
</p>
<?php endif;?>

<?php if ($selected_event_id !== '' && isset($eventsList[$selected_event_id])): ?>
<?php
// 整合 GitHub 版計分推薦：人數符合 +50、時長接近 +25/+10、場地符合 +15、平均評分 x2（無評分以 3.0 計）
// 新 SQL 用講義寫法：單表 + 子查詢，合併條件放 WHERE，不用 JOIN ... ON
$recEv = $eventsList[$selected_event_id];
$recStmt = $conn->prepare("SELECT g.*, COALESCE((SELECT ROUND(AVG(r.score),2) FROM game_rating r WHERE r.g_id = g.g_id), 3.0) AS avg_score, ((CASE WHEN ? BETWEEN g.p_min AND g.p_max THEN 50 ELSE 0 END) + (CASE WHEN ABS(g.time - ?) <= 5 THEN 25 WHEN ABS(g.time - ?) <= 15 THEN 10 ELSE 0 END) + (CASE WHEN g.location_type = ? OR g.location_type = '室內/室外' THEN 15 ELSE 0 END) + (COALESCE((SELECT AVG(r.score) FROM game_rating r WHERE r.g_id = g.g_id), 3.0) * 2)) AS match_score FROM game g ORDER BY match_score DESC, avg_score DESC, g.g_id ASC LIMIT ?");
$rp = intval($recEv['e_p_num']); $rd = intval($recEv['target_duration_mins']); $rl = $recEv['location_type'];
$recStmt->bind_param("iiisi", $rp, $rd, $rd, $rl, $top_n);
$recStmt->execute();
$recRes = $recStmt->get_result();
?>
<div class="filter-panel">
<h3 style="color:#fff;">🏆 為「<?= htmlspecialchars($target_event_name) ?>」推薦的前 <?= $top_n ?> 名（計分：人數/時長/場地/平均評分）</h3>
<p style="font-size:13px;color:#cbd5e1;">活動條件：<?= $rp ?> 人、目標時長 <?= $rd ?> 分鐘、場地 <?= htmlspecialchars($rl) ?></p>
<ul class="item-list">
<?php $rank = 0; while ($rg = $recRes->fetch_assoc()): $rank++; ?>
<li><span><strong>#<?= $rank ?> <?= htmlspecialchars($rg['g_name']) ?></strong>（<?= htmlspecialchars($rg['g_id']) ?>）</span>
<span style="color:var(--accent);">推薦分數 <?= $rg['match_score'] ?>｜平均評分 <?= $rg['avg_score'] ?>｜<?= $rg['p_min'] ?>~<?= $rg['p_max'] ?>人｜<?= $rg['time'] ?>分鐘｜<?= htmlspecialchars($rg['location_type']) ?></span></li>
<?php endwhile; ?>
</ul>
</div>
<?php $recStmt->close(); endif; ?>

<div class="game-grid">
<?php while ($g = $gamesRes->fetch_assoc()):?>
<?php
$isRec = ($g['is_match'] == 1);
$gid = $g['g_id'];
$myVariants = $variantsByGame[$gid]?? [];
?>
<div class="game-card <?= $isRec? 'recommended': ''?>">
<div>
<?php if ($isRec):?>
<div class="rec-badge">⭐ 符合「<?= htmlspecialchars($target_event_name)?>」人數（<?= $target_event_num?>人）・優先推薦</div>
<?php endif;?>
<h3 style="font-size: 19px; color: #fff;"><?= htmlspecialchars($g['g_name'])?> <span style="font-size:12px; color:var(--text-muted);">(<?= $gid?>)</span></h3>
<div class="badges">
<span class="badge">🏷️ <?= htmlspecialchars($g['category'])?></span>
<span class="badge">👥 <?= $g['p_min']?> ~ <?= $g['p_max']?> 人</span>
<span class="badge">⏱️ <?= $g['time']?> 分鐘</span>
<span class="badge">📍 <?= htmlspecialchars($g['location_type'])?></span>
<?php if ($g['prop_count'] == 0):?>
<span class="badge badge-no-prop">✨ 無道具</span>
<?php else:?>
<span class="badge badge-has-prop">📦 有道具</span>
<?php endif;?>
</div>
<details>
<summary>📋 詳細資訊：道具 / 規則 / 注意事項</summary>
<p style="font-size: 13.5px; color: #cbd5e1; line-height: 1.6; margin: 10px 0 8px;">
<strong>所需道具：</strong><?= $g['prop_count'] == 0? '無道具': htmlspecialchars($g['prop_names'])?>
</p>
<p style="font-size: 13.5px; color: #cbd5e1; line-height: 1.6; margin-bottom: 8px;">
<strong>原版規則：</strong><?= htmlspecialchars($g['rules'])?>
</p>
<?php if (!empty($g['ps'])):?>
<p style="font-size: 12.5px; color: var(--text-muted);">⚠️ 注意事項：<?= htmlspecialchars($g['ps'])?></p>
<?php endif;?>
</details>
<?php if (count($myVariants) > 0):?>
<details>
<summary>🧬 衍生遊戲變體（共 <?= count($myVariants)?> 種改寫版本）</summary>
<div class="variant-box" style="border:none; background:none; padding: 8px 0 0;">
<?php foreach ($myVariants as $v):?>
<div class="variant-item">
<strong><?= htmlspecialchars($v['v_name'])?>：</strong>
<span style="color:#cbd5e1;"><?= htmlspecialchars($v['v_rules'])?></span><br>
<?php if (intval($v['has_prop']) === 1):?>
<span class="badge badge-has-prop">📦 有道具</span>
<?php else:?>
<span class="badge badge-no-prop">✨ 無道具</span>
<?php endif;?>
</div>
<?php endforeach;?>
</div>
</details>
<?php endif;?>
</div>
<?php if ($selected_event_id!== ''):?>
<?php if ($myRole === "organizer" && isMyEvent($conn, $myId, $myRole, $selected_event_id)):?>
<form method="post" style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 12px;">
<input type="hidden" name="assign_e_id" value="<?= htmlspecialchars($selected_event_id)?>">
<input type="hidden" name="assign_g_id" value="<?= htmlspecialchars($gid)?>">
<label style="display:block;font-size:12px;color:#cbd5e1;margin-bottom:4px;">選擇變體（可不選）</label>
<select name="assign_v_id" style="width:100%;margin-bottom:8px;">
<option value="">原版（不使用變體）</option>
<?php foreach ($myVariants as $v): ?><option value="<?= htmlspecialchars($v['v_id']) ?>"><?= htmlspecialchars($v['v_name']) ?></option><?php endforeach; ?>
</select>
<label style="display:block;font-size:12px;color:#cbd5e1;margin-bottom:4px;">遊玩順序</label>
<input type="number" name="play_order" value="1" min="1" style="width:80px;margin-bottom:8px;">
<button type="submit" name="assign_game_to_event" class="btn-primary" style="width:100%;">＋ 將此遊戲加入「<?= htmlspecialchars($target_event_name)?>」</button>
</form>
<?php else:?>
<p style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 12px; font-size: 13px; color: var(--text-muted);">請先用主辦帳號登入，才能把遊戲排進活動。</p>
<?php endif;?>
<?php endif;?>
<?php if ($isLogin): ?>
<form method="post" style="margin-top:10px;">
<input type="hidden" name="g_id" value="<?= htmlspecialchars($gid) ?>">
<button type="submit" name="toggle_favorite" class="btn-secondary" style="width:100%;"><?= isset($myFavorites[$gid]) ? '⭐ 已收藏（點按取消）' : '☆ 收藏這個遊戲' ?></button>
</form>
<?php endif; ?>
</div>
<?php endwhile;?>
</div>
</main>

  <?php elseif ($page === 'events'): ?>
    <main>
      <h2 class="section-title"><span>📋</span> 活動企劃、主辦與參與人總覽</h2>
      <?php
      $orgRes = $conn->query("SELECT * FROM organizer LIMIT 1");
      $organizer = $orgRes->fetch_assoc();
      $myOid = $isLogin ? myOrganizerId($conn, $myId) : "O01";
      ?>
      <div class="organizer-banner">
        <div>
          <span class="hero-tag" style="margin-bottom:6px;">唯一主辦方 (Organizer · 1對N 活動)</span>
          <h3 style="font-size: 22px; color: #fff;">
            👑 主辦人：<?= htmlspecialchars($organizer['o_name'] ?? '組長01') ?>
            <span style="font-size: 13px; color: var(--text-muted);">(編號：<?= htmlspecialchars($organizer['o_id'] ?? 'O01') ?>)</span>
          </h3>
          <p style="font-size: 13px; color: #cbd5e1; margin-top: 6px;">主辦人可建立多場不同活動，下方每張活動卡片皆整合顯示「已安排遊戲」與「參與人名單」。參與人是自己在「參加活動」頁報名的，不是主辦手動輸入的。</p>
        </div>
        <?php if ($myRole === "organizer"): ?>
        <form method="post" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; background:rgba(15,23,42,0.6); padding:14px; border-radius:10px; border:1px solid var(--border);">
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">活動編號</label>
            <input type="text" name="e_id" placeholder="例: E03" style="width:85px;" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">活動名稱</label>
            <input type="text" name="e_name" placeholder="例: 期末慶功宴" style="width:170px;" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">日期</label>
            <input type="date" name="e_date" value="2026-12-30" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">預計人數</label>
            <input type="number" name="e_p_num" value="15" min="1" style="width:80px;" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">目標時長(分)</label>
            <input type="number" name="target_duration_mins" value="15" min="5" style="width:90px;">
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">場地</label>
            <select name="location_type"><option>室內</option><option>室外</option><option>室內/室外</option><option>室外/大禮堂</option></select>
          </div>
          <label style="font-size: 13px; color: #cbd5e1;"><input type="checkbox" name="is_public" value="1" checked> 公開活動</label>
          <div>
            <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">私人密鑰（不公開才填）</label>
            <input type="text" name="secret_key" placeholder="例: 1225" style="width:110px;">
          </div>
          <button type="submit" name="add_event" class="btn-primary">＋ 建立新活動</button>
        </form>
        <?php else: ?>
        <p style="font-size: 13px; color: var(--text-muted); max-width: 420px;">建立、修改、刪除活動是主辦帳號的功能。請用主辦帳號登入（範例：user01 / 1234）。</p>
        <?php endif; ?>
      </div>

      <div class="two-col-grid">
        <?php
        $evQuery = $conn->query("SELECT * FROM event ORDER BY e_id ASC");
        while ($ev = $evQuery->fetch_assoc()):
            $eid = $ev['e_id'];
            $isOwner = ($myRole === "organizer" && $ev['o_id'] === $myOid);
            $gStmt = $conn->prepare("SELECT g.*, eg.v_id, eg.play_order, (SELECT v.v_name FROM game_variant v WHERE v.v_id = eg.v_id) AS variant_name FROM game g, event_game eg WHERE g.g_id = eg.g_id AND eg.e_id = ? ORDER BY eg.play_order ASC, g.g_id ASC"); // 講義寫法：逗號合併 + WHERE
            $gStmt->bind_param("s", $eid);
            $gStmt->execute();
            $gList = $gStmt->get_result();
            $gamesInEvent = [];
            $totalTime = 0;
            while ($gm0 = $gList->fetch_assoc()) { $gamesInEvent[] = $gm0; $totalTime += intval($gm0['time']); }
            $pStmt = $conn->prepare("SELECT * FROM participant WHERE e_id = ? ORDER BY p_id ASC");
            $pStmt->bind_param("s", $eid);
            $pStmt->execute();
            $pRes = $pStmt->get_result();
            $parts = [];
            while ($pp = $pRes->fetch_assoc()) $parts[] = $pp;
            // 這場活動所有遊戲需要的道具（不重複）
            $propStmt = $conn->prepare("SELECT ep.id AS event_prop_id, ep.prop_name, ep.quantity, ep.note, ep.g_id FROM event_prop ep WHERE ep.e_id = ? ORDER BY ep.g_id ASC, ep.id ASC"); // 整合 GitHub 版：活動道具清單（排遊戲時自動帶入）
            $propStmt->bind_param("s", $eid);
            $propStmt->execute();
            $propRes = $propStmt->get_result();
            $eventProps = [];
            while ($pr0 = $propRes->fetch_assoc()) $eventProps[] = $pr0;
        ?>
          <div class="box-card">
            <div class="box-header">
              <div>
                <h3 style="color: var(--primary); font-size: 20px;"><?= htmlspecialchars($ev['e_name']) ?></h3>
                <span style="font-size: 12.5px; color: var(--text-muted);">
                  編號：<?= htmlspecialchars($eid) ?> ｜ 日期：<?= $ev['e_date'] ?> ｜ 預計人數：<?= $ev['e_p_num'] ?> 人 ｜ 目標時長：<?= intval($ev['target_duration_mins'] ?? 15) ?> 分 ｜ 場地：<?= htmlspecialchars($ev['location_type'] ?? '室內') ?>
                  ｜ <?= intval($ev['is_public']) === 1 ? '🌐 公開活動' : '🔒 私人活動' ?>
                  <?php if (intval($ev['is_public']) === 0 && $isOwner): ?> ｜ 密鑰：<?= htmlspecialchars($ev['secret_key'] ?? '') ?><?php endif; ?>
                </span>
              </div>
              <a href="?page=games&target_event=<?= urlencode($eid) ?>" class="btn-primary" style="padding:7px 14px; font-size:13px;">＋ 去挑遊戲</a>
            </div>

            <?php if ($isOwner): ?>
            <details>
              <summary>✏️ 修改這場活動</summary>
              <form method="post" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-top:12px;">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <div><label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">活動名稱</label><input type="text" name="e_name" value="<?= htmlspecialchars($ev['e_name']) ?>" required></div>
                <div><label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">日期</label><input type="date" name="e_date" value="<?= $ev['e_date'] ?>" required></div>
                <div><label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">預計人數</label><input type="number" name="e_p_num" value="<?= $ev['e_p_num'] ?>" min="1" style="width:80px;" required></div>
                <div><label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">目標時長(分)</label><input type="number" name="target_duration_mins" value="<?= intval($ev['target_duration_mins'] ?? 15) ?>" min="5" style="width:90px;"></div>
                <div><label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">場地</label><select name="location_type"><?php foreach (['室內','室外','室內/室外','室外/大禮堂'] as $loc): ?><option <?= ($ev['location_type'] ?? '室內') === $loc ? 'selected' : '' ?>><?= $loc ?></option><?php endforeach; ?></select></div>
                <label style="font-size: 13px; color: #cbd5e1;"><input type="checkbox" name="is_public" value="1" <?= intval($ev['is_public']) === 1 ? 'checked' : '' ?>> 公開活動</label>
                <div><label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">私人密鑰</label><input type="text" name="secret_key" value="<?= htmlspecialchars($ev['secret_key'] ?? '') ?>" style="width:110px;"></div>
                <button type="submit" name="edit_event" class="btn-primary" style="padding: 8px 14px;">儲存修改</button>
              </form>
              <form method="post" style="margin-top:10px;" onsubmit="return confirm('確定要刪除這場活動嗎？底下的參與人、選的遊戲、評分都會一起刪掉。');">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <button type="submit" name="delete_event" class="btn-danger">刪除這場活動</button>
              </form>
            </details>
            <?php endif; ?>

            <div class="sub-section" style="margin-top: 16px;">
              <div class="sub-title">
                <span>🎮 已安排遊戲清單</span>
                <span style="font-size: 12px; color: var(--text-muted);">總計：<strong style="color:var(--primary);"><?= count($gamesInEvent) ?></strong> 款</span>
              </div>
              <ul class="item-list">
                <?php if (count($gamesInEvent) > 0): ?>
                  <?php foreach ($gamesInEvent as $gm): ?>
                    <li>
                      <span><strong>#<?= intval($gm['play_order'] ?? 1) ?> <?= htmlspecialchars($gm['g_name']) ?></strong>（<?= htmlspecialchars($gm['category']) ?>）<?php if (!empty($gm['variant_name'])): ?><br><span style="color:var(--purple);font-size:12.5px;">變體：<?= htmlspecialchars($gm['variant_name']) ?></span><?php endif; ?></span>
                      <span style="color: var(--accent);">👥 <?= $gm['p_min'] ?>~<?= $gm['p_max'] ?>人 · ⏱️ <?= $gm['time'] ?>分</span>
                      <?php if ($isOwner): ?>
                      <form method="post" style="display:inline;">
                        <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                        <input type="hidden" name="g_id" value="<?= htmlspecialchars($gm['g_id']) ?>">
                        <button type="submit" name="remove_game_from_event" class="btn-danger" style="padding: 4px 10px;">移除</button>
                      </form>
                      <?php endif; ?>
                    </li>
                    <?php if ($isOwner): ?>
                    <details>
                      <summary>在「<?= htmlspecialchars($gm['g_name']) ?>」裡新增遊戲變體</summary>
                      <form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
                        <input type="hidden" name="base_g_id" value="<?= htmlspecialchars($gm['g_id']) ?>">
                        <input type="text" name="v_id" placeholder="變體編號 (例: V04)" style="width:130px;" required>
                        <input type="text" name="v_name" placeholder="變體名稱" style="flex:1; min-width:160px;" required>
                        <input type="text" name="v_rules" placeholder="改寫規則" style="flex:1; min-width:200px;" required>
                        <label style="font-size: 13px; color: #cbd5e1;"><input type="checkbox" name="has_prop" value="1"> 需要道具</label>
                        <button type="submit" name="add_variant" class="btn-primary" style="padding: 8px 14px; background: var(--purple);">儲存變體</button>
                      </form>
                    </details>
                    <?php endif; ?>
                  <?php endforeach; ?>
                <?php else: ?>
                  <li style="color: var(--text-muted); justify-content: center;">尚未安排遊戲，可點擊右上角「＋去挑遊戲」</li>
                <?php endif; ?>
              </ul>
              <div style="text-align: right; font-size: 12.5px; color: var(--text-muted);">⏱️ 預估遊戲總時長：<strong style="color: var(--primary);"><?= $totalTime ?> 分鐘</strong></div>
            </div>

            <div class="sub-section">
              <div class="sub-title"><span>🧰 這場活動需要的道具</span><span style="font-size: 12px; color: var(--text-muted);">共 <?= count($eventProps) ?> 項</span></div>
              <ul class="item-list">
                <?php if (count($eventProps) > 0): ?>
                  <?php foreach ($eventProps as $ep): ?>
                    <li>
                      <span><strong><?= htmlspecialchars($ep['prop_name']) ?></strong> <span style="color: var(--text-muted);">(用在 <?= htmlspecialchars($ep['g_id']) ?>，數量 <?= intval($ep['quantity']) ?><?= $ep['note'] !== '' ? '，備註：' . htmlspecialchars($ep['note']) : '' ?>)</span></span>
                      <?php if ($isOwner): ?>
                      <span style="display:flex; gap:6px; flex-wrap:wrap;">
                        <form method="post" style="display:flex; gap:6px; align-items:center;">
                          <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                          <input type="hidden" name="event_prop_id" value="<?= intval($ep['event_prop_id']) ?>">
                          <label style="font-size:12px;color:#cbd5e1;">數量</label>
                          <input type="number" name="quantity" value="<?= intval($ep['quantity']) ?>" min="1" style="width:64px; padding:6px 8px;">
                          <input type="text" name="note" value="<?= htmlspecialchars($ep['note']) ?>" placeholder="備註" style="width:120px; padding:6px 8px;">
                          <button type="submit" name="update_event_prop" class="btn-primary" style="padding: 6px 10px;">儲存</button>
                        </form>
                        <form method="post">
                          <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                          <input type="hidden" name="event_prop_id" value="<?= intval($ep['event_prop_id']) ?>">
                          <button type="submit" name="delete_event_prop" class="btn-danger" style="padding: 6px 10px;">刪除道具</button>
                        </form>
                      </span>
                      <?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                <?php else: ?>
                  <li style="color: var(--text-muted); justify-content: center;">這場活動的遊戲都不需要道具</li>
                <?php endif; ?>
              </ul>
              <?php if ($isOwner && count($gamesInEvent) > 0): ?>
              <form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <input type="text" name="prop_id" placeholder="道具編號 (例: PR04)" style="width:130px;" required>
                <input type="text" name="prop_name" placeholder="道具名稱" style="flex:1; min-width:160px;" required>
                <select name="bind_g_id">
                  <?php foreach ($gamesInEvent as $gm): ?>
                    <option value="<?= htmlspecialchars($gm['g_id']) ?>"><?= htmlspecialchars($gm['g_id'] . ' - ' . $gm['g_name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" name="add_prop_event" class="btn-primary" style="padding: 8px 14px;">＋ 新增道具</button>
              </form>
              <?php endif; ?>
            </div>

            <div class="sub-section">
              <div class="sub-title">
                <span>👥 <?= htmlspecialchars($ev['e_name']) ?> 的參與人</span>
                <span style="font-size: 12px; color: var(--text-muted);">已登記 <?= count($parts) ?> 人</span>
              </div>
              <ul class="item-list">
                <?php if (count($parts) > 0): ?>
                  <?php foreach ($parts as $p): ?>
                    <li>
                      <span>🙋‍♂️ <strong><?= htmlspecialchars($p['p_name']) ?></strong></span>
                      <span style="color: var(--text-muted); font-family: monospace;">ID: <?= htmlspecialchars($p['p_id']) ?></span>
                    </li>
                  <?php endforeach; ?>
                <?php else: ?>
                  <li style="color: var(--text-muted); justify-content: center;">目前尚無登記參與人</li>
                <?php endif; ?>
              </ul>
              <p style="font-size: 12.5px; color: var(--text-muted);">參與人請到「參加活動」頁自己報名。</p>
            </div>

            <div style="text-align: right; margin-top: 12px;">
              <a href="?page=ratings&e_id=<?= urlencode($eid) ?>" class="btn-primary">⭐ 前往評分頁面</a>
            </div>
          </div>
        <?php
            $gStmt->close();
            $pStmt->close();
            $propStmt->close();
        endwhile;
        ?>
      </div>
    </main>

  <?php elseif ($page === 'join'): ?>
    <main>
      <h2 class="section-title"><span>🙋</span> 參加活動</h2>
      <?php if (!$isLogin): ?>
        <p style="color: var(--text-muted);">請先登入再報名參加活動。</p>
      <?php endif; ?>

      <h3 style="font-size: 18px; color: var(--primary); margin-bottom: 14px;">🌐 公開活動（直接顯示）</h3>
      <?php
      $pubRes = $conn->query("SELECT e.*, o.o_name FROM event e, organizer o WHERE e.o_id = o.o_id AND e.is_public = 1 ORDER BY e.e_date ASC");
      $pubs = [];
      while ($r = $pubRes->fetch_assoc()) $pubs[] = $r;
      ?>
      <?php if (count($pubs) === 0): ?>
        <p style="color: var(--text-muted); margin-bottom: 24px;">目前沒有公開活動。</p>
      <?php else: ?>
      <table class="data-table" style="margin-bottom: 28px;">
        <thead><tr><th>活動</th><th>日期</th><th>預計人數</th><th>主辦</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($pubs as $ev): ?>
          <tr>
            <td><strong><?= htmlspecialchars($ev['e_name']) ?></strong> (<?= htmlspecialchars($ev['e_id']) ?>)</td>
            <td><?= $ev['e_date'] ?></td>
            <td><?= $ev['e_p_num'] ?> 人</td>
            <td><?= htmlspecialchars($ev['o_name']) ?></td>
            <td>
              <?php if ($isLogin): ?>
              <form method="post"><input type="hidden" name="join_e_id" value="<?= htmlspecialchars($ev['e_id']) ?>"><button type="submit" name="join_event" class="btn-primary" style="padding: 7px 14px;">點選參加</button></form>
              <?php else: ?>請先登入<?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>

      <h3 style="font-size: 18px; color: var(--primary); margin-bottom: 14px;">🔒 私人活動（輸入密鑰 或 輸入主辦名字）</h3>
      <div class="filter-panel">
        <form method="get" action="index.php" class="filter-row">
          <input type="hidden" name="page" value="join">
          <div class="filter-item"><label>密鑰</label><input type="text" name="secret_key" placeholder="例: 1225" value="<?= htmlspecialchars($_GET['secret_key'] ?? '') ?>"></div>
          <div class="filter-item"><label>主辦名字</label><input type="text" name="organizer_name" placeholder="例: 組長01" value="<?= htmlspecialchars($_GET['organizer_name'] ?? '') ?>"></div>
          <button type="submit" class="btn-primary">查詢私人活動</button>
        </form>
      </div>
      <?php
      $privs = [];
      $sk = trim($_GET['secret_key'] ?? '');
      $oname = trim($_GET['organizer_name'] ?? '');
      if ($sk !== '') {
          $s = $conn->prepare("SELECT e.*, o.o_name FROM event e, organizer o WHERE e.o_id = o.o_id AND e.is_public = 0 AND e.secret_key = ? ORDER BY e.e_date ASC");
          $s->bind_param("s", $sk);
          $s->execute();
          $rr = $s->get_result();
          while ($r = $rr->fetch_assoc()) $privs[] = $r;
          $s->close();
      } elseif ($oname !== '') {
          $like = "%" . $oname . "%";
          $s = $conn->prepare("SELECT e.*, o.o_name FROM event e, organizer o WHERE e.o_id = o.o_id AND e.is_public = 0 AND o.o_name LIKE ? ORDER BY e.e_date ASC");
          $s->bind_param("s", $like);
          $s->execute();
          $rr = $s->get_result();
          while ($r = $rr->fetch_assoc()) $privs[] = $r;
          $s->close();
      }
      if ($sk !== '' || $oname !== ''):
      ?>
        <?php if (count($privs) === 0): ?>
          <p style="color: var(--text-muted); margin-bottom: 24px;">沒有找到符合的私人活動，請檢查密鑰或主辦名字。</p>
        <?php else: ?>
        <table class="data-table" style="margin-bottom: 28px;">
          <thead><tr><th>活動</th><th>日期</th><th>預計人數</th><th>主辦</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($privs as $ev): ?>
            <tr>
              <td><strong><?= htmlspecialchars($ev['e_name']) ?></strong> (<?= htmlspecialchars($ev['e_id']) ?>)</td>
              <td><?= $ev['e_date'] ?></td>
              <td><?= $ev['e_p_num'] ?> 人</td>
              <td><?= htmlspecialchars($ev['o_name']) ?></td>
              <td>
                <?php if ($isLogin): ?>
                <form method="post"><input type="hidden" name="join_e_id" value="<?= htmlspecialchars($ev['e_id']) ?>"><button type="submit" name="join_event" class="btn-primary" style="padding: 7px 14px;">點選參加</button></form>
                <?php else: ?>請先登入<?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($isLogin): ?>
      <h3 style="font-size: 18px; color: var(--primary); margin-bottom: 14px;">📅 我的活動紀錄</h3>
      <?php
      $today = date("Y-m-d");
      $myRes = $conn->prepare("SELECT e.* FROM event e, participant p WHERE e.e_id = p.e_id AND p.user_id = ? ORDER BY e.e_date ASC");
      $myRes->bind_param("s", $myId);
      $myRes->execute();
      $myActs = $myRes->get_result();
      $future = [];
      $past = [];
      while ($a = $myActs->fetch_assoc()) {
          if ($a['e_date'] >= $today) $future[] = $a; else $past[] = $a;
      }
      $myRes->close();
      ?>
      <div class="sub-section">
        <div class="sub-title"><span>🔜 未來要參加的活動</span></div>
        <ul class="item-list">
          <?php if (count($future) === 0): ?><li style="color: var(--text-muted); justify-content: center;">目前沒有未來要參加的活動</li>
          <?php else: foreach ($future as $a): ?>
            <li><span><strong><?= htmlspecialchars($a['e_name']) ?></strong>（<?= $a['e_date'] ?>）</span><span style="color: var(--text-muted);">預計 <?= $a['e_p_num'] ?> 人</span></li>
          <?php endforeach; endif; ?>
        </ul>
      </div>
      <div class="sub-section">
        <div class="sub-title"><span>✅ 已經參與過、結束的活動</span></div>
        <ul class="item-list">
          <?php if (count($past) === 0): ?><li style="color: var(--text-muted); justify-content: center;">目前沒有已結束的活動</li>
          <?php else: foreach ($past as $a): ?>
            <li><span><strong><?= htmlspecialchars($a['e_name']) ?></strong>（<?= $a['e_date'] ?>）</span><a href="?page=ratings&e_id=<?= urlencode($a['e_id']) ?>" class="btn-primary" style="padding: 6px 12px;">前往回饋評分</a></li>
          <?php endforeach; endif; ?>
        </ul>
      </div>
      <?php endif; ?>
    </main>

  <?php elseif ($page === 'ratings'): ?>
    <main>
      <h2 class="section-title"><span>⭐</span> 評分頁面</h2>
      <?php
      $rate_e_id = $_GET['e_id'] ?? '';
      if ($rate_e_id === ''):
          $allEv = $conn->query("SELECT * FROM event ORDER BY e_date DESC");
      ?>
        <p style="color: var(--text-muted); margin-bottom: 16px;">請先選一場活動來評分：</p>
        <ul class="item-list">
          <?php while ($ev = $allEv->fetch_assoc()): ?>
            <li><span><strong><?= htmlspecialchars($ev['e_name']) ?></strong>（<?= $ev['e_date'] ?>）</span><a href="?page=ratings&e_id=<?= urlencode($ev['e_id']) ?>" class="btn-primary" style="padding: 6px 12px;">評分</a></li>
          <?php endwhile; ?>
        </ul>
      <?php else:
          $evStmt = $conn->prepare("SELECT * FROM event WHERE e_id = ?");
          $evStmt->bind_param("s", $rate_e_id);
          $evStmt->execute();
          $evRow = $evStmt->get_result()->fetch_assoc();
          $evStmt->close();
          if (!$evRow):
      ?>
        <p style="color: var(--text-muted);">找不到這場活動。</p>
      <?php else:
          $today = date("Y-m-d");
          $isEnded = $evRow['e_date'] < $today;
          $avgStmt = $conn->prepare("SELECT AVG(score) AS avg_s, COUNT(*) AS cnt FROM event_rating WHERE e_id = ?");
          $avgStmt->bind_param("s", $rate_e_id);
          $avgStmt->execute();
          $avgRow = $avgStmt->get_result()->fetch_assoc();
          $avgStmt->close();
      ?>
        <h3 style="font-size: 20px; color: var(--primary);"><?= htmlspecialchars($evRow['e_name']) ?> <span style="font-size:13px; color:var(--text-muted);">(<?= $evRow['e_date'] ?>)</span></h3>
        <?php if (!$isEnded): ?>
          <p style="color: var(--primary); margin: 10px 0;">⚠️ 這場活動還沒結束，評分在活動結束後才正式開放，下面是評分頁面的預覽，仍可以先看、也可以先留評分。</p>
        <?php endif; ?>
        <p style="color: #cbd5e1; margin: 10px 0;">活動平均評分：<strong style="color: var(--primary);"><?= $avgRow['cnt'] > 0 ? number_format($avgRow['avg_s'], 1) . ' / 5（' . $avgRow['cnt'] . ' 人評過）' : '尚無評分' ?></strong></p>

        <div class="filter-panel">
          <h3 style="font-size: 16px; color: var(--primary); margin-bottom: 12px;">活動評分（保底）</h3>
          <?php if (!$isLogin): ?><p style="color: var(--text-muted);">請先登入再評分。</p>
          <?php else: ?>
          <form method="post" class="filter-row">
            <input type="hidden" name="e_id" value="<?= htmlspecialchars($rate_e_id) ?>">
            <div class="filter-item"><label>分數（1-5）</label>
              <select name="score"><option value="5">5 ★★★★★</option><option value="4">4 ★★★★</option><option value="3">3 ★★★</option><option value="2">2 ★★</option><option value="1">1 ★</option></select>
            </div>
            <div class="filter-item" style="flex:1; min-width:260px;"><label>心得 / 建議</label><input type="text" name="comment" placeholder="例: 活動安排很順，遊戲很好玩"></div>
            <button type="submit" name="add_event_rating" class="btn-primary">送出活動評分</button>
          </form>
          <?php endif; ?>
          <?php
          $listStmt = $conn->prepare("SELECT * FROM event_rating WHERE e_id = ? ORDER BY created_at DESC");
          $listStmt->bind_param("s", $rate_e_id);
          $listStmt->execute();
          $listRes = $listStmt->get_result();
          ?>
          <ul class="item-list" style="margin-top: 14px;">
            <?php if ($listRes->num_rows === 0): ?><li style="color: var(--text-muted); justify-content: center;">尚無活動評分</li>
            <?php else: while ($rr = $listRes->fetch_assoc()): ?>
              <li><span><strong><?= htmlspecialchars($rr['user_id']) ?></strong>：<?= htmlspecialchars($rr['comment'] ?? '') ?></span><span style="color: var(--primary);"><?= intval($rr['score']) ?> / 5</span></li>
            <?php endwhile; endif; ?>
          </ul>
          <?php $listStmt->close(); ?>
        </div>

        <div class="filter-panel">
          <h3 style="font-size: 16px; color: var(--primary); margin-bottom: 12px;">遊戲評分（理想）</h3>
          <?php
          $gStmt2 = $conn->prepare("SELECT g.* FROM game g, event_game eg WHERE g.g_id = eg.g_id AND eg.e_id = ?");
          $gStmt2->bind_param("s", $rate_e_id);
          $gStmt2->execute();
          $gRes2 = $gStmt2->get_result();
          $ratedGames = [];
          while ($gg = $gRes2->fetch_assoc()) $ratedGames[] = $gg;
          $gStmt2->close();
          if (count($ratedGames) === 0):
          ?>
            <p style="color: var(--text-muted);">這場活動還沒有安排遊戲。</p>
          <?php else: foreach ($ratedGames as $gg):
              $gaStmt = $conn->prepare("SELECT AVG(score) AS avg_s, COUNT(*) AS cnt FROM game_rating WHERE g_id = ? AND e_id = ?");
              $gaStmt->bind_param("ss", $gg['g_id'], $rate_e_id);
              $gaStmt->execute();
              $gaRow = $gaStmt->get_result()->fetch_assoc();
              $gaStmt->close();
          ?>
            <div class="sub-section">
              <div class="sub-title"><span><?= htmlspecialchars($gg['g_name']) ?></span><span style="font-size: 12px; color: var(--text-muted);">平均：<?= $gaRow['cnt'] > 0 ? number_format($gaRow['avg_s'], 1) . ' / 5（' . $gaRow['cnt'] . ' 人）' : '尚無評分' ?></span></div>
              <?php if ($isLogin): ?>
              <form method="post" class="filter-row">
                <input type="hidden" name="g_id" value="<?= htmlspecialchars($gg['g_id']) ?>">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($rate_e_id) ?>">
                <div class="filter-item"><label>分數（1-5）</label>
                  <select name="score"><option value="5">5 ★★★★★</option><option value="4">4 ★★★★</option><option value="3">3 ★★★</option><option value="2">2 ★★</option><option value="1">1 ★</option></select>
                </div>
                <div class="filter-item" style="flex:1; min-width:260px;"><label>心得 / 建議</label><input type="text" name="comment" placeholder="例: 這個遊戲很適合破冰"></div>
                <button type="submit" name="add_game_rating" class="btn-primary">送出遊戲評分</button>
              </form>
              <?php else: ?><p style="color: var(--text-muted);">請先登入再評分。</p><?php endif; ?>
            </div>
          <?php endforeach; endif; ?>
        </div>
      <?php endif; endif; ?>
    </main>
  <?php endif; ?>

  <div class="modal-overlay <?= $showModal ? 'open' : '' ?>" id="authModal">
    <div class="modal-box">
      <button class="modal-close" onclick="closeModal()">&times;</button>
      <div class="tabs">
        <button class="tab-btn active" id="tabLogin" onclick="switchTab('login')">會員登入</button>
        <button class="tab-btn" id="tabReg" onclick="switchTab('register')">註冊新帳號</button>
      </div>
      <?php if ($authMsg !== ""): ?>
        <p style="color: <?= $authMsgType === 'success' ? '#4ade80' : '#f87171' ?>; font-size:13px; margin-bottom:12px;"><?= htmlspecialchars($authMsg) ?></p>
      <?php endif; ?>
      <form method="post" id="formLogin">
        <input type="hidden" name="auth_action" value="login">
        <div class="form-group"><label>User ID</label><input type="text" name="login_user" required></div>
        <div class="form-group"><label>Password</label><input type="password" name="login_pass" required></div>
        <button type="submit" class="btn-primary" style="width:100%;">登入系統</button>
      </form>
      <form method="post" id="formReg" style="display:none;">
        <input type="hidden" name="auth_action" value="register">
        <div class="form-group"><label>User ID *</label><input type="text" name="reg_user" required></div>
        <div class="form-group"><label>Password *</label><input type="password" name="reg_pass" required></div>
        <div class="form-group"><label>Gmail *</label><input type="email" name="reg_gmail" required></div>
        <div class="form-group">
          <label>我是 *</label>
          <label style="display:inline; margin-right:16px;"><input type="radio" name="reg_role" value="organizer" style="width:auto;"> 主辦</label>
          <label style="display:inline;"><input type="radio" name="reg_role" value="participant" style="width:auto;" checked> 參加</label>
        </div>
        <button type="submit" class="btn-primary" style="width:100%; background:#10b981;">完成註冊</button>
      </form>
    </div>
  </div>

  <footer>
    資料庫系統期末專題 · 團康遊戲推薦與活動策劃平台（PHP + MariaDB）
  </footer>

<script>
  function openModal(mode) {
    document.getElementById('authModal').classList.add('open');
    switchTab(mode);
  }
  function closeModal() {
    document.getElementById('authModal').classList.remove('open');
  }
  function switchTab(mode) {
    const isLogin = (mode === 'login');
    document.getElementById('formLogin').style.display = isLogin ? 'block' : 'none';
    document.getElementById('formReg').style.display = isLogin ? 'none' : 'block';
    document.getElementById('tabLogin').classList.toggle('active', isLogin);
    document.getElementById('tabReg').classList.toggle('active', !isLogin);
  }
</script>

</body>
</html>
<?php $conn->close(); ?>
