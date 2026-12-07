<?php
/**
 * ANTICKETS mail configuration reference.
 *
 * Do NOT copy credentials into tracked files. Copy `includes/config.local.example.php`
 * to `includes/config.local.php` (git-ignored) and define the SMTP constants below,
 * or provide them as environment variables. `includes/mail_config.php` loads those
 * settings automatically and fails closed if credentials are absent.
 *
 * Gmail: Settings > Security > 2-Step Verification > App passwords
 * (16 chars, shown in 4 groups; spaces are stripped at send time).
 */
define('ANTICKETS_SMTP_HOST', 'smtp.gmail.com');
define('ANTICKETS_SMTP_USER', 'your_email@gmail.com');       // <-- put real Gmail in includes/config.local.php
define('ANTICKETS_SMTP_PASS', 'your_16_char_app_password');  // <-- put real App Password in includes/config.local.php
define('ANTICKETS_SMTP_PORT', 587);
define('ANTICKETS_SMTP_SECURE', 'tls');                      // tls for 587, ssl for 465
define('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER);
define('ANTICKETS_FROM_NAME', 'ANTICKETS');
