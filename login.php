<?php
require_once __DIR__ . '/config.php';

$username = clean_str($_POST['username'] ?? '');
$password = (string)($_POST['password'] ?? '');
$errMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($username === '' || $password === '') {
        $errMsg = '請輸入帳號名稱與密碼。';
    } else {
        $stmt = $conn->prepare("SELECT user_id, username, email, password_hash, role, display_name FROM users WHERE username = ? LIMIT 1");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'user_id'      => (int)$user['user_id'],
                'username'     => $user['username'],
                'email'        => $user['email'],
                'role'         => $user['role'],
                'display_name' => $user['display_name'],
            ];
            header('Location: dashboard.php');
            exit;
        } else {
            $errMsg = '帳號或密碼錯誤，或您尚未完成 Gmail 驗證。';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>登入 - 團康遊戲推薦暨活動管理系統</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; display: flex; justify-content: center; padding: 50px 16px; margin: 0; }
  .card { background: #fff; padding: 28px 32px; border-radius: 12px; max-width: 400px; width: 100%; box-shadow: 0 2px 12px rgba(0,0,0,.08); box-sizing: border-box; }
  label { display: block; margin-top: 12px; font-weight: bold; }
  input { width: 100%; padding: 9px 11px; margin-top: 5px; border: 1px solid #cbd5e1; border-radius: 7px; box-sizing: border-box; }
  .btn { margin-top: 18px; width: 100%; padding: 11px; background: #2563eb; color: #fff; border: none; border-radius: 8px; font-size: 15px; font-weight: bold; cursor: pointer; }
  .err { background: #fef2f2; color: #b91c1c; padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; }
  .links { margin-top: 14px; display: flex; justify-content: space-between; font-size: 14px; }
</style>
</head>
<body>
<div class="card">
  <h2 style="margin-top:0;">系統登入</h2>
  <?php if ($errMsg !== ''): ?>
    <div class="err">❌ <?= e($errMsg) ?></div>
  <?php endif; ?>
  <form method="post" action="login.php">
    <label>帳號名稱</label>
    <input type="text" name="username" value="<?= e($username) ?>" required>

    <label>帳號密碼</label>
    <input type="password" name="password" required>

    <button type="submit" class="btn">登入</button>
  </form>
  <div class="links">
    <a href="forgot_password.php">忘記密碼或帳號？</a>
    <a href="register.php">註冊新帳號</a>
  </div>
</div>
</body>
</html>