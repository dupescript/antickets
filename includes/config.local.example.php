<?php
/**
 * Local/Production server configuration template for ANTICKETS.
 *
 * Copy this file to `config.local.php` on the server (for example, Alwaysdata
 * `/home/<account>/www/config.local.php`) and fill in your host credentials.
 * `config.local.php` is git-ignored and blocked by `.htaccess`.
 */

// Database settings (Alwaysdata example: mysql-<account>.alwaysdata.net)
define('ANTICKETS_DB_HOST', 'mysql-youraccount.alwaysdata.net');
define('ANTICKETS_DB_USER', 'youraccount_user');
define('ANTICKETS_DB_PASS', 'your_db_password');
define('ANTICKETS_DB_NAME', 'youraccount_antickets');
define('ANTICKETS_DB_PORT', '3306');

// Optional canonical public URL (prevents Host header injection in emailed links)
// define('ANTICKETS_APP_URL', 'https://youraccount.alwaysdata.net');

// Gmail SMTP settings for email verification, password reset, and support replies
define('ANTICKETS_SMTP_HOST', 'smtp.gmail.com');
define('ANTICKETS_SMTP_USER', 'your_email@gmail.com');
define('ANTICKETS_SMTP_PASS', 'your_16_char_app_password');
define('ANTICKETS_SMTP_PORT', 587);
define('ANTICKETS_SMTP_SECURE', 'tls'); // 'tls' for 587, 'ssl' for 465
define('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER);
define('ANTICKETS_FROM_NAME', 'ANTICKETS');
