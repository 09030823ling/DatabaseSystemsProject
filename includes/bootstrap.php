<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('請重新整理頁面後再試。'); }
require_once __DIR__ . '/../mailer.php';
require_once __DIR__ . '/../auth_schema.php';

$conn = new mysqli(getenv("DB_HOST") ?: "localhost", getenv("DB_USER") ?: "root", getenv("DB_PASS") ?: "", getenv("DB_NAME") ?: "testdb");
if ($conn->connect_error) {
    http_response_code(503); exit("服務暫時無法使用，請稍後再試。");
}
$conn->set_charset("utf8mb4");
try {
    ensure_auth_schema($conn);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit("帳號服務初始化失敗，請檢查資料庫設定。");
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

$toastMsg = "";
$authMsg = "";
$authMsgType = "";
$authLink = "";
$authLinkLabel = "點我完成信箱驗證";
$passwordResetToken = "";
$resetReady = false;
$resetUserId = "";

$mailConfig = system_mail_config();
$activeAuthTab = in_array($_GET['auth'] ?? '', ['login', 'register'], true) ? $_GET['auth'] : 'login';
$showModal = isset($_GET['auth']);
$defaultRole = ($_GET['role'] ?? '') === 'organizer' ? 'organizer' : 'participant';

?>