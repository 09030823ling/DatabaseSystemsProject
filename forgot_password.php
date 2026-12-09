<?php
require_once 'config.php';

$email = clean_str($_POST['email'] ?? '');
$msg = '';
$devLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = '請輸入正確的電子郵箱格式。';
    } else {
        $stmt = $conn->prepare("SELECT user_id, username, display_name FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user) {
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiresAt = date('Y-m-d H:i:s', time() + 1800);

            $ins = $conn->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)");
            $ins->bind_param('iss', $user['user_id'], $tokenHash, $expiresAt);
            $ins->execute();
            $ins->close();

            $resetUrl = BASE_URL . '/reset_password.php?token=' . urlencode($rawToken);
            $subject = '【團康遊戲推薦暨活動管理系統】密碼重設與帳號提醒';
            $body = "<p>您好，" . e($user['display_name']) . "：</p>
                     <p>您的登入帳號名稱為：<strong>" . e($user['username']) . "</strong></p>
                     <p>若要更改密碼，請於 30 分鐘內點擊下方連結：</p>
                     <p><a href='" . e($resetUrl) . "'>" . e($resetUrl) . "</a></p>";

            $mailRes = send_system_mail($email, $subject, $body, $resetUrl);
            $msg = $mailRes['msg'];
            $devLink = $mailRes['dev_link'] ?? '';
        } else {
            // 避免洩漏帳號是否存在，採統一提示
            $msg = '若此電子郵箱已註冊，系統已寄出重設密碼與帳號提醒信件。';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>忘記密碼或帳號</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; display: flex; justify-content: center; padding: 50px 16px; }
  .card { background: #fff; padding: 28px 32px; border-radius: 12px; max-width: 420px; width: 100%; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
  input { width: 100%; padding: 9px 11px; margin-top: 6px; border: 1px solid #cbd5e1; border-radius: 7px; box-sizing: border-box; }
  .btn { margin-top: 16px; width: 100%; padding: 11px; background: #2563eb; color: #fff; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; }
  .box { background: #eff6ff; color: #1e40af; padding: 12px; border-radius: 8px; margin-bottom: 12px; }
</style>
</head>
<body>
<div class="card">
  <h2 style="margin-top:0;">忘記密碼或帳號</h2>
  <p style="color:#6b7280;font-size:14px;">輸入您註冊時使用的 Gmail 電子郵箱，系統將寄出更改密碼連結。</p>
  <?php if ($msg !== ''): ?>
    <div class="box">
      <div><?= e($msg) ?></div>
      <?php if ($devLink !== ''): ?>
        <div style="margin-top:8px;word-break:break-all;"><a href="<?= e($devLink) ?>">點此前往更改密碼頁面（測試連結）</a></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <form method="post">
    <label>電子郵箱（Gmail）</label>
    <input type="email" name="email" value="<?= e($email) ?>" required>
    <button type="submit" class="btn">寄送重設郵件</button>
  </form>
  <p style="margin-top:14px;font-size:14px;"><a href="login.php">返回登入頁</a></p>
</div>
</body>
</html>