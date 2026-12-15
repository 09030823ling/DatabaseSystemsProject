<?php
function sendVerifyMail($cfg, $to, $link) {
    $escapedLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
    $body = "<p>您好：</p><p>請於 30 分鐘內點擊以下連結完成信箱驗證：</p>"
          . "<p><a href='" . $escapedLink . "'>" . $escapedLink . "</a></p>"
          . "<p>如果不是您註冊的，請忽略這封信。</p>";
    return send_system_mail($to, 'PARTY LAB 信箱驗證', $body, $link);
}
function makeVerifyToken($conn, $uid) {
    $token = bin2hex(random_bytes(32));
    $hash = hash("sha256", $token); 

    $del = $conn->prepare("DELETE FROM email_verification_tokens WHERE user_id = ? AND used_at IS NULL");
    $del->bind_param("s", $uid); $del->execute(); $del->close();
    $ins = $conn->prepare("INSERT INTO email_verification_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))");
    $ins->bind_param("ss", $uid, $hash); $ins->execute(); $ins->close();
    $scheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
    $base = $scheme . "://" . ($_SERVER["HTTP_HOST"] ?? "localhost") . strtok($_SERVER["REQUEST_URI"] ?? "/index.php", "?");
    return $base . "?verify_email=" . $token;
}
function issueVerification($conn, $cfg, $uid, $email, &$authLink) {
    $link = makeVerifyToken($conn, $uid);
    $result = sendVerifyMail($cfg, $email, $link);
    if ($result['ok']) return "驗證信已寄到 " . $email . "，請點信裡的連結（30 分鐘內有效）完成驗證後再登入。";
    if (!empty($cfg["dev_show_link"])) { $authLink = $link; return "SMTP 尚未設定（本機 demo 模式），請直接點下面的驗證連結（30 分鐘內有效）。"; }
    return "驗證信寄送失敗：" . $result['msg'];
}

function sendPasswordResetMail($cfg, $to, $link) {
    $escapedLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
    $body = "<p>您好：</p><p>您已申請重設 PARTY LAB 帳號密碼，請於 30 分鐘內點擊以下連結：</p>"
          . "<p><a href='" . $escapedLink . "'>" . $escapedLink . "</a></p>"
          . "<p>連結使用後即失效。如果不是您申請的，請忽略這封信。</p>";
    return send_system_mail($to, 'PARTY LAB 密碼重設', $body, $link);
}

function makePasswordResetToken($conn, $uid) {
    $token = bin2hex(random_bytes(32));
    $hash = hash("sha256", $token);
    $del = $conn->prepare("DELETE FROM password_reset_tokens WHERE user_id = ? AND used_at IS NULL");
    $del->bind_param("s", $uid);
    $del->execute();
    $del->close();
    $ins = $conn->prepare("INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))");
    $ins->bind_param("ss", $uid, $hash);
    $ins->execute();
    $ins->close();
    $scheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
    $base = $scheme . "://" . ($_SERVER["HTTP_HOST"] ?? "localhost") . strtok($_SERVER["REQUEST_URI"] ?? "/index.php", "?");
    return $base . "?reset_password=" . $token;
}

function issuePasswordReset($conn, $cfg, $uid, $email, &$authLink) {
    $link = makePasswordResetToken($conn, $uid);
    $result = sendPasswordResetMail($cfg, $email, $link);
    if ($result['ok']) return "如果帳號與 Email 相符，重設密碼連結已寄出（30 分鐘內有效）。";
    if (!empty($cfg["dev_show_link"])) {
        $authLink = $link;
        return "SMTP 尚未設定（本機 demo 模式），請直接點下面的重設密碼連結（30 分鐘內有效）。";
    }
    return "密碼重設郵件寄送失敗，請稍後再試。";
}
$isLogin = isset($_SESSION["user_id"]);
$accountRole = $_SESSION["role"] ?? "";
$activeRole = $_SESSION["active_role"] ?? $accountRole;
$myRole = $accountRole === "organizer" && in_array($activeRole, ["organizer", "participant"], true)
    ? $activeRole
    : $accountRole;
$myId = $_SESSION["user_id"] ?? "";



function ensureOrganizer($conn, $myId, $myRole) {
    if ($myId === "" || $myRole !== "organizer") return null;
    $s = $conn->prepare("SELECT o_id, o_name, user_id FROM organizer WHERE user_id = ? LIMIT 1");
    if (!$s) throw new RuntimeException("Unable to load organizer profile.");
    $s->bind_param("s", $myId); $s->execute();
    $row = $s->get_result()->fetch_assoc(); $s->close();
    if ($row) return $row;

    $legacyId = substr($myId, 0, 20);
    $legacyStmt = $conn->prepare("SELECT o_id, o_name, user_id FROM organizer WHERE o_id = ? LIMIT 1");
    if (!$legacyStmt) throw new RuntimeException("Unable to inspect legacy organizer profile.");
    $legacyStmt->bind_param("s", $legacyId);
    $legacyStmt->execute();
    $legacyRow = $legacyStmt->get_result()->fetch_assoc();
    $legacyStmt->close();
    if ($legacyRow && $legacyRow["user_id"] === null && $legacyRow["o_name"] === $myId) {
        $linkStmt = $conn->prepare("UPDATE organizer SET user_id = ? WHERE o_id = ? AND user_id IS NULL AND o_name = ?");
        if (!$linkStmt) throw new RuntimeException("Unable to link legacy organizer profile.");
        $linkStmt->bind_param("sss", $myId, $legacyId, $myId);
        $linkStmt->execute();
        $linkStmt->close();

        $s = $conn->prepare("SELECT o_id, o_name, user_id FROM organizer WHERE user_id = ? LIMIT 1");
        if (!$s) throw new RuntimeException("Unable to reload organizer profile.");
        $s->bind_param("s", $myId); $s->execute();
        $row = $s->get_result()->fetch_assoc(); $s->close();
        if ($row) return $row;
    }

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $oid = $attempt === 0
            ? $legacyId
            : substr($myId, 0, 9) . "-" . bin2hex(random_bytes(5));
        $ins = $conn->prepare("INSERT INTO organizer (o_id, o_name, user_id) VALUES (?, ?, ?)");
        if (!$ins) throw new RuntimeException("Unable to create organizer profile.");
        $ins->bind_param("sss", $oid, $myId, $myId);
        try {
            $ins->execute();
        } catch (mysqli_sql_exception $exception) {
            $ins->close();
            if ((int)$exception->getCode() === 1062) continue;
            throw $exception;
        }
        $ins->close();

        $s = $conn->prepare("SELECT o_id, o_name, user_id FROM organizer WHERE user_id = ? LIMIT 1");
        if (!$s) throw new RuntimeException("Unable to reload organizer profile.");
        $s->bind_param("s", $myId); $s->execute();
        $row = $s->get_result()->fetch_assoc(); $s->close();
        if ($row) return $row;
    }
    return null;
}
function myOrganizerId($conn, $myId, $myRole = "organizer") {
    $row = ensureOrganizer($conn, $myId, $myRole);
    return $row ? $row["o_id"] : "";
}


function nextAutoId($conn, $table, $col, $prefix) {
    $start = strlen($prefix) + 1;
    $r = $conn->query("SELECT MAX(CAST(SUBSTRING($col, $start) AS UNSIGNED)) AS max_no FROM $table WHERE $col REGEXP '^" . $prefix . "[0-9]+$'");
    $row = $r ? $r->fetch_assoc() : null;
    $next = intval($row["max_no"] ?? 0) + 1;
    return $prefix . str_pad((string)$next, 2, "0", STR_PAD_LEFT);
}
function nextEventId($conn) { return nextAutoId($conn, "event", "e_id", "E"); }


if ($isLogin && $myRole === "organizer") ensureOrganizer($conn, $myId, $myRole);


foreach (["game", "game_variant"] as $tbl) {
    $c = $conn->query("SHOW COLUMNS FROM $tbl LIKE 'created_by'");
    if ($c && $c->num_rows === 0) $conn->query("ALTER TABLE $tbl ADD COLUMN created_by VARCHAR(30) NULL DEFAULT NULL");
}
function canEditOwned($row, $myId, $myRole) {
    return $myRole === "organizer" && $row && ($row["created_by"] === $myId);
}



function isMyEvent($conn, $myId, $myRole, $e_id) {
    if ($myRole !== "organizer" || $e_id === "") return false;
    $s = $conn->prepare("SELECT o_id FROM event WHERE e_id = ? LIMIT 1");
    $s->bind_param("s", $e_id);
    $s->execute();
    $r = $s->get_result();
    if ($r->num_rows === 0) { $s->close(); return false; }
    $ok = ($r->fetch_assoc()["o_id"] === myOrganizerId($conn, $myId, $myRole));
    $s->close();
    return $ok;
}







function syncEventGameProps($conn, $e_id, $g_id, $v_id) {
    $needsProp = true; 

    if ($v_id !== "" && $v_id !== null) {
        $vs = $conn->prepare("SELECT has_prop FROM game_variant WHERE v_id = ? AND g_id = ? LIMIT 1");
        $vs->bind_param("ss", $v_id, $g_id); $vs->execute();
        $vr = $vs->get_result()->fetch_assoc(); $vs->close();
        $needsProp = $vr ? intval($vr["has_prop"]) === 1 : true;
    }
    if ($needsProp) {
        $ap = $conn->prepare("INSERT IGNORE INTO event_prop (e_id, g_id, prop_name, quantity, note) SELECT ?, gp.g_id, p.prop_name, 1, '' FROM game_prop gp, prop p WHERE gp.prop_id = p.prop_id AND gp.g_id = ?");
        $ap->bind_param("ss", $e_id, $g_id); $ap->execute(); $ap->close();
    } else {
        $dp = $conn->prepare("DELETE ep FROM event_prop ep, game_prop gp, prop p WHERE ep.prop_name = p.prop_name AND gp.prop_id = p.prop_id AND gp.g_id = ep.g_id AND ep.e_id = ? AND ep.g_id = ?");
        $dp->bind_param("ss", $e_id, $g_id); $dp->execute(); $dp->close();
    }
    return $needsProp;
}

function normalizeEventGameOrder($conn, $e_id) {
    $select = $conn->prepare("SELECT g_id FROM event_game WHERE e_id = ? ORDER BY play_order ASC, g_id ASC");
    if (!$select) return false;
    $select->bind_param("s", $e_id);
    if (!$select->execute()) { $select->close(); return false; }
    $result = $select->get_result();
    $gameIds = [];
    while ($row = $result->fetch_assoc()) $gameIds[] = $row["g_id"];
    $select->close();

    $update = $conn->prepare("UPDATE event_game SET play_order = ? WHERE e_id = ? AND g_id = ?");
    if (!$update) return false;
    foreach ($gameIds as $index => $g_id) {
        $playOrder = $index + 1;
        $update->bind_param("iss", $playOrder, $e_id, $g_id);
        if (!$update->execute()) { $update->close(); return false; }
    }
    $update->close();
    return true;
}


function versionLabel($variantName) {
    return !empty($variantName) ? "變體：" . $variantName : "原版";
}

function randomEventSecretKey() {
    $alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
    $key = "";
    for ($i = 0; $i < 6; $i++) {
        $key .= $alphabet[random_int(0, 25)];
    }
    return $key;
}

function generateUniqueEventSecretKey($conn) {
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $key = randomEventSecretKey();
        $stmt = $conn->prepare("SELECT e_id FROM event WHERE secret_key = ? LIMIT 1");
        if (!$stmt) throw new RuntimeException("Unable to check event secret key availability.");
        $stmt->bind_param("s", $key);
        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException("Unable to check event secret key availability.");
        }
        $result = $stmt->get_result();
        if (!$result) {
            $stmt->close();
            throw new RuntimeException("Unable to read event secret key availability.");
        }
        $exists = $result->num_rows > 0;
        $result->free();
        $stmt->close();
        if (!$exists) return $key;
    }
    throw new RuntimeException("Unable to generate a unique event secret key.");
}

function ensureEventSecretKeyIndex($conn) {
    $index = $conn->query("SHOW INDEX FROM event WHERE Key_name = 'uq_event_secret_key'");
    if (!$index) throw new RuntimeException("Unable to check event secret key index.");
    if ($index->num_rows > 0) return;

    $result = $conn->query("SELECT e_id, is_public, secret_key FROM event ORDER BY e_id");
    if (!$result) throw new RuntimeException("Unable to load event secret keys.");
    $events = [];
    while ($row = $result->fetch_assoc()) $events[] = $row;
    $result->free();

    $usedKeys = [];
    $updates = [];
    foreach ($events as $event) {
        if ((int)$event["is_public"] === 1) {
            if ($event["secret_key"] !== null) {
                $updates[] = ["e_id" => $event["e_id"], "secret_key" => null];
            }
            continue;
        }

        $key = strtoupper(trim((string)$event["secret_key"]));
        if (preg_match('/^[A-Z]{6}$/D', $key) && !isset($usedKeys[$key])) {
            $usedKeys[$key] = true;
            if ($key !== $event["secret_key"]) {
                $updates[] = ["e_id" => $event["e_id"], "secret_key" => $key];
            }
        } else {
            $updates[] = ["e_id" => $event["e_id"], "secret_key" => false];
        }
    }

    $update = $conn->prepare("UPDATE event SET secret_key = ? WHERE e_id = ?");
    if (!$update) throw new RuntimeException("Unable to prepare event secret key update.");
    foreach ($updates as $item) {
        $key = $item["secret_key"];
        if ($key === false) {
            do {
                $key = randomEventSecretKey();
            } while (isset($usedKeys[$key]));
            $usedKeys[$key] = true;
        }
        $eventId = $item["e_id"];
        $update->bind_param("ss", $key, $eventId);
        if (!$update->execute()) {
            $update->close();
            throw new RuntimeException("Unable to update an event secret key.");
        }
    }
    $update->close();

    $index = $conn->query("SHOW INDEX FROM event WHERE Key_name = 'uq_event_secret_key'");
    if (!$index) throw new RuntimeException("Unable to recheck event secret key index.");
    if ($index->num_rows === 0) {
        try {
            if (!$conn->query("ALTER TABLE event ADD UNIQUE KEY uq_event_secret_key (secret_key)")) {
                throw new RuntimeException("Unable to create event secret key index.");
            }
        } catch (mysqli_sql_exception $exception) {
            $index = $conn->query("SHOW INDEX FROM event WHERE Key_name = 'uq_event_secret_key'");
            if (!$index || $index->num_rows === 0) throw $exception;
        }
    }
}

try {
    ensureEventSecretKeyIndex($conn);
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit("活動密鑰初始化失敗，請檢查資料庫設定與權限。");
}


?>