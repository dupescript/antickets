<?php
/**
 * Shared session cookie hardening and CSRF helpers for ANTICKETS.
 */

if (!function_exists('antickets_is_trusted_proxy')) {
    function antickets_is_trusted_proxy(): bool
    {
        $trustFlag = defined('ANTICKETS_TRUST_PROXY')
            ? ANTICKETS_TRUST_PROXY
            : getenv('ANTICKETS_TRUST_PROXY');

        $enabled = is_bool($trustFlag)
            ? $trustFlag
            : in_array(strtolower(trim((string)$trustFlag)), ['1', 'true', 'yes', 'on'], true);

        if (!$enabled) {
            return false;
        }

        $list = defined('ANTICKETS_TRUSTED_PROXIES')
            ? (string)ANTICKETS_TRUSTED_PROXIES
            : (string)(getenv('ANTICKETS_TRUSTED_PROXIES') ?: '');

        $list = trim($list);
        if ($list === '') {
            return true;
        }

        $remoteAddr = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remoteAddr === '') {
            return false;
        }

        foreach (array_map('trim', explode(',', $list)) as $allowed) {
            if ($allowed !== '' && $remoteAddr === $allowed) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('antickets_is_https')) {
    function antickets_is_https(): bool
    {
        if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        ) {
            return true;
        }

        if (antickets_is_trusted_proxy() && isset($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $proto = strtolower(trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'], 2)[0]));
            return $proto === 'https';
        }

        return false;
    }
}

if (!function_exists('antickets_session_start')) {
    function antickets_session_start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => antickets_is_https(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }
}

if (!function_exists('antickets_csrf_token')) {
    function antickets_csrf_token(): string
    {
        antickets_session_start();
        if (empty($_SESSION['antickets_csrf']) || !is_string($_SESSION['antickets_csrf'])) {
            $_SESSION['antickets_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['antickets_csrf'];
    }
}

if (!function_exists('antickets_csrf_field')) {
    function antickets_csrf_field(): string
    {
        $token = htmlspecialchars(antickets_csrf_token(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }
}

if (!function_exists('antickets_verify_csrf')) {
    function antickets_verify_csrf(?string $submitted = null): bool
    {
        $token = $submitted ?? ($_POST['csrf_token'] ?? '');
        if (!is_string($token) || $token === '') {
            return false;
        }
        return hash_equals(antickets_csrf_token(), $token);
    }
}
