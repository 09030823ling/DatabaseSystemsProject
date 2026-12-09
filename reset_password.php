<?php
require_once 'config.php';

$rawToken = clean_str($_GET['token'] ?? $_POST['token'] ?? '');
$tokenHash = hash('sha256', $rawToken);
$err = '';
$done = false;

$stmt = $conn->prepare("
    SELECT pr.reset_id, pr.user_id, u.username
    FROM password_resets pr
    JOIN users u ON pr.user_id = u.user_id
    WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
    LIMIT 1
");
$stmt->bind_param('s', $tokenHash);
$stmt->execute();
$resetRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resetRow) {
    $newPass = $_POST['new_password'] ?? '';
    $confPass = $_POST['confirm_password'] ?? '';
    if (strlen($newPass) < 6) {
        $err = '新密碼至少需要 6 個字元。';
    } elseif ($newPass !== $confPass) {
        $err = '兩次輸入的新密碼不一致。';
    } else {
        $newHash = password_hash($newPass, PASSWORD_DEFAULT);
        $conn->begin_transaction();
        try {
            $upd = $conn->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $upd->bind_param('si', $newHash, $resetRow['user_id']);
            $upd->execute();
            $upd->close();

            $mark = $conn->prepare("UPDATE password_resets SET used_at = NOW() WHERE reset_id = ?");
            $mark->bind_param('i', $resetRow['reset_id']);
            $mark->execute();
            $mark->close();

            $conn->commit();
            $done = true;
        } catch (Throwable $e) {
            $conn->rollback();
            $err = '密碼更新失敗，請稍後再試。';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>更改密碼</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; display: flex; justify-content: center; padding: 50px 16px; }
  .card { background: #fff; padding: 28px 32px; border-radius: 12px; max-width: 400px; width: 100%; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
  input { width: 100%; padding: 9px 11px; margin-top: 6px; border: 1px solid #cbd5e1; border-radius: 7px; box-sizing: border-box; }
  .btn { margin-top: 16px; width: 100%; padding: 11px; background: #2563eb; color: #fff; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; }
  .err { background: #fef2f2; color: #b91c1c; padding: 10px; border-radius: 8px; margin-bottom: 12px; }
  .ok { background: #ecfdf5; color: #047857; padding: 12px; border-radius: 8px; }
</style>
</head>
<body>
<div class="card">
  <h2 style="margin-top:0;">更改密碼</h2>
  <?php if (!$resetRow && !$done): ?>
    <div class="err">重設連結無效或已過期，請重新申請。</div>
    <a href="forgot_password.php">重新申請忘記密碼</a>
  <?php elseif ($done): ?>
    <div class="ok">✅ 密碼已成功更新！<br><a href="login.php">前往登入</a></div>
  <?php else: ?>
    <p style="font-size:14px;color:#4b5563;">帳號：<strong><?= e($resetRow['username']) ?></strong></p>
    <?php if ($err !== ''): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="token" value="<?= e($rawToken) ?>">
      <label>新密碼（至少 6 碼）</label>
      <input type="password" name="new_password" required>
      <label>確認新密碼</label>
      <input type="password" name="confirm_password" required>
      <button type="submit" class="btn">確認更改密碼</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>