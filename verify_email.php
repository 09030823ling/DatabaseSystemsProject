<?php
require_once __DIR__ . '/config.php';

$rawToken = clean_str($_GET['token'] ?? '');
$statusMsg = '';
$success = false;

if ($rawToken !== '') {
    $tokenHash = hash('sha256', $rawToken);
    $stmt = $conn->prepare("
        SELECT * FROM pending_registrations
        WHERE verify_token_hash = ? AND expires_at > NOW()
        LIMIT 1
    ");
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $pending = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($pending) {
        $conn->begin_transaction();
        try {
            $ins = $conn->prepare("
                INSERT INTO users (username, email, password_hash, role, display_name, email_verified_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $ins->bind_param(
                'sssss',
                $pending['username'],
                $pending['email'],
                $pending['password_hash'],
                $pending['role'],
                $pending['display_name']
            );
            $ins->execute();
            $ins->close();

            $del = $conn->prepare("DELETE FROM pending_registrations WHERE pending_id = ?");
            $del->bind_param('i', $pending['pending_id']);
            $del->execute();
            $del->close();

            $conn->commit();
            $success = true;
            $statusMsg = 'Gmail 驗證成功！您的帳號「' . e($pending['username']) . '」已正式建立，現在可以登入系統。';
        } catch (Throwable $ex) {
            $conn->rollback();
            $statusMsg = '驗證寫入失敗，可能此帳號或信箱已被完成註冊。';
        }
    } else {
        $statusMsg = '驗證連結無效或已逾時（30 分鐘），請重新註冊。';
    }
} else {
    $statusMsg = '缺少驗證參數。';
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>Gmail 驗證結果</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; display: flex; justify-content: center; align-items: center; min-height: 80vh; margin: 0; }
  .box { background: #fff; padding: 32px; border-radius: 12px; max-width: 440px; text-align: center; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
  a.btn { display: inline-block; margin-top: 16px; padding: 10px 20px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 8px; font-weight: bold; }
</style>
</head>
<body>
<div class="box">
  <h2><?= $success ? '✅ 驗證完成' : '⚠️ 驗證未完成' ?></h2>
  <p><?= e($statusMsg) ?></p>
  <a class="btn" href="login.php">前往登入頁</a>
</div>
</body>
</html>