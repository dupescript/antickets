<?php
/**
 * Shared database configuration and connection helper for ANTICKETS.
 *
 * Production credentials can be placed in a git-ignored `config.local.php`
 * (see `config.local.example.php`) or environment variables. When neither is
 * present, local XAMPP defaults (`localhost`, `root`, `""`, `user`, `3306`) apply.
 */

if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} elseif (file_exists(__DIR__ . '/../config.local.php')) {
    require_once __DIR__ . '/../config.local.php';
}

require_once __DIR__ . '/session.php';

if (!function_exists('antickets_env')) {
    function antickets_env(string $key, string $default = ''): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        $val = getenv($key);
        return ($val !== false && $val !== '') ? (string)$val : $default;
    }
}

if (!function_exists('antickets_db_connect')) {
    function antickets_db_connect(bool $dieOnError = true): ?mysqli
    {
        static $conn = null;
        if ($conn instanceof mysqli) {
            return $conn;
        }

        $host = antickets_env('ANTICKETS_DB_HOST', 'localhost');
        $user = antickets_env('ANTICKETS_DB_USER', 'root');
        $pass = antickets_env('ANTICKETS_DB_PASS', '');
        $name = antickets_env('ANTICKETS_DB_NAME', 'user');
        $port = (int)antickets_env('ANTICKETS_DB_PORT', '3306');

        try {
            $candidate = @new mysqli($host, $user, $pass, $name, $port);
        } catch (Throwable $e) {
            error_log('ANTICKETS DB connection failed: ' . $e->getMessage());
            if ($dieOnError) {
                die('Database connection failed.');
            }
            return null;
        }

        if ($candidate->connect_error) {
            error_log('ANTICKETS DB connection failed: ' . $candidate->connect_error);
            if ($dieOnError) {
                die('Database connection failed.');
            }
            return null;
        }

        $candidate->set_charset('utf8mb4');
        $conn = $candidate;
        return $conn;
    }
}

$host     = antickets_env('ANTICKETS_DB_HOST', 'localhost');
$user     = antickets_env('ANTICKETS_DB_USER', 'root');
$password = antickets_env('ANTICKETS_DB_PASS', '');
$db       = antickets_env('ANTICKETS_DB_NAME', 'user');

if (!defined('ANTICKETS_LAZY_DB')) {
    $data = antickets_db_connect();
}
