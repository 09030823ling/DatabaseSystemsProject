<?php

function system_mail_config(): array {
    $config = [
        'smtp_host' => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
        'smtp_port' => (int)(getenv('SMTP_PORT') ?: 587),
        'smtp_user' => getenv('SMTP_USER') ?: '',
        'smtp_pass' => getenv('SMTP_PASS') ?: '',
        'from_name' => getenv('SMTP_FROM_NAME') ?: 'PARTY LAB 團康遊戲推薦暨活動管理系統',
        'dev_show_link' => false,
    ];

    $localPath = __DIR__ . '/config.local.php';
    if (is_file($localPath)) {
        $localConfig = require $localPath;
        if (is_array($localConfig)) {
            $config = array_merge($config, $localConfig);
        }
    }

    return $config;
}

function send_system_mail(string $toEmail, string $subject, string $htmlBody, string $devLink = ''): array {
    $config = system_mail_config();
    $mailerPath = __DIR__ . '/PHPMailer';
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
        if (!is_file($mailerPath . '/' . $file)) {
            return [
                'ok' => false,
                'msg' => '找不到 PHPMailer 檔案，無法寄送郵件。',
                'dev_link' => !empty($config['dev_show_link']) ? $devLink : '',
            ];
        }
        require_once $mailerPath . '/' . $file;
    }

    $password = str_replace(' ', '', (string)$config['smtp_pass']);
    if ($config['smtp_user'] === '' || $password === '') {
        return [
            'ok' => false,
            'msg' => 'SMTP 尚未設定，請檢查寄件帳號與應用程式密碼。',
            'dev_link' => !empty($config['dev_show_link']) ? $devLink : '',
        ];
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = (string)$config['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = (string)$config['smtp_user'];
        $mail->Password = $password;
        $mail->Port = (int)$config['smtp_port'];
        $mail->SMTPSecure = $mail->Port === 465
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 20;
        $mail->setFrom((string)$config['smtp_user'], (string)$config['from_name']);
        $mail->addAddress($toEmail);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = trim(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", $htmlBody)));
        $mail->send();

        return ['ok' => true, 'msg' => '郵件已寄出，請查看收件匣或垃圾郵件。'];
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        return [
            'ok' => false,
            'msg' => '郵件寄送失敗：' . $mail->ErrorInfo,
            'dev_link' => !empty($config['dev_show_link']) ? $devLink : '',
        ];
    }
}
