<?php
if (isset($_GET["verify_email"])) {
    $showModal = true;
    $hash = hash("sha256", trim($_GET["verify_email"]));
    $stmt = $conn->prepare("SELECT id, user_id, expires_at, used_at FROM email_verification_tokens WHERE token_hash = ? LIMIT 1");
    $stmt->bind_param("s", $hash); $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$row) {
        $authMsg = "驗證連結無效，請重新登入並重寄驗證信。"; $authMsgType = "error";
    } elseif ($row["used_at"] !== null) {
        $authMsg = "這個驗證連結已經用過了，請直接登入。"; $authMsgType = "error";
    } elseif (strtotime($row["expires_at"]) < time()) {
        $authMsg = "驗證連結已過期（30 分鐘），請登入頁重寄驗證信。"; $authMsgType = "error";
    } else {
        $u = $conn->prepare("UPDATE member SET email_verified_at = NOW() WHERE user_id = ?");
        $u->bind_param("s", $row["user_id"]); $u->execute(); $u->close();
        $u2 = $conn->prepare("UPDATE email_verification_tokens SET used_at = NOW() WHERE id = ?");
        $u2->bind_param("i", $row["id"]); $u2->execute(); $u2->close();
        $authMsg = "🎉 信箱驗證成功！請登入。"; $authMsgType = "success";
    }
}

if (isset($_GET["reset_password"])) {
    $showModal = true;
    $activeAuthTab = "reset";
    $passwordResetToken = trim($_GET["reset_password"]);
    $hash = hash("sha256", $passwordResetToken);
    $stmt = $conn->prepare("SELECT id, user_id, expires_at, used_at FROM password_reset_tokens WHERE token_hash = ? LIMIT 1");
    $stmt->bind_param("s", $hash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        $authMsg = "密碼重設連結無效，請重新申請。";
        $authMsgType = "error";
    } elseif ($row["used_at"] !== null) {
        $authMsg = "這個密碼重設連結已經用過了，請重新申請。";
        $authMsgType = "error";
    } elseif (strtotime($row["expires_at"]) < time()) {
        $authMsg = "密碼重設連結已過期（30 分鐘），請重新申請。";
        $authMsgType = "error";
    } else {
        $resetReady = true;
        $resetUserId = $row["user_id"];
    }
}



?>