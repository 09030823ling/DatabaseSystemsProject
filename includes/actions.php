<?php
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    if (isset($_POST["switch_mode"])) {
        if (!$isLogin || ($_SESSION["role"] ?? "") !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以切換登入模式。";
        } else {
            $requestedMode = $_POST["active_role"] ?? "";
            if (!in_array($requestedMode, ["organizer", "participant"], true)) {
                $toastMsg = "❌ 無效的登入模式。";
            } else {
                $_SESSION["active_role"] = $requestedMode;
                $myRole = $requestedMode;
                $toastMsg = $requestedMode === "participant"
                    ? "已切換至參加者模式；仍使用目前的主辦帳號。"
                    : "已切換至主辦模式。";
                if ($myRole === "organizer") ensureOrganizer($conn, $myId, $myRole);
            }
        }
    }

    if (isset($_POST["auth_action"])) {
        $showModal = true;
        $action = $_POST["auth_action"];

        if ($action === "login") {
            $uid = trim($_POST["login_user"] ?? "");
            $pwd = trim($_POST["login_pass"] ?? "");
            $stmt = $conn->prepare("SELECT password, gmail, role, email_verified_at FROM member WHERE user_id = ?");
            $stmt->bind_param("s", $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res->num_rows > 0) {
                $row = $res->fetch_assoc();
                if (password_verify($pwd, $row["password"]) && empty($row["email_verified_at"])) {
                    $authMsg = "信箱尚未驗證，請先點驗證信裡的連結；沒收到可用下方「重寄驗證信」。";
                    $authMsgType = "error";
                } elseif (password_verify($pwd, $row["password"])) { 

                    session_regenerate_id(true);
                    $_SESSION["user_id"] = $uid;
                    $_SESSION["gmail"] = $row["gmail"];
                    $_SESSION["role"] = $row["role"];
                    $_SESSION["active_role"] = $row["role"];
                    $myId = $uid;
                    $myRole = $row["role"];
                    $isLogin = true;
                    ensureOrganizer($conn, $myId, $myRole);
                    $showModal = false;
                } else {
                    $authMsg = "密碼錯誤！";
                    $authMsgType = "error";
                }
            } else {
                $authMsg = "查無此 帳號，請先註冊！";
                $authMsgType = "error";
            }
            $stmt->close();
        } elseif ($action === "register") {
            $uid = trim($_POST["reg_user"] ?? "");
            $pwd = trim($_POST["reg_pass"] ?? "");
            $gmail = trim($_POST["reg_gmail"] ?? "");
            $role = ($_POST["reg_role"] ?? "participant") === "organizer" ? "organizer" : "participant";
            $check = $conn->prepare("SELECT user_id FROM member WHERE user_id = ? OR gmail = ?");
            $check->bind_param("ss", $uid, $gmail);
            $check->execute();
            if (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                $authMsg = "請填正確的 Email！";
                $authMsgType = "error";
            } elseif ($check->get_result()->num_rows > 0) {
                $authMsg = "此 帳號 或 Email 已被使用！";
                $authMsgType = "error";
            } else {
                $pwdHash = password_hash($pwd, PASSWORD_DEFAULT); 

                $ins = $conn->prepare("INSERT INTO member (user_id, password, gmail, role) VALUES (?, ?, ?, ?)");
                $ins->bind_param("ssss", $uid, $pwdHash, $gmail, $role);
                if ($ins->execute()) {
                    

                    if ($role === "organizer") {
                        $og = $conn->prepare("INSERT IGNORE INTO organizer (o_id, o_name, user_id) VALUES (?, ?, ?)");
                        $og->bind_param("sss", $uid, $uid, $uid);
                        $og->execute();
                        $og->close();
                    }
                    $authMsg = "🎉 註冊成功！" . issueVerification($conn, $mailConfig, $uid, $gmail, $authLink);
                    $authMsgType = "success";
                }
                $ins->close();
            }
            $check->close();
        } elseif ($action === "resend") {
            $uid = trim($_POST["resend_user"] ?? "");
            $pwd = trim($_POST["resend_pass"] ?? "");
            $stmt = $conn->prepare("SELECT password, gmail, email_verified_at FROM member WHERE user_id = ?");
            $stmt->bind_param("s", $uid); $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$row || !password_verify($pwd, $row["password"])) {
                $authMsg = "帳號 或密碼錯誤，無法重寄。"; $authMsgType = "error";
            } elseif (!empty($row["email_verified_at"])) {
                $authMsg = "信箱已經驗證過了，請直接登入。"; $authMsgType = "success";
            } else {
                $authMsg = issueVerification($conn, $mailConfig, $uid, $row["gmail"], $authLink);
                $authMsgType = "success";
            }
        } elseif ($action === "forgot_password") {
            $gmail = trim($_POST["forgot_email"] ?? "");
            if (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                $authMsg = "請輸入正確的註冊 Email！";
                $authMsgType = "error";
                $showModal = true;
                $activeAuthTab = "forgot";
            } else {
            $stmt = $conn->prepare("SELECT user_id, gmail FROM member WHERE gmail = ? LIMIT 1");
            $stmt->bind_param("s", $gmail);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $uid = $row["user_id"];
                $authMsg = "已找回帳號：" . $uid . "。" . issuePasswordReset($conn, $mailConfig, $uid, $row["gmail"], $authLink);
                $authLinkLabel = "點我重設密碼";
            } else {
                $authMsg = "如果帳號與 Email 相符，重設密碼連結已寄出（30 分鐘內有效）。";
            }
            $authMsgType = "success";
            $showModal = true;
            $activeAuthTab = "login";
            }
        } elseif ($action === "reset_password") {
            $showModal = true;
            $activeAuthTab = "reset";
            $passwordResetToken = trim($_POST["reset_token"] ?? "");
            $newPassword = (string)($_POST["reset_pass"] ?? "");
            $confirmPassword = (string)($_POST["reset_pass_confirm"] ?? "");
            if (strlen($newPassword) < 8) {
                $authMsg = "新密碼至少需要 8 個字元。";
                $authMsgType = "error";
                $resetReady = $passwordResetToken !== "";
                $activeAuthTab = "reset";
            } elseif ($newPassword !== $confirmPassword) {
                $authMsg = "兩次輸入的新密碼不一致。";
                $authMsgType = "error";
                $resetReady = $passwordResetToken !== "";
                $activeAuthTab = "reset";
            } else {
                $hash = hash("sha256", $passwordResetToken);
                $stmt = $conn->prepare("SELECT id, user_id, expires_at, used_at FROM password_reset_tokens WHERE token_hash = ? LIMIT 1");
                $stmt->bind_param("s", $hash);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row || $row["used_at"] !== null || strtotime($row["expires_at"]) < time()) {
                    $authMsg = "密碼重設連結無效或已過期，請重新申請。";
                    $authMsgType = "error";
                    $resetReady = false;
                } else {
                    $resetUserId = $row["user_id"];
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $update = $conn->prepare("UPDATE member SET password = ? WHERE user_id = ?");
                    $update->bind_param("ss", $newHash, $row["user_id"]);
                    if ($update->execute()) {
                        $update->close();
                        $used = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
                        $used->bind_param("s", $row["user_id"]);
                        $used->execute();
                        $used->close();
                        $passwordResetToken = "";
                        $resetReady = false;
                        $activeAuthTab = "login";
                        $authMsg = "密碼重設成功，請使用新密碼登入。";
                        $authMsgType = "success";
                    } else {
                        $update->close();
                        $authMsg = "密碼重設失敗，請稍後再試。";
                        $authMsgType = "error";
                        $resetReady = true;
                    }
                }
            }
        }
    }

    

    if (isset($_POST["add_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以建立活動，請先用主辦帳號登入。";
        } else {
            $e_name = trim($_POST["e_name"] ?? "");

            $e_date = $_POST["e_date"] ?? "";
            $e_p_num = intval($_POST["e_p_num"] ?? 0);
            $o_id = myOrganizerId($conn, $myId, $myRole);
            $is_public = !empty($_POST["is_public"]) ? 1 : 0;
            $target_duration = max(5, intval($_POST["target_duration_mins"] ?? 15)); 

            $location_type = trim($_POST["location_type"] ?? "室內");
            if ($e_name === "") {
                $toastMsg = "❌ 請輸入活動名稱。";
            } elseif ($o_id === "") {
                $toastMsg = "❌ 無法載入主辦資料，請重新登入後再試。";
            } else {
                $done = false; $e_id = "";
                for ($try = 0; $try < 5 && !$done; $try++) {
                    $e_id = nextEventId($conn);
                    if ($is_public === 1) {
                        $stmt = $conn->prepare("INSERT INTO event (e_id, e_name, e_date, e_p_num, o_id, is_public, secret_key, target_duration_mins, location_type) VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?)");
                        $stmt->bind_param("sssisiis", $e_id, $e_name, $e_date, $e_p_num, $o_id, $is_public, $target_duration, $location_type);
                    } else {
                        $secret_key = generateUniqueEventSecretKey($conn);
                        $stmt = $conn->prepare("INSERT INTO event (e_id, e_name, e_date, e_p_num, o_id, is_public, secret_key, target_duration_mins, location_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("sssisisis", $e_id, $e_name, $e_date, $e_p_num, $o_id, $is_public, $secret_key, $target_duration, $location_type);
                    }
                    try {
                        $done = $stmt->execute();
                    } catch (mysqli_sql_exception $exception) {
                        $stmt->close();
                        if ((int)$exception->getCode() === 1062) continue;
                        error_log("Event insert failed with MySQL error " . $exception->getCode() . ".");
                        $toastMsg = "❌ 建立活動失敗，請檢查欄位或資料庫設定後再試。";
                        break;
                    }
                    $stmt->close();
                }
                if ($done) {
                    $toastMsg = "✅ 已成功建立新活動：「" . htmlspecialchars($e_name) . "」！";
                } elseif ($toastMsg === "") {
                    $toastMsg = "❌ 建立活動失敗，請稍後再試。";
                }
            }
        }
    }

    

    if (isset($_POST["edit_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以修改活動。";
        } else {
            $e_id = trim($_POST["e_id"]);
            $e_name = trim($_POST["e_name"]);
            $e_date = $_POST["e_date"];
            $e_p_num = intval($_POST["e_p_num"]);
            $o_id = myOrganizerId($conn, $myId, $myRole);
            $is_public = !empty($_POST["is_public"]) ? 1 : 0;
            $target_duration = max(5, intval($_POST["target_duration_mins"] ?? 15));
            $location_type = trim($_POST["location_type"] ?? "室內");
            if ($is_public === 1) {
                $stmt = $conn->prepare("UPDATE event SET e_name=?, e_date=?, e_p_num=?, is_public=?, secret_key=NULL, target_duration_mins=?, location_type=? WHERE e_id=? AND o_id=?");
                $stmt->bind_param("ssiiisss", $e_name, $e_date, $e_p_num, $is_public, $target_duration, $location_type, $e_id, $o_id);
            } else {
                $existingStmt = $conn->prepare("SELECT secret_key FROM event WHERE e_id=? AND o_id=? LIMIT 1");
                $existingStmt->bind_param("ss", $e_id, $o_id);
                $existingStmt->execute();
                $existingEvent = $existingStmt->get_result()->fetch_assoc();
                $existingStmt->close();
                $secret_key = $existingEvent["secret_key"] ?? null;
                $keepSecretKey = is_string($secret_key) && preg_match('/^[A-Z]{6}$/D', $secret_key);
                $updated = false;
                for ($try = 0; $try < 5 && !$updated; $try++) {
                    if (!$keepSecretKey) $secret_key = generateUniqueEventSecretKey($conn);
                    $stmt = $conn->prepare("UPDATE event SET e_name=?, e_date=?, e_p_num=?, is_public=?, secret_key=?, target_duration_mins=?, location_type=? WHERE e_id=? AND o_id=?");
                    $stmt->bind_param("ssiisisss", $e_name, $e_date, $e_p_num, $is_public, $secret_key, $target_duration, $location_type, $e_id, $o_id);
                    try {
                        $updated = $stmt->execute();
                    } catch (mysqli_sql_exception $exception) {
                        $stmt->close();
                        if (!$keepSecretKey && (int)$exception->getCode() === 1062) continue;
                        throw $exception;
                    }
                    $stmt->close();
                }
                if ($updated) {
                    $toastMsg = "✅ 已更新活動：「" . htmlspecialchars($e_name) . "」！";
                } else {
                    $toastMsg = "❌ 修改活動失敗：";
                }
            }
            if ($is_public === 1) {
                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $toastMsg = "✅ 已更新活動：「" . htmlspecialchars($e_name) . "」！";
                } else {
                    $toastMsg = "❌ 修改活動失敗：";
                }
                $stmt->close();
            }
        }
    }

    

    if (isset($_POST["delete_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 只有主辦帳號可以刪除活動。";
        } else {
            $e_id = $_POST["e_id"];
            $o_id = myOrganizerId($conn, $myId, $myRole);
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

    

    if (isset($_POST["join_event"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再報名參加活動。";
        } elseif ($myRole !== "participant") {
            $toastMsg = "❌ 請切換到參加者模式再報名。";
        } else {
            $e_id = $_POST["join_e_id"];
            $p_id = $myId . "-" . $e_id;
            $chk = $conn->prepare("SELECT p_id FROM participant WHERE e_id=? AND user_id=?");
            $chk->bind_param("ss", $e_id, $myId);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $toastMsg = "⚠ 你已經報名過這場活動了。";
            } else {
                $stmt = $conn->prepare("INSERT INTO participant (p_id, p_name, e_id, user_id) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $p_id, $myId, $e_id, $myId);
                if ($stmt->execute()) {
                    $toastMsg = "✅ 報名成功！主辦那邊已經可以看到你了。";
                } else {
                    $toastMsg = "❌ 報名失敗：";
                }
                $stmt->close();
            }
            $chk->close();
        }
    }

    

    if (isset($_POST["reorder_event_games"])) {
        $e_id = trim($_POST["e_id"] ?? "");
        $orderedIds = $_POST["ordered_g_ids"] ?? null;
        if (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能調整自己建立的活動遊戲順序。";
        } elseif (!is_array($orderedIds) || count($orderedIds) === 0) {
            $toastMsg = "❌ 遊戲順序資料無效，請重新整理後再試。";
        } else {
            $validIds = true;
            foreach ($orderedIds as $g_id) {
                if (!is_string($g_id) || $g_id === "") { $validIds = false; break; }
            }
            if (!$validIds || count(array_unique($orderedIds)) !== count($orderedIds)) {
                $toastMsg = "❌ 遊戲順序資料無效，請重新整理後再試。";
            } else {
                try {
                    $conn->begin_transaction();
                    $current = $conn->prepare("SELECT g_id FROM event_game WHERE e_id = ? FOR UPDATE");
                    $current->bind_param("s", $e_id);
                    $current->execute();
                    $currentResult = $current->get_result();
                    $currentIds = [];
                    while ($row = $currentResult->fetch_assoc()) $currentIds[] = $row["g_id"];
                    $current->close();

                    $expected = $currentIds;
                    $submitted = $orderedIds;
                    sort($expected, SORT_STRING);
                    sort($submitted, SORT_STRING);
                    if ($expected !== $submitted) {
                        $conn->rollback();
                        $toastMsg = "❌ 活動遊戲清單已變更，請重新整理後再調整順序。";
                    } else {
                        $update = $conn->prepare("UPDATE event_game SET play_order = ? WHERE e_id = ? AND g_id = ?");
                        $saved = true;
                        foreach ($orderedIds as $index => $g_id) {
                            $playOrder = $index + 1;
                            $update->bind_param("iss", $playOrder, $e_id, $g_id);
                            if (!$update->execute()) { $saved = false; break; }
                        }
                        $update->close();
                        if ($saved) {
                            $conn->commit();
                            $toastMsg = "✅ 遊戲順序已儲存。";
                        } else {
                            $conn->rollback();
                            $toastMsg = "❌ 儲存遊戲順序失敗，請稍後再試。";
                        }
                    }
                } catch (mysqli_sql_exception $exception) {
                    $conn->rollback();
                    error_log("Event game reorder failed with MySQL error " . $exception->getCode() . ".");
                    $toastMsg = "❌ 儲存遊戲順序失敗，請稍後再試。";
                }
            }
        }
    }

    if (isset($_POST["assign_game_to_event"])) {
        $e_id = $_POST["assign_e_id"];
        $g_id = $_POST["assign_g_id"];
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入，才能把遊戲排進活動。";
        } elseif (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能把遊戲排進自己建立的活動。";
        } elseif ($e_id !== "" && $g_id !== "") {
            

            $v_id = trim($_POST["assign_v_id"] ?? "");
            $positionStmt = $conn->prepare("SELECT play_order FROM event_game WHERE e_id = ? AND g_id = ? LIMIT 1");
            $positionStmt->bind_param("ss", $e_id, $g_id);
            $positionStmt->execute();
            $existingPosition = $positionStmt->get_result()->fetch_assoc();
            $positionStmt->close();
            if ($existingPosition) {
                $play_order = max(1, intval($existingPosition["play_order"]));
            } else {
                $positionStmt = $conn->prepare("SELECT COALESCE(MAX(play_order), 0) + 1 AS next_order FROM event_game WHERE e_id = ?");
                $positionStmt->bind_param("s", $e_id);
                $positionStmt->execute();
                $play_order = intval($positionStmt->get_result()->fetch_assoc()["next_order"] ?? 1);
                $positionStmt->close();
            }
            $variantName = "";
            if ($v_id !== "") {
                $vc = $conn->prepare("SELECT v.v_id, v.v_name FROM game_variant v, game g WHERE v.g_id = g.g_id AND v.v_id = ? AND g.g_id = ?");
                $vc->bind_param("ss", $v_id, $g_id);
                $vc->execute();
                $vrow = $vc->get_result()->fetch_assoc();
                if (!$vrow) { $v_id = ""; } else { $variantName = $vrow["v_name"]; }
                $vc->close();
            }
            if ($v_id === "") {
                $stmt = $conn->prepare("INSERT INTO event_game (e_id, g_id, v_id, play_order) VALUES (?, ?, NULL, ?) ON DUPLICATE KEY UPDATE v_id=NULL, play_order=VALUES(play_order)");
                $stmt->bind_param("ssi", $e_id, $g_id, $play_order);
            } else {
                $stmt = $conn->prepare("INSERT INTO event_game (e_id, g_id, v_id, play_order) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE v_id=VALUES(v_id), play_order=VALUES(play_order)");
                $stmt->bind_param("sssi", $e_id, $g_id, $v_id, $play_order);
            }
            try {
                $conn->begin_transaction();
                $assigned = $stmt->execute();
                if ($assigned) {
                    $needsProp = syncEventGameProps($conn, $e_id, $g_id, $v_id);
                    $assigned = normalizeEventGameOrder($conn, $e_id);
                }
                if ($assigned) $conn->commit();
                else $conn->rollback();
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                $assigned = false;
                error_log("Event game assignment failed with MySQL error " . $exception->getCode() . ".");
                $toastMsg = "❌ 加入遊戲失敗，請確認活動與遊戲資料後再試。";
            }
            if ($assigned) {
                $toastMsg = "🎯 已安排進活動（" . versionLabel($variantName) . "）" . ($needsProp ? "，所需道具已自動帶入活動道具清單！" : "，這個變體不需道具，自動帶入的道具已移除。");
            } elseif ($toastMsg === "") {
                $toastMsg = "❌ 加入遊戲失敗，請確認活動與遊戲資料後再試。";
            }
            $stmt->close();
        } else {
            $toastMsg = "❌ 請選擇活動和遊戲後再加入。";
        }
    }

    

    if (isset($_POST["remove_game_from_event"])) {
        $e_id = $_POST["e_id"];
        $g_id = $_POST["g_id"];
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入。";
        } elseif (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能修改自己建立的活動。";
        } else {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare("DELETE FROM event_game WHERE e_id=? AND g_id=?");
                $stmt->bind_param("ss", $e_id, $g_id);
                $removed = $stmt->execute();
                $stmt->close();
                $dp = $conn->prepare("DELETE FROM event_prop WHERE e_id=? AND g_id=?");
                $dp->bind_param("ss", $e_id, $g_id);
                $propsRemoved = $dp->execute();
                $dp->close();
                if ($removed && $propsRemoved && normalizeEventGameOrder($conn, $e_id)) {
                    $conn->commit();
                    $toastMsg = "✅ 已從活動移除該遊戲，自動帶入的活動道具也一併清掉。";
                } else {
                    $conn->rollback();
                    $toastMsg = "❌ 移除遊戲或更新遊戲順序失敗，請稍後再試。";
                }
            } catch (mysqli_sql_exception $exception) {
                $conn->rollback();
                error_log("Event game removal failed with MySQL error " . $exception->getCode() . ".");
                $toastMsg = "❌ 移除遊戲或更新遊戲順序失敗，請稍後再試。";
            }
        }
    }

    

    if (isset($_POST["add_variant"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入，才能新增遊戲變體。";
        } else {
        $v_name = trim($_POST["v_name"]); 

        $v_rules = trim($_POST["v_rules"]);
        $g_id = $_POST["base_g_id"];
        $has_prop = isset($_POST["has_prop"]) ? 1 : 0;
        if ($v_name !== "" && $g_id !== "") {
            $done = false; $v_id = "";
            for ($try = 0; $try < 5 && !$done; $try++) {
                $v_id = nextAutoId($conn, "game_variant", "v_id", "V");
                $stmt = $conn->prepare("INSERT INTO game_variant (v_id, v_name, v_rules, g_id, has_prop, created_by) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssis", $v_id, $v_name, $v_rules, $g_id, $has_prop, $myId);
                $done = $stmt->execute();
                $stmt->close();
            }
            $toastMsg = $done ? " 已成功新增遊戲變體：「" . htmlspecialchars($v_name) . "」（編號 " . htmlspecialchars($v_id) . "）！挑遊戲加入活動時就能直接選這個變體。" : "❌ 新增變體失敗：";
        }
        }
    }

    

    if (isset($_POST["add_prop_event"])) {
        if ($myRole !== "organizer") {
            $toastMsg = "❌ 請先用主辦帳號登入，才能新增道具。";
        } else {
        $prop_name = trim($_POST["prop_name"] ?? "");
        $bind_g_id = trim($_POST["bind_g_id"] ?? "");
        $ev_id = trim($_POST["e_id"] ?? "");
        $gameCheck = $conn->prepare("SELECT g_id FROM event_game WHERE e_id = ? AND g_id = ? LIMIT 1");
        $gameCheck->bind_param("ss", $ev_id, $bind_g_id);
        $gameCheck->execute();
        $gameIsInEvent = $gameCheck->get_result()->num_rows > 0;
        $gameCheck->close();
        if ($prop_name !== "" && $ev_id !== "" && isMyEvent($conn, $myId, $myRole, $ev_id) && $gameIsInEvent) {
            $chk = $conn->prepare("SELECT prop_id FROM prop WHERE prop_name = ? LIMIT 1");
            $chk->bind_param("s", $prop_name); $chk->execute();
            $exist = $chk->get_result()->fetch_assoc(); $chk->close();
            $prop_id = $exist ? $exist["prop_id"] : "";
            $done = $exist ? true : false;
            for ($try = 0; $try < 5 && !$done; $try++) {
                $prop_id = nextAutoId($conn, "prop", "prop_id", "PR");
                $stmt = $conn->prepare("INSERT INTO prop (prop_id, prop_name) VALUES (?, ?)");
                $stmt->bind_param("ss", $prop_id, $prop_name);
                $done = $stmt->execute();
                $stmt->close();
            }
            if ($done) {
                if ($bind_g_id !== "") {
                    $gp = $conn->prepare("INSERT IGNORE INTO game_prop (g_id, prop_id) VALUES (?, ?)");
                    $gp->bind_param("ss", $bind_g_id, $prop_id);
                    $gp->execute();
                    $gp->close();
                    $ep = $conn->prepare("INSERT IGNORE INTO event_prop (e_id, g_id, prop_name, quantity, note) VALUES (?, ?, ?, 1, '')");
                    $ep->bind_param("sss", $ev_id, $bind_g_id, $prop_name);
                    $ep->execute();
                    $ep->close();
                }
                $toastMsg = "✅ 已新增道具：「" . htmlspecialchars($prop_name) . "」。";
            } else {
                $toastMsg = "❌ 新增道具失敗，請稍後再試。";
            }
        } elseif ($prop_name !== "") {
            $toastMsg = "❌ 請選擇這場活動已安排的遊戲再新增道具。";
        }
        }
    }

    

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

    

    if (isset($_POST["add_event_rating"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再評分。";
        } elseif ($myRole !== "participant") {
            $toastMsg = "❌ 請切換到參加者模式再評分。";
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
                $toastMsg = "❌ 評分失敗：";
            }
            $stmt->close();
        }
    }

    

    if (isset($_POST["add_game_rating"])) {
        if (!$isLogin) {
            $toastMsg = "❌ 請先登入再評分。";
        } elseif ($myRole !== "participant") {
            $toastMsg = "❌ 請切換到參加者模式再評分。";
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
                $toastMsg = "❌ 評分失敗：";
            }
            $stmt->close();
        }
    }
    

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

    

    if (isset($_POST["add_game"])) {
        if ($myRole !== "organizer") { $toastMsg = "❌ 請先用主辦帳號登入，才能新增遊戲。"; }
        else {
            $g_name = trim($_POST["g_name"] ?? ""); $category = trim($_POST["category"] ?? "團康");
            $p_min = max(1, intval($_POST["p_min"] ?? 4)); $p_max = max($p_min, intval($_POST["p_max"] ?? 20));
            $gtime = max(1, intval($_POST["time"] ?? 15)); $gloc = trim($_POST["location_type"] ?? "室內");
            $rules = trim($_POST["rules"] ?? ""); $ps = trim($_POST["ps"] ?? "");
            if ($g_name !== "" && $rules !== "") {
                $done = false; $g_id = "";
                for ($try = 0; $try < 5 && !$done; $try++) {
                    $g_id = nextAutoId($conn, "game", "g_id", "G");
                    $stmt = $conn->prepare("INSERT INTO game (g_id, g_name, category, p_min, p_max, time, location_type, stars, age, rules, ps, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, '全齡', ?, ?, ?)");
                    $stmt->bind_param("sssiiissss", $g_id, $g_name, $category, $p_min, $p_max, $gtime, $gloc, $rules, $ps, $myId);
                    $done = $stmt->execute(); $stmt->close();
                }
                $toastMsg = $done ? " 已新增遊戲：「" . htmlspecialchars($g_name) . "」（編號 " . htmlspecialchars($g_id) . "）！" : "❌ 新增遊戲失敗：";
            }
        }
    }
    if (isset($_POST["edit_game"]) || isset($_POST["delete_game"])) {
        $g_id = $_POST["g_id"] ?? "";
        $chk = $conn->prepare("SELECT * FROM game WHERE g_id = ? LIMIT 1");
        $chk->bind_param("s", $g_id); $chk->execute();
        $grow = $chk->get_result()->fetch_assoc(); $chk->close();
        if (!canEditOwned($grow, $myId, $myRole)) {
            $toastMsg = "❌ 只有主辦可以編輯/刪除遊戲，自己建立的遊戲只有建立者能改。";
        } elseif (isset($_POST["delete_game"])) {
            $stmt = $conn->prepare("DELETE FROM game WHERE g_id = ?");
            $stmt->bind_param("s", $g_id);
            $toastMsg = $stmt->execute() ? "✅ 已刪除遊戲，相關變體、活動安排、收藏與評分一併清除。" : "❌ 刪除遊戲失敗：";
            $stmt->close();
        } else {
            $g_name = trim($_POST["g_name"] ?? ""); $category = trim($_POST["category"] ?? "團康");
            $p_min = max(1, intval($_POST["p_min"] ?? 4)); $p_max = max($p_min, intval($_POST["p_max"] ?? 20));
            $gtime = max(1, intval($_POST["time"] ?? 15)); $gloc = trim($_POST["location_type"] ?? "室內");
            $rules = trim($_POST["rules"] ?? ""); $ps = trim($_POST["ps"] ?? "");
            if ($g_name !== "" && $rules !== "") {
                $stmt = $conn->prepare("UPDATE game SET g_name=?, category=?, p_min=?, p_max=?, time=?, location_type=?, rules=?, ps=?, created_by=COALESCE(created_by, ?) WHERE g_id=?");
                $stmt->bind_param("ssiiisssss", $g_name, $category, $p_min, $p_max, $gtime, $gloc, $rules, $ps, $myId, $g_id);
                $toastMsg = $stmt->execute() ? "✅ 已更新遊戲：「" . htmlspecialchars($g_name) . "」！" : "❌ 更新遊戲失敗：";
                $stmt->close();
            }
        }
    }
    if (isset($_POST["edit_variant"]) || isset($_POST["delete_variant"])) {
        $v_id = $_POST["v_id"] ?? "";
        $chk = $conn->prepare("SELECT * FROM game_variant WHERE v_id = ? LIMIT 1");
        $chk->bind_param("s", $v_id); $chk->execute();
        $vrow = $chk->get_result()->fetch_assoc(); $chk->close();
        if (!canEditOwned($vrow, $myId, $myRole)) {
            $toastMsg = "❌ 只有主辦可以編輯/刪除變體，自己建立的變體只有建立者能改。";
        } elseif (isset($_POST["delete_variant"])) {
            

            $aff = [];
            $as = $conn->prepare("SELECT e_id, g_id FROM event_game WHERE v_id = ?");
            $as->bind_param("s", $v_id); $as->execute();
            $ar = $as->get_result(); while ($arow = $ar->fetch_assoc()) $aff[] = $arow; $as->close();
            $stmt = $conn->prepare("DELETE FROM game_variant WHERE v_id = ?");
            $stmt->bind_param("s", $v_id);
            if ($stmt->execute()) {
                foreach ($aff as $arow) syncEventGameProps($conn, $arow["e_id"], $arow["g_id"], "");
                $toastMsg = "✅ 已刪除變體；原本選用它的活動已自動改回原版，道具也跟著原版同步。";
            } else {
                $toastMsg = "❌ 刪除變體失敗：";
            }
            $stmt->close();
        } else {
            $v_name = trim($_POST["v_name"] ?? ""); $v_rules = trim($_POST["v_rules"] ?? "");
            $g_id = $_POST["base_g_id"] ?? $vrow["g_id"]; $has_prop = isset($_POST["has_prop"]) ? 1 : 0;
            if ($v_name !== "" && $v_rules !== "") {
                $stmt = $conn->prepare("UPDATE game_variant SET v_name=?, v_rules=?, g_id=?, has_prop=?, created_by=COALESCE(created_by, ?) WHERE v_id=?");
                $stmt->bind_param("sssiss", $v_name, $v_rules, $g_id, $has_prop, $myId, $v_id);
                if ($stmt->execute()) {
                    if ($g_id !== $vrow["g_id"]) {
                        $fix = $conn->prepare("UPDATE event_game SET v_id=NULL WHERE v_id=? AND g_id<>?");
                        $fix->bind_param("ss", $v_id, $g_id); $fix->execute(); $fix->close();
                    }
                    

                    $as = $conn->prepare("SELECT e_id, g_id, v_id FROM event_game WHERE v_id = ? OR (g_id = ? AND v_id IS NULL)");
                    $as->bind_param("ss", $v_id, $vrow["g_id"]); $as->execute();
                    $ar = $as->get_result(); while ($arow = $ar->fetch_assoc()) syncEventGameProps($conn, $arow["e_id"], $arow["g_id"], $arow["v_id"] ?? ""); $as->close();
                    $toastMsg = "✅ 已更新變體：「" . htmlspecialchars($v_name) . "」！選用它的活動道具已同步。";
                } else $toastMsg = "❌ 更新變體失敗：";
                $stmt->close();
            }
        }
    }
    if (isset($_POST["update_event_game"])) {
        $e_id = $_POST["e_id"] ?? ""; $g_id = $_POST["g_id"] ?? "";
        if (!isMyEvent($conn, $myId, $myRole, $e_id)) {
            $toastMsg = "❌ 只能修改自己建立的活動的安排。";
        } else {
            $v_id = trim($_POST["assign_v_id"] ?? "");
            $variantName = "";
            if ($v_id !== "") {
                $vc = $conn->prepare("SELECT v_id, v_name FROM game_variant WHERE v_id=? AND g_id=?");
                $vc->bind_param("ss", $v_id, $g_id); $vc->execute();
                $vrow = $vc->get_result()->fetch_assoc();
                if (!$vrow) { $v_id = ""; } else { $variantName = $vrow["v_name"]; }
                $vc->close();
            }
            if ($v_id === "") {
                $stmt = $conn->prepare("UPDATE event_game SET v_id=NULL WHERE e_id=? AND g_id=?");
                $stmt->bind_param("ss", $e_id, $g_id);
            } else {
                $stmt = $conn->prepare("UPDATE event_game SET v_id=? WHERE e_id=? AND g_id=?");
                $stmt->bind_param("sss", $v_id, $e_id, $g_id);
            }
            if ($stmt->execute()) {
                $needsProp = syncEventGameProps($conn, $e_id, $g_id, $v_id);
                if (normalizeEventGameOrder($conn, $e_id)) {
                    $toastMsg = "✅ 已更新安排：現在玩的是「" . versionLabel($variantName) . "」" . ($needsProp ? "，道具已同步帶入。" : "，這個變體不需道具，自動帶入的道具已移除。");
                } else {
                    $toastMsg = "❌ 遊戲版本已更新，但順序整理失敗，請重新整理後再試。";
                }
            } else {
                $toastMsg = "❌ 更新安排失敗：";
            }
            $stmt->close();
        }
    }
    if (isset($_POST["delete_event_rating"]) || isset($_POST["delete_game_rating"])) {
        if (!$isLogin) { $toastMsg = "❌ 請先登入。"; }
        elseif ($myRole !== "participant") { $toastMsg = "❌ 請切換到參加者模式再刪除評分。"; }
        else {
            $rid = intval($_POST["r_id"] ?? 0);
            $tbl = isset($_POST["delete_event_rating"]) ? "event_rating" : "game_rating";
            $stmt = $conn->prepare("DELETE FROM $tbl WHERE r_id=? AND user_id=?");
            $stmt->bind_param("is", $rid, $myId); $stmt->execute();
            $toastMsg = $stmt->affected_rows > 0 ? "✅ 已刪除你的評分。" : "❌ 只能刪除自己的評分。";
            $stmt->close();
        }
    }
    if (isset($_POST["leave_event"])) {
        if (!$isLogin) { $toastMsg = "❌ 請先登入。"; }
        elseif ($myRole !== "participant") { $toastMsg = "❌ 請切換到參加者模式再取消報名。"; }
        else {
            $e_id = $_POST["e_id"] ?? "";
            $stmt = $conn->prepare("DELETE FROM participant WHERE e_id=? AND user_id=?");
            $stmt->bind_param("ss", $e_id, $myId); $stmt->execute();
            $toastMsg = $stmt->affected_rows > 0 ? "✅ 已取消報名這場活動。" : "⚠ 你沒有報名這場活動。";
            $stmt->close();
        }
    }
}

