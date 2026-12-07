<?php
/**
 * ANTICKETS mail configuration — EXAMPLE TEMPLATE.
 *
 * Copy this file to `mail_config.php` and fill in a real Gmail account +
 * App Password. `mail_config.php` is git-ignored and must never be committed.
 *
 * Gmail: Settings > Security > 2-Step Verification > App passwords
 * (16 chars, shown in 4 groups; spaces are stripped at send time).
 */
define('ANTICKETS_SMTP_HOST', 'smtp.gmail.com');
define('ANTICKETS_SMTP_USER', 'your_email@gmail.com');       // <-- your Gmail address
define('ANTICKETS_SMTP_PASS', 'your_app_password');          // <-- your 16-char Gmail App Password
define('ANTICKETS_SMTP_PORT', 587);
define('ANTICKETS_SMTP_SECURE', 'tls');                      // tls for 587, ssl for 465
define('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER);
define('ANTICKETS_FROM_NAME', 'ANTICKETS');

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
        require_once __DIR__ . '/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/PHPMailer/src/SMTP.php';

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
