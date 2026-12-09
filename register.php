<?php
require_once __DIR__ . '/config.php';

$role = clean_str($_POST['role'] ?? $_GET['role'] ?? 'participant');
if (!in_array($role, ['organizer', 'participant'], true)) {
    $role = 'participant';
}
$username     = clean_str($_POST['username'] ?? '');
$displayName  = clean_str($_POST['display_name'] ?? '');
$email        = clean_str($_POST['email'] ?? '');
$password     = (string)($_POST['password'] ?? '');
$passwordConf = (string)($_POST['password_confirm'] ?? '');

$errors = [];
$infoMsg = '';
$devLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($username === '' || !preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username)) {
        $errors[] = '帳號名稱需為 4~20 位英文字母、數字或底線。';
    }
    if ($displayName === '') {
        $errors[] = '請輸入顯示名稱／單位名稱。';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/@gmail\.com$/i', $email)) {
        $errors[] = '請輸入有效的 Gmail 信箱（需為 @gmail.com）。';
    }
    if (strlen($password) < 6) {
        $errors[] = '密碼長度至少 6 個字元。';
    }
    if ($password !== $passwordConf) {
        $errors[] = '兩次輸入的密碼不一致。';
    }

    if (empty($errors)) {
        // 檢查「同一個帳號名稱」是否已被使用
        $stmt = $conn->prepare("
            SELECT 1 FROM users WHERE username = ?
            UNION
            SELECT 1 FROM pending_registrations WHERE username = ? AND expires_at > NOW()
        ");
        $stmt->bind_param('ss', $username, $username);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = '帳號名稱「' . e($username) . '」已被使用，請重新輸入其他帳號！';
        }
        $stmt->close();

        // 檢查「同一個 Gmail + 同一個身分（role）」是否已註冊或待驗證
        $roleLabelCheck = ($role === 'organizer') ? '主辦單位' : '參加者';
        $stmt2 = $conn->prepare("
            SELECT 1 FROM users WHERE email = ? AND role = ?
            UNION
            SELECT 1 FROM pending_registrations WHERE email = ? AND role = ? AND expires_at > NOW()
        ");
        $stmt2->bind_param('ssss', $email, $role, $email, $role);
        $stmt2->execute();
        if ($stmt2->get_result()->num_rows > 0) {
            $errors[] = '此 Gmail 信箱「' . e($email) . '」已經註冊過「' . e($roleLabelCheck) . '」身分或正在等待驗證！';
        }
        $stmt2->close();
        
    }

    if (empty($errors)) {
        $conn->query("DELETE FROM pending_registrations WHERE expires_at <= NOW()");

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $pwdHash = password_hash($password, PASSWORD_DEFAULT);

        $ins = $conn->prepare("
            INSERT INTO pending_registrations
                (username, email, password_hash, role, display_name, verify_token_hash, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
        ");
        $ins->bind_param('ssssss', $username, $email, $pwdHash, $role, $displayName, $tokenHash);

        if ($ins->execute()) {
            $verifyUrl = BASE_URL . '/verify_email.php?token=' . urlencode($rawToken);
            $roleLabel = ($role === 'organizer') ? '主辦單位' : '參加者';
            $subject = '【團康遊戲推薦暨活動管理系統】Gmail 註冊信箱驗證';
            $body = "<p>您好，" . e($displayName) . "：</p>"
                  . "<p>您申請註冊身分為「<strong>" . e($roleLabel) . "</strong>」的帳號。請於 30 分鐘內點擊下方連結完成驗證，驗證完成後帳號才會正式建立：</p>"
                  . "<p><a href='" . e($verifyUrl) . "'>" . e($verifyUrl) . "</a></p>"
                  . "<p style='color:#6b7280;font-size:12px;'>為保護您的帳號安全，信件不會顯示您的密碼。</p>";

            $mailRes = send_system_mail($email, $subject, $body, $verifyUrl);
            if ($mailRes['ok']) {
                $infoMsg = $mailRes['msg'];
                $devLink = $mailRes['dev_link'] ?? '';
                $username = $displayName = $email = '';
            } else {
                $errors[] = $mailRes['msg'];
                $devLink = $mailRes['dev_link'] ?? '';
            }
        } else {
            $errors[] = '暫存註冊資料失敗，請稍後再試。';
        }
        $ins->close();
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>註冊帳號 - 團康遊戲推薦暨活動管理系統</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; display: flex; justify-content: center; padding: 40px 16px; margin: 0; }
  .card { background: #fff; padding: 28px 32px; border-radius: 12px; max-width: 440px; width: 100%; box-shadow: 0 2px 12px rgba(0,0,0,.08); box-sizing: border-box; }
  label { display: block; margin-top: 12px; font-weight: bold; }
  input[type="text"], input[type="password"], input[type="email"], select {
    width: 100%; padding: 9px 11px; margin-top: 5px; border: 1px solid #cbd5e1; border-radius: 7px; box-sizing: border-box;
  }
  .btn { margin-top: 18px; width: 100%; padding: 11px; background: #059669; color: #fff; border: none; border-radius: 8px; font-size: 15px; font-weight: bold; cursor: pointer; }
  .err { background: #fef2f2; color: #b91c1c; padding: 10px 14px; border-radius: 8px; margin-bottom: 12px; }
  .ok { background: #ecfdf5; color: #047857; padding: 12px 14px; border-radius: 8px; margin-bottom: 12px; }
</style>
</head>
<body>
<div class="card">
  <h2 style="margin-top:0;">會員註冊</h2>

  <?php if (!empty($errors)): ?>
    <div class="err">
      <?php foreach ($errors as $err) echo '<div>⚠️ ' . e($err) . '</div>'; ?>
      <?php if ($devLink !== ''): ?>
        <div style="margin-top:8px;word-break:break-all;"><a href="<?= e($devLink) ?>">點此使用本機測試驗證連結</a></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($infoMsg !== ''): ?>
    <div class="ok">
      <div>✅ <?= e($infoMsg) ?></div>
      <?php if ($devLink !== ''): ?>
        <div style="margin-top:8px;word-break:break-all;"><a href="<?= e($devLink) ?>">點此使用本機測試驗證連結</a></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="register.php">
    <label>選擇身分</label>
    <select name="role">
      <option value="organizer" <?= $role === 'organizer' ? 'selected' : '' ?>>主辦單位</option>
      <option value="participant" <?= $role === 'participant' ? 'selected' : '' ?>>參加者</option>
    </select>

    <label>帳號名稱（4~20位英數底線）</label>
    <input type="text" name="username" value="<?= e($username) ?>" required>

    <label>顯示名稱／單位名稱</label>
    <input type="text" name="display_name" value="<?= e($displayName) ?>" required>

    <label>Gmail 信箱</label>
    <input type="email" name="email" value="<?= e($email) ?>" placeholder="example@gmail.com" required>

    <label>帳號密碼（至少 6 碼）</label>
    <input type="password" name="password" required>

    <label>確認密碼</label>
    <input type="password" name="password_confirm" required>

    <button type="submit" class="btn">寄送 Gmail 驗證信並註冊</button>
  </form>
  <p style="margin-top:14px;font-size:14px;"><a href="login.php">已有帳號？前往登入</a>｜<a href="index.php">回首頁</a></p>
</div>
</body>
</html>