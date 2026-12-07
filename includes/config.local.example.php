<?php
/**
 * Local/Production server configuration template for ANTICKETS.
 *
 * Copy this file to `includes/config.local.php` (git-ignored and blocked by `.htaccess`)
 * and fill in your host database, canonical app URL, and Gmail SMTP App Password.
 */

// Database settings (local XAMPP defaults: localhost, root, "", user, 3306)
define('ANTICKETS_DB_HOST', 'mysql-youraccount.alwaysdata.net');
define('ANTICKETS_DB_USER', 'youraccount_user');
define('ANTICKETS_DB_PASS', 'your_db_password');
define('ANTICKETS_DB_NAME', 'youraccount_antickets');
define('ANTICKETS_DB_PORT', '3306');

// Recommended in production: canonical public URL (prevents Host header injection in emailed links)
// define('ANTICKETS_APP_URL', 'https://your-domain.example');

// Reverse proxy trust (enable only when running behind a known HTTPS reverse proxy)
// define('ANTICKETS_TRUST_PROXY', false);
// define('ANTICKETS_TRUSTED_PROXIES', ''); // Optional comma-separated proxy IPs, e.g. '127.0.0.1,10.0.0.1'

// Gmail SMTP settings for email verification, password reset, and support replies
define('ANTICKETS_SMTP_HOST', 'smtp.gmail.com');
define('ANTICKETS_SMTP_USER', 'your_email@gmail.com');
define('ANTICKETS_SMTP_PASS', 'your_16_char_app_password');
define('ANTICKETS_SMTP_PORT', 587);
define('ANTICKETS_SMTP_SECURE', 'tls'); // 'tls' for 587, 'ssl' for 465
define('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER);
define('ANTICKETS_FROM_NAME', 'ANTICKETS');
