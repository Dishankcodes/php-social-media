<?php
/**
 * SocialFlow configuration TEMPLATE.
 *
 * Copy this file to `config.php` (same folder) and fill in real values.
 * `config.php` is git-ignored and blocked from web access by .htaccess.
 *
 * InfinityFree: Control Panel -> MySQL Databases shows host / user / db name.
 *   DB_HOST is something like "sql123.infinityfree.com" (NOT localhost).
 *   DB_NAME / DB_USER look like "if0_12345678_socialflow" / "if0_12345678".
 */

// 'production' hides PHP errors from visitors (they go to the error log instead).
define('APP_ENV', 'production');            // 'development' or 'production'

// Public URL of the folder containing these PHP files, NO trailing slash.
// e.g. 'https://yoursite.infinityfreeapp.com' or 'http://localhost/php-social-media-main/htdocs'
define('BASE_URL', 'https://yoursite.infinityfreeapp.com');

// --- Database ---
define('DB_HOST', 'sqlXXX.infinityfree.com');
define('DB_USER', 'if0_XXXXXXXX');
define('DB_PASS', 'your-db-password');
define('DB_NAME', 'if0_XXXXXXXX_socialflow');

// --- SMTP (Gmail: create an App Password at https://myaccount.google.com/apppasswords) ---
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', '');                    // your-address@gmail.com
define('SMTP_PASS', '');                    // 16-char app password
define('SMTP_FROM', '');                    // usually same as SMTP_USER
define('SMTP_FROM_NAME', 'SocialFlow');

// --- Google OAuth (optional; leave blank to hide/disable Google login) ---
// Authorized redirect URI in Google Cloud Console must be exactly BASE_URL . '/auth/google-callback.php'
define('GOOGLE_CLIENT_ID', '');
define('GOOGLE_CLIENT_SECRET', '');

// --- Uploads ---
define('UPLOAD_MAX_BYTES', 5 * 1024 * 1024); // 5 MB (InfinityFree allows ~10 MB)

// --- Public site identity (shown on the home page, footer, privacy & terms pages) ---
// Real owner info makes the site look trustworthy (and helps with Google Safe Browsing reviews).
define('SITE_NAME', 'SocialFlow');
define('SITE_OWNER', 'Dishank');                                   // your name as you want it shown
define('SITE_OWNER_URL', 'https://github.com/Dishankcodes');       // your GitHub / portfolio
define('SITE_REPO_URL', 'https://github.com/Dishankcodes/php-social-media');
define('CONTACT_EMAIL', '');                                        // optional public contact email
