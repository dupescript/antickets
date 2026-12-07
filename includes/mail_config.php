<?php
/**
 * ANTICKETS mail configuration.
 *
 * Reads SMTP credentials from `config.local.php` (recommended for production)
 * or environment variables (`ANTICKETS_SMTP_USER`, `ANTICKETS_SMTP_PASS`, etc.).
 * Gmail: Settings > Security > 2-Step Verification > App passwords (16 chars).
 */
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} elseif (file_exists(__DIR__ . '/../config.local.php')) {
    require_once __DIR__ . '/../config.local.php';
}

$smtpEnv = static function (string $key, string $default): string {
    $val = getenv($key);
    return ($val !== false && $val !== '') ? (string)$val : $default;
};

if (!defined('ANTICKETS_SMTP_HOST')) {
    define('ANTICKETS_SMTP_HOST', $smtpEnv('ANTICKETS_SMTP_HOST', 'smtp.gmail.com'));
}
if (!defined('ANTICKETS_SMTP_USER')) {
    define('ANTICKETS_SMTP_USER', $smtpEnv('ANTICKETS_SMTP_USER', 'your_email@gmail.com'));
}
if (!defined('ANTICKETS_SMTP_PASS')) {
    define('ANTICKETS_SMTP_PASS', $smtpEnv('ANTICKETS_SMTP_PASS', 'your_app_password'));
}
if (!defined('ANTICKETS_SMTP_PORT')) {
    define('ANTICKETS_SMTP_PORT', (int)$smtpEnv('ANTICKETS_SMTP_PORT', '587'));
}
if (!defined('ANTICKETS_SMTP_SECURE')) {
    define('ANTICKETS_SMTP_SECURE', $smtpEnv('ANTICKETS_SMTP_SECURE', 'tls'));
}
if (!defined('ANTICKETS_FROM_EMAIL')) {
    define('ANTICKETS_FROM_EMAIL', $smtpEnv('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER));
}
if (!defined('ANTICKETS_FROM_NAME')) {
    define('ANTICKETS_FROM_NAME', $smtpEnv('ANTICKETS_FROM_NAME', 'ANTICKETS'));
}

/**
 * Send an HTML email through PHPMailer.
 * Returns ['ok' => bool, 'error' => string].
 */
function antickets_send_mail(string $to, string $toName, string $subject, string $htmlBody): array
{
    if (strpos(ANTICKETS_SMTP_USER, 'your_email') === 0 || ANTICKETS_SMTP_PASS === 'your_app_password') {
        return ['ok' => false, 'error' => 'Mail is not configured yet. Fill in mail_config.php.'];
    }

    try {
        require_once __DIR__ . '/../PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = ANTICKETS_SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = trim(ANTICKETS_SMTP_USER);
        // Gmail displays app passwords in 4 groups separated by spaces; strip them.
        $mail->Password   = preg_replace('/\s+/', '', ANTICKETS_SMTP_PASS);
        $mail->SMTPSecure = ANTICKETS_SMTP_SECURE;
        $mail->Port       = (int)ANTICKETS_SMTP_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(ANTICKETS_FROM_EMAIL, ANTICKETS_FROM_NAME);
        $mail->addAddress($to, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;

        $mail->send();
        return ['ok' => true, 'error' => ''];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
