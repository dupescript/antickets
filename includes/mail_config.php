<?php
/**
 * ANTICKETS mail loader (fail-closed, zero credentials stored here).
 *
 * Define ANTICKETS_SMTP_USER and ANTICKETS_SMTP_PASS in git-ignored
 * `includes/config.local.php` (see `includes/config.local.example.php`) or in
 * process environment variables. Never commit real SMTP credentials here.
 */
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} elseif (file_exists(__DIR__ . '/../config.local.php')) {
    require_once __DIR__ . '/../config.local.php';
}

if (!function_exists('antickets_mail_env')) {
    function antickets_mail_env(string $key, string $default = ''): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        $val = getenv($key);
        return ($val !== false && $val !== '') ? (string)$val : $default;
    }
}

if (!defined('ANTICKETS_SMTP_HOST')) {
    define('ANTICKETS_SMTP_HOST', antickets_mail_env('ANTICKETS_SMTP_HOST', 'smtp.gmail.com'));
}
if (!defined('ANTICKETS_SMTP_USER')) {
    define('ANTICKETS_SMTP_USER', antickets_mail_env('ANTICKETS_SMTP_USER', ''));
}
if (!defined('ANTICKETS_SMTP_PASS')) {
    define('ANTICKETS_SMTP_PASS', antickets_mail_env('ANTICKETS_SMTP_PASS', ''));
}
if (!defined('ANTICKETS_SMTP_PORT')) {
    define('ANTICKETS_SMTP_PORT', (int)antickets_mail_env('ANTICKETS_SMTP_PORT', '587'));
}
if (!defined('ANTICKETS_SMTP_SECURE')) {
    define('ANTICKETS_SMTP_SECURE', antickets_mail_env('ANTICKETS_SMTP_SECURE', 'tls'));
}
if (!defined('ANTICKETS_FROM_EMAIL')) {
    define('ANTICKETS_FROM_EMAIL', antickets_mail_env('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER));
}
if (!defined('ANTICKETS_FROM_NAME')) {
    define('ANTICKETS_FROM_NAME', antickets_mail_env('ANTICKETS_FROM_NAME', 'ANTICKETS'));
}

/**
 * Send an HTML email through PHPMailer.
 * Fails closed when SMTP credentials are not supplied via config.local.php or env.
 * Returns ['ok' => bool, 'error' => string].
 */
function antickets_send_mail(string $to, string $toName, string $subject, string $htmlBody): array
{
    $smtpUser = trim((string)ANTICKETS_SMTP_USER);
    $smtpPass = preg_replace('/\s+/', '', (string)ANTICKETS_SMTP_PASS);
    $fromEmail = trim((string)ANTICKETS_FROM_EMAIL);

    if (
        $smtpUser === '' ||
        $smtpPass === '' ||
        strpos($smtpUser, 'your_email') === 0 ||
        strpos($smtpPass, 'your_') === 0 ||
        !filter_var($smtpUser, FILTER_VALIDATE_EMAIL)
    ) {
        return ['ok' => false, 'error' => 'Mail is not configured. Set ANTICKETS_SMTP_USER and ANTICKETS_SMTP_PASS in includes/config.local.php or environment variables.'];
    }

    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = $smtpUser;
    }

    try {
        require_once __DIR__ . '/../PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = ANTICKETS_SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = ANTICKETS_SMTP_SECURE;
        $mail->Port       = (int)ANTICKETS_SMTP_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($fromEmail, ANTICKETS_FROM_NAME);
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
