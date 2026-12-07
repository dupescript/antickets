<?php
/**
 * Shared email-verification helpers for ANTICKETS.
 *
 * Email verification is optional for sign-up and login, but it is required
 * before a user can complete a ticket payment.
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/mail_config.php';

/**
 * Base URL of the app, e.g. http://localhost/PROJECT.
 * Set ANTICKETS_APP_URL in production to avoid deriving URLs from Host headers.
 */
function antickets_app_base_url(): string
{
    if (defined('ANTICKETS_APP_URL') && trim((string)ANTICKETS_APP_URL) !== '') {
        return rtrim(trim((string)ANTICKETS_APP_URL), '/');
    }
    $envUrl = getenv('ANTICKETS_APP_URL');
    if ($envUrl !== false && trim($envUrl) !== '') {
        return rtrim(trim((string)$envUrl), '/');
    }

    $scheme = antickets_is_https() ? 'https' : 'http';
    $rawHost = antickets_is_trusted_proxy() && !empty($_SERVER['HTTP_X_FORWARDED_HOST'])
        ? trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_HOST'], 2)[0])
        : (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    $host = preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $rawHost) ? $rawHost : 'localhost';
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'] ?? '/')), '/');
    $base = preg_replace('#/(admin|includes)$#', '', $base);

    return $scheme . '://' . $host . $base;
}

/**
 * Build a verification link. $next is an optional in-app path to return to
 * after the email is verified (for example payment.php?...).
 */
function antickets_verification_link(string $token, string $next = ''): string
{
    $link = antickets_app_base_url() . '/verify_account.php?token=' . urlencode($token);

    if ($next !== '') {
        $link .= '&next=' . urlencode($next);
    }

    return $link;
}

/**
 * Clean HTML email with a CTA button plus the full clickable URL underneath.
 */
function antickets_verification_email_body(string $name, string $link): string
{
    $safeName = htmlspecialchars($name !== '' ? $name : 'there', ENT_QUOTES, 'UTF-8');
    $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

    return '<div style="margin:0;padding:32px 16px;background:#F4F7FA;font-family:Arial,Helvetica,sans-serif;color:#102A43;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #D9E2EC;border-radius:14px;overflow:hidden;">'
        . '<tr><td style="background:#102A43;padding:22px 28px;">'
        . '<div style="color:#FF8A00;font-size:21px;font-weight:800;letter-spacing:1.5px;">ANTICKETS</div>'
        . '<div style="color:#B9C2D0;font-size:11px;letter-spacing:2px;margin-top:4px;">YOUR TICKET TO GREAT EXPERIENCES</div>'
        . '</td></tr>'
        . '<tr><td style="padding:32px 28px;">'
        . '<h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#102A43;">Verify your email address</h1>'
        . '<p style="margin:0 0 12px;font-size:14px;line-height:1.7;color:#486581;">Hi ' . $safeName . ',</p>'
        . '<p style="margin:0 0 22px;font-size:14px;line-height:1.7;color:#486581;">Please confirm this email address for your ANTICKETS account. Verification is optional for browsing, but it is required before you can complete a ticket payment.</p>'
        . '<p style="text-align:center;margin:28px 0;">'
        . '<a href="' . $safeLink . '" style="display:inline-block;background:#FF8A00;color:#102A43;text-decoration:none;font-size:15px;font-weight:800;padding:14px 28px;border-radius:8px;">Verify Email Address</a>'
        . '</p>'
        . '<p style="margin:0 0 6px;font-size:12px;line-height:1.6;color:#627D98;">If the button above doesn\'t work, copy and paste or click this link:</p>'
        . '<p style="margin:0 0 24px;font-size:12px;line-height:1.6;word-break:break-all;"><a href="' . $safeLink . '" style="color:#1976D2;">' . $safeLink . '</a></p>'
        . '<p style="margin:0;padding-top:18px;border-top:1px solid #E5E7EB;font-size:12px;line-height:1.6;color:#94A3B8;">This link expires in 24 hours. If you did not create an ANTICKETS account, you can safely ignore this email.</p>'
        . '</td></tr>'
        . '</table>'
        . '</div>';
}

/**
 * Create a fresh, expiring verification token for a user and email the link.
 *
 * Returns ['ok' => bool, 'error' => string, 'link' => string].
 */
function antickets_send_verification_email(
    mysqli $conn,
    int $user_id,
    string $email,
    string $name,
    string $next = ''
): array {
    $token = bin2hex(random_bytes(32));

    $has_expiry = false;
    $column_check = $conn->query("SHOW COLUMNS FROM login LIKE 'verify_token_expires'");
    if ($column_check && $column_check->num_rows > 0) {
        $has_expiry = true;
    }

    if ($has_expiry) {
        // Token lifetime is measured on the database clock so the write and
        // the validation in verify_account.php always agree.
        $stmt = $conn->prepare("UPDATE login SET verify_token = ?, verify_token_expires = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $token, $user_id);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare("UPDATE login SET verify_token = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $token, $user_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    $link = antickets_verification_link($token, $next);
    $body = antickets_verification_email_body($name, $link);

    $result = antickets_send_mail(
        $email,
        $name,
        'Verify your ANTICKETS email address',
        $body
    );

    return [
        'ok'    => (bool)($result['ok'] ?? false),
        'error' => (string)($result['error'] ?? ''),
        'link'  => $link,
    ];
}

/**
 * Validate an in-app redirect path (prevents open redirects).
 */
function antickets_safe_next(string $next): string
{
    $next = trim($next);

    if ($next === '') {
        return '';
    }

    // Block absolute URLs, protocol-relative URLs and CRLF injection.
    if (strpos($next, '://') !== false || preg_match('/[\r\n]/', $next)) {
        return '';
    }

    if ($next[0] === '/' || $next[0] === '\\') {
        return '';
    }

    // Only allow an in-app PHP page with an optional query string.
    if (!preg_match('/^[A-Za-z0-9_\-]+\.php(\?[^\s]*)?$/', $next)) {
        return '';
    }

    return $next;
}
