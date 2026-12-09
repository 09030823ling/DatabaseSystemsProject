<?php
date_default_timezone_set('Asia/Taipei');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('clean_str')) {
    function clean_str($val): string {
        return trim((string)($val ?? ''));
    }
}

if (!function_exists('e')) {
    function e($val): string {
        return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('require_login')) {
    function require_login(?string $expectedRole = null): array {
        if (empty($_SESSION['user'])) {
            header('Location: login.php');
            exit;
        }
        if ($expectedRole !== null && $_SESSION['user']['role'] !== $expectedRole) {
            header('Location: dashboard.php');
            exit;
        }
        return $_SESSION['user'];
    }
}

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'party_game_system';

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($conn->connect_error) {
    die('資料庫連線失敗：' . htmlspecialchars($conn->connect_error, ENT_QUOTES, 'UTF-8'));
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+08:00'");

// 網址根目錄（檔案放在 htdocs 根目錄即為 http://localhost）
if (!defined('BASE_URL')) {
    define('BASE_URL', 'http://localhost');
}

// Gmail SMTP 設定（請填入 16 碼「應用程式密碼」）
if (!defined('SMTP_HOST')) {
    define('SMTP_HOST', 'smtp.gmail.com');
}
if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', 587);
}
if (!defined('SMTP_USER')) {
    define('SMTP_USER', 'linlovelai1314520@gmail.com');
}
if (!defined('SMTP_PASS')) {
    define('SMTP_PASS', 'qjraudhpynotdvqo');
}
if (!defined('SMTP_FROM_NAME')) {
    define('SMTP_FROM_NAME', '團康遊戲推薦暨活動管理系統');
}

// 寄信失敗時是否顯示備援測試連結（正式測試真實寄信可設為 false）
if (!defined('DEV_SHOW_MAIL_LINK')) {
    define('DEV_SHOW_MAIL_LINK', true);
}

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

function send_system_mail(string $toEmail, string $subject, string $htmlBody, string $devLink = ''): array {
    $phpmailerDir = __DIR__ . '/PHPMailer';
    $hasFiles = file_exists($phpmailerDir . '/PHPMailer.php')
             && file_exists($phpmailerDir . '/SMTP.php')
             && file_exists($phpmailerDir . '/Exception.php');

    $cleanPass = str_replace(' ', '', SMTP_PASS);
    $hasCredentials = SMTP_USER !== ''
                   && $cleanPass !== ''
                   && SMTP_USER !== 'your_gmail@gmail.com'
                   && $cleanPass !== 'your_16_char_app_password';

    if ($hasFiles && $hasCredentials) {
        require_once $phpmailerDir . '/Exception.php';
        require_once $phpmailerDir . '/PHPMailer.php';
        require_once $phpmailerDir . '/SMTP.php';

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = $cleanPass;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ];

            $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;

            $mail->send();
            return [
                'ok'  => true,
                'msg' => '驗證／重設信件已寄出至您的 Gmail 信箱，請前往收件匣或垃圾郵件查收。'
            ];
        } catch (Exception $e) {
            return [
                'ok'       => false,
                'msg'      => '寄信失敗：' . $mail->ErrorInfo,
                'dev_link' => (DEV_SHOW_MAIL_LINK ? $devLink : '')
            ];
        }
    }

    $reason = !$hasFiles
        ? '找不到 PHPMailer 檔案（請確認 C:\\xampp\\htdocs\\PHPMailer\\ 內有 PHPMailer.php、SMTP.php、Exception.php）'
        : '尚未填入有效的 SMTP 帳號或應用程式密碼';

    return [
        'ok'       => false,
        'msg'      => '尚未完成 SMTP 設定：' . $reason . '。',
        'dev_link' => (DEV_SHOW_MAIL_LINK ? $devLink : '')
    ];
}