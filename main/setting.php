<?php
require_once __DIR__ . '/app.php';

$user_id = require_login();
csrf_protect_post();

// ===================== ALLOWED VALUES =====================
const SETTING_PRIVACY   = ['public', 'private'];
const SETTING_SHARE     = ['facebook', 'whatsapp', 'twitter', 'linkedin'];
const SETTING_LANGUAGE  = ['en', 'es', 'hn'];
const SETTING_HOURS     = [1, 2, 4, 6, 8, 12];
const SETTING_COUNTRY   = ['+91', '+1', '+44', '+971', '+61', '+81', '+49', '+33'];
const EMAIL_OTP_TTL     = 900;   // 15 minutes
const EMAIL_OTP_TRIES   = 5;

// ===================== FETCH USER INFO (by id) =====================
$user = db_one(
    "SELECT id, first_name, last_name, email, status, password, phone, login_type FROM users WHERE id = ? LIMIT 1",
    [$user_id]
);
if (!$user) {
    logout_all();
    redirect('login.php');
}

$suspended    = ($user['status'] === 'suspended');
$is_google    = (($user['login_type'] ?? '') === 'google');
$has_password = ($user['password'] ?? '') !== '';

/** Check the user's current password (also upgrades legacy plaintext rows to a hash). */
function settings_check_password(array $user, string $plain): bool
{
    if ($plain === '') return false;
    return verify_password_and_upgrade($plain, $user['password'] ?? '', 'users', (int)$user['id']);
}

/** Does a table exist in the current database? (used for cleanup of optional tables) */
function settings_table_exists(string $table): bool
{
    static $cache = [];
    if (!array_key_exists($table, $cache)) {
        $cache[$table] = (bool)db_one(
            "SELECT 1 AS x FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1",
            [$table]
        );
    }
    return $cache[$table];
}

function settings_done(string $type, string $msg): void
{
    flash($type === 'success' ? 'settings_success' : 'settings_error', $msg);
    redirect('setting.php');
}

// ===================== FETCH / CREATE SETTINGS =====================
$settings = db_one("SELECT * FROM settings WHERE user_id = ? LIMIT 1", [$user_id]);
if (!$settings) {
    db_query(
        "INSERT INTO settings (user_id, notifications_enabled, privacy_mode, share_platform, language, auto_logout_timer)
         VALUES (?, 1, 'public', 'facebook', 'en', 8)",
        [$user_id]
    );
    $settings = db_one("SELECT * FROM settings WHERE user_id = ? LIMIT 1", [$user_id]) ?? [];
}

// Normalise legacy / unexpected values so the form always pre-selects something valid.
$legacyLang = ['english' => 'en', 'spanish' => 'es', 'hindi' => 'hn'];
$cur_lang = strtolower((string)($settings['language'] ?? 'en'));
$cur_lang = $legacyLang[$cur_lang] ?? $cur_lang;
if (!in_array($cur_lang, SETTING_LANGUAGE, true)) $cur_lang = 'en';

$cur_privacy = in_array($settings['privacy_mode'] ?? '', SETTING_PRIVACY, true) ? $settings['privacy_mode'] : 'public';
$cur_share   = in_array($settings['share_platform'] ?? '', SETTING_SHARE, true) ? $settings['share_platform'] : 'facebook';
$cur_notify  = !empty($settings['notifications_enabled']);

$auto_logout_hours   = (int)($settings['auto_logout_timer'] ?? 8);
$auto_logout_enabled = $auto_logout_hours > 0;
if (!in_array($auto_logout_hours, SETTING_HOURS, true)) {
    $auto_logout_hours = 8; // value shown in the select when disabled / unexpected
}

// ===================== POST HANDLERS (Post/Redirect/Get) =====================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    if ($suspended) {
        settings_done('error', 'Your account is suspended. You cannot change settings.');
    }

    // ---------- CHANGE PASSWORD ----------
    if (isset($_POST['update_password'])) {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_new_password'] ?? '');

        if (!rate_limit('settings_password', 5, 900)) {
            settings_done('error', 'Too many attempts. Please try again in 15 minutes.');
        }
        if ($has_password && !settings_check_password($user, $current)) {
            settings_done('error', 'Your current password is incorrect.');
        }
        if ($new !== $confirm) {
            settings_done('error', 'The new passwords do not match.');
        }
        if ($err = password_policy_error($new)) {
            settings_done('error', $err);
        }

        db_query("UPDATE users SET password = ? WHERE id = ?", [hash_password($new), $user_id]);
        session_regenerate_id(true);
        password_session_sync('users', $user_id); // keeps this session; all other sessions are logged out
        settings_done('success', 'Password updated successfully!');
    }

    // ---------- SAVE SETTINGS ----------
    if (isset($_POST['save_settings'])) {
        $notifications = isset($_POST['notifications']) ? 1 : 0;
        $privacy  = (string)($_POST['privacy_mode'] ?? '');
        $share    = (string)($_POST['share_platform'] ?? '');
        $language = (string)($_POST['language'] ?? '');
        $hours    = post_int('auto_logout_timer', 8);
        $enabled  = isset($_POST['auto_logout_enabled']);

        if (!in_array($privacy, SETTING_PRIVACY, true)
            || !in_array($share, SETTING_SHARE, true)
            || !in_array($language, SETTING_LANGUAGE, true)
            || ($enabled && !in_array($hours, SETTING_HOURS, true))) {
            settings_done('error', 'Invalid settings value.');
        }
        $timer = $enabled ? $hours : 0;

        db_query(
            "UPDATE settings
                SET notifications_enabled = ?, privacy_mode = ?, share_platform = ?, language = ?,
                    auto_logout_timer = ?, updated_at = NOW()
              WHERE user_id = ?",
            [$notifications, $privacy, $share, $language, $timer, $user_id]
        );
        settings_done('success', 'Settings saved successfully!');
    }

    // ---------- DELETE ACCOUNT ----------
    if (isset($_POST['delete_account'])) {
        if ($has_password) {
            if (!rate_limit('settings_delete', 5, 900)) {
                settings_done('error', 'Too many attempts. Please try again in 15 minutes.');
            }
            if (!settings_check_password($user, (string)($_POST['delete_password'] ?? ''))) {
                settings_done('error', 'Incorrect password. Your account was not deleted.');
            }
        } elseif (trim((string)($_POST['delete_confirm'] ?? '')) !== 'DELETE') {
            settings_done('error', 'Type DELETE to confirm account deletion.');
        }

        // Collect files to remove after the DB transaction succeeds.
        $files = [];
        $pic = db_one("SELECT profile_pic FROM user_profiles WHERE user_id = ?", [$user_id]);
        if ($pic && $pic['profile_pic']) $files[] = $pic['profile_pic'];
        if (settings_table_exists('posts')) {
            // SELECT * so this works whether or not the newer media_path column exists.
            foreach (db_all("SELECT * FROM posts WHERE user_id = ?", [$user_id]) as $p) {
                $pos = strpos((string)($p['content'] ?? ''), '||MEDIA||');
                if ($pos !== false) $files[] = trim(substr((string)$p['content'], $pos + 9));
                if (!empty($p['media_path'])) $files[] = (string)$p['media_path'];
            }
        }

        $hasPosts = settings_table_exists('posts');
        $ownPosts = "SELECT id FROM (SELECT id FROM posts WHERE user_id = ?) own_posts";
        $steps = [
            ['post_likes',    "DELETE FROM post_likes WHERE user_id = ?" . ($hasPosts ? " OR post_id IN ($ownPosts)" : ''), $hasPosts ? 2 : 1],
            ['post_comments', "DELETE FROM post_comments WHERE user_id = ?" . ($hasPosts ? " OR post_id IN ($ownPosts)" : ''), $hasPosts ? 2 : 1],
            ['notifications', "DELETE FROM notifications WHERE receiver_id = ? OR sender_id = ?", 2],
            ['posts',         "DELETE FROM posts WHERE user_id = ?", 1],
            ['followers',     "DELETE FROM followers WHERE follower_id = ? OR following_id = ?", 2],
            ['messages',      "DELETE FROM messages WHERE sender_id = ? OR receiver_id = ?", 2],
            ['user_profiles', "DELETE FROM user_profiles WHERE user_id = ?", 1],
            ['settings',      "DELETE FROM settings WHERE user_id = ?", 1],
            ['password_resets', "DELETE FROM password_resets WHERE user_id = ?", 1],
            // Keep the review text for admins but unlink it from the person (FK also sets user_id NULL).
            ['feedback',      "UPDATE feedback SET user_id = NULL, email = '' WHERE user_id = ?", 1],
            ['users',         "DELETE FROM users WHERE id = ?", 1],
        ];

        $conn->begin_transaction();
        try {
            foreach ($steps as [$table, $sql, $n]) {
                if ($table !== 'users' && !settings_table_exists($table)) continue;
                db_query($sql, array_fill(0, $n, $user_id));
            }
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[SocialFlow] account delete failed for user ' . $user_id . ': ' . $ex->getMessage());
            settings_done('error', 'Could not delete your account right now. Please try again later.');
        }

        foreach ($files as $f) {
            delete_upload($f);
        }

        logout_all();
        session_start();
        $_SESSION['success'] = 'Your account has been deleted.';
        redirect('login.php');
    }

    // ---------- CHANGE PHONE NUMBER ----------
    if (isset($_POST['update_phone'])) {
        $country_code = (string)($_POST['country_code'] ?? '');
        $new_phone    = preg_replace('/\s+/', '', (string)($_POST['new_phone'] ?? ''));

        if (!in_array($country_code, SETTING_COUNTRY, true)) {
            settings_done('error', 'Please choose a valid country code.');
        }
        if (!preg_match('/^[0-9]{7,15}$/', $new_phone)) {
            settings_done('error', 'Invalid phone number format (7-15 digits).');
        }
        if ($has_password) {
            if (!rate_limit('settings_phone', 5, 900)) {
                settings_done('error', 'Too many attempts. Please try again in 15 minutes.');
            }
            if (!settings_check_password($user, (string)($_POST['confirm_password'] ?? ''))) {
                settings_done('error', 'Incorrect password. Please try again.');
            }
        }

        $full_phone = $country_code . $new_phone;
        if (db_one("SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1", [$full_phone, $user_id])) {
            settings_done('error', 'This phone number cannot be used. Please try another one.');
        }

        db_query("UPDATE users SET phone = ? WHERE id = ? LIMIT 1", [$full_phone, $user_id]);
        settings_done('success', 'Phone number updated successfully!');
    }

    // ---------- CHANGE EMAIL, STEP 1: send verification code ----------
    if (isset($_POST['update_email'])) {
        if ($is_google) {
            settings_done('error', 'This email is connected with your Google account and cannot be changed.');
        }

        $new_email = mb_strtolower(post_str('new_email', 190));
        if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            settings_done('error', 'Invalid email format.');
        }
        if ($new_email === mb_strtolower((string)$user['email'])) {
            settings_done('error', 'That is already your email address.');
        }
        if (!rate_limit('settings_email_send', 3, 900)) {
            settings_done('error', 'Too many requests. Please try again in 15 minutes.');
        }
        if (!settings_check_password($user, (string)($_POST['confirm_password_email'] ?? ''))) {
            settings_done('error', 'Incorrect password. Please try again.');
        }

        require_once __DIR__ . '/mail_helper.php';
        if (!mail_configured()) {
            settings_done('error', 'Email changes are unavailable right now because email sending is not configured.');
        }

        $otp   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $taken = (bool)db_one("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1", [$new_email, $user_id]);

        // Same response whether or not the address is already registered (no account enumeration).
        if (!$taken) {
            $body = '<p>Hi ' . e($user['first_name']) . ',</p>'
                  . '<p>Use this code to confirm your new SocialFlow email address:</p>'
                  . '<h2 style="text-align:center;letter-spacing:4px;">' . e($otp) . '</h2>'
                  . '<p>The code is valid for 15 minutes. If you did not request this, you can ignore this email.</p>';
            if (!send_mail($new_email, 'Confirm your new SocialFlow email', $body)) {
                settings_done('error', 'We could not send the verification email. Please try again later.');
            }
        }

        $_SESSION['email_change'] = [
            'email'    => $new_email,
            'hash'     => $taken ? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT) : password_hash($otp, PASSWORD_DEFAULT),
            'expires'  => time() + EMAIL_OTP_TTL,
            'attempts' => 0,
        ];
        settings_done('success', 'We sent a 6-digit code to ' . $new_email . '. Enter it below to confirm the change.');
    }

    // ---------- CHANGE EMAIL, STEP 2: verify code ----------
    if (isset($_POST['verify_email_otp'])) {
        $pending = $_SESSION['email_change'] ?? null;
        if (!$pending || $pending['expires'] < time()) {
            unset($_SESSION['email_change']);
            settings_done('error', 'The verification code has expired. Please request a new one.');
        }
        if ($pending['attempts'] >= EMAIL_OTP_TRIES) {
            unset($_SESSION['email_change']);
            settings_done('error', 'Too many wrong codes. Please request a new one.');
        }

        $code = preg_replace('/\D/', '', (string)($_POST['otp_code_email'] ?? ''));
        if (strlen($code) !== 6 || !password_verify($code, $pending['hash'])) {
            $_SESSION['email_change']['attempts']++;
            settings_done('error', 'Incorrect code. Please check your email and try again.');
        }

        if (db_one("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1", [$pending['email'], $user_id])) {
            unset($_SESSION['email_change']);
            settings_done('error', 'This email address cannot be used. Please try another one.');
        }

        try {
            db_query("UPDATE users SET email = ? WHERE id = ?", [$pending['email'], $user_id]);
        } catch (mysqli_sql_exception $ex) {
            unset($_SESSION['email_change']);
            if ($ex->getCode() === 1062) {
                settings_done('error', 'This email address cannot be used. Please try another one.');
            }
            throw $ex;
        }

        $old_email = (string)$user['email'];
        unset($_SESSION['email_change']);
        $_SESSION['email'] = $pending['email'];
        session_regenerate_id(true);

        // Let the old address know (best effort).
        require_once __DIR__ . '/mail_helper.php';
        @send_mail(
            $old_email,
            'Your SocialFlow email was changed',
            '<p>The email address on your SocialFlow account was changed to ' . e($pending['email'])
            . '.</p><p>If this was not you, contact support immediately.</p>'
        );

        settings_done('success', 'Email updated successfully!');
    }

    // ---------- CHANGE EMAIL: cancel ----------
    if (isset($_POST['cancel_email_change'])) {
        unset($_SESSION['email_change']);
        redirect('setting.php');
    }

    redirect('setting.php');
}

$pending_email = $_SESSION['email_change'] ?? null;
if ($pending_email && $pending_email['expires'] < time()) {
    unset($_SESSION['email_change']);
    $pending_email = null;
}

$msg_success = flash('settings_success');
$msg_error   = flash('settings_error');

?>


<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>User Settings</title>
  <?= csrf_meta() ?>
  <link rel="stylesheet" href="bootstrap.min.css">
  <link rel="stylesheet" href="bootstrap-icons.css">
  <script src="jquery-3.7.1.min.js"></script>
  <script src="bootstrap.bundle.min.js"></script>
  <?= csrf_script() ?>
  <style>
    .settings-subsection {
      border-top: 1px solid rgba(109, 40, 217, 0.25);
      padding-top: 15px;
      margin: 15px 0;
    }

    @font-face {
      font-family: "bootstrap-icons";
      src: url("./bootstrap-icons.woff2") format("woff2"),
        url("./bootstrap-icons.woff") format("woff");
    }

    h1 {
      color: white;
      text-align: center;
      margin-bottom: 30px;
    }

    h4 {
      color: black;
    }

    .settings-card {
      color: black;
      border-radius: 12px;
      padding: 20px;
      margin-bottom: 20px;
      box-shadow: 0 0 10px rgba(109, 40, 217, 0.5);
    }

    .settings-card h5 {
      color: black;
      margin-bottom: 15px;
    }

    .form-check-input:checked {
      background-color: #6d28d9;
      border-color: #6d28d9;
    }

    .btn-purple {
      background-color: #6d28d9;
      color: white;
    }

    .btn-purple:hover {
      background-color: #5b21b6;
    }

    .btn-danger {
      background-color: #dc2626;
      border: none;
    }

    .btn-danger:hover {
      background-color: #b91c1c;
    }

    body {
      margin: 0;
      font-family: 'Segoe UI', sans-serif;
      background-color: var(--bg-color);
      color: var(--text-color);
      transition: background-color 0.3s, color 0.3s;
    }


    :root {
      --bg-color: #f9fafb;
      --text-color: #111827;
      --sidebar-bg: #fff;
      --sidebar-text: #374151;
      --sidebar-border: #e5e7eb;
      --hover-bg: #f3f4f6;
    }

    /* Dark mode variables */
    body.dark-mode {
      --bg-color: #1f2937;
      --text-color: #f9fafb;
      --sidebar-bg: #111827;
      --sidebar-text: #e5e7eb;
      --sidebar-border: #374151;
      --hover-bg: #374151;
    }

    .wrapper {
      display: flex;
    }

    /* Sidebar */
    .sidebar {
      width: 240px;
      background-color: var(--sidebar-bg);
      border-right: 1px solid var(--sidebar-border);
      height: 100vh;
      position: fixed;
      top: 0;
      left: 0;
      padding-top: 10px;
      transition: all 0.3s ease;
      overflow-y: hidden;
      z-index: 1000;
      color: var(--sidebar-text);
    }

    .sidebar.collapsed {
      width: 70px;
    }

    .sidebar .logo {
      padding: 0 20px;
      margin-bottom: 20px;
      font-size: 20px;
      font-weight: bold;
      color: #6d28d9;
      white-space: nowrap;
      overflow: hidden;
    }

    .sidebar .menu {
      display: flex;
      flex-direction: column;
      height: 100%;
    }

    .sidebar .menu a {
      padding: 12px 20px;
      display: flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
      color: var(--sidebar-text);
      font-weight: 500;
      border-radius: 6px;
      margin: 0;
      transition: background 0.2s, color 0.2s;
      white-space: nowrap;
    }

    .sidebar .menu a.active {
      background-color: #6d28d9;
      color: white;
    }

    .sidebar .menu a:hover {
      background-color: var(--hover-bg);
    }

    .sidebar .menu a.active:hover {
      background-color: #5b21b6;
    }

    .sidebar .menu a.logout {
      color: #dc2626;
    }

    .sidebar .menu a.logout:hover {
      background-color: #fee2e2;
    }

    .sidebar .icon {
      font-size: 18px;
    }

    .sidebar.collapsed .menu a span.text {
      display: none;
    }

    .main {
      flex-grow: 1;
      padding: 20px;
      transition: margin-left 0.3s ease;
      margin-left: 240px;
      width: 100%;
    }

    .sidebar.collapsed+.main {
      margin-left: 70px;
    }

    .topbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 20px;
    }

    .toggle-btn {
      background: none;
      border: none;
      font-size: 20px;
      cursor: pointer;
      color: var(--text-color);
    }

    .dark-mode-btn {
      background: none;
      border: none;
      font-size: 18px;
      cursor: pointer;
      color: var(--text-color);
    }

    body.dark-mode div.settings-card {
      background-color: black;
      color: white;
    }

    body.dark-mode div.settings-card h5 {
      color: white;
    }

    body.dark-mode h1 {
      color: white;
    }

    h1 {
      color: black;
    }
  </style>
</head>

<body>

  <div class="wrapper">
    <aside class="sidebar" id="sidebar">
      <div class="logo">
        <p>SocialFlow</p>
      </div>
      <nav class="menu">
        <a href="logout.php?token=<?= e(csrf_token()) ?>" style="color:red;"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span
            class="text">Logout</span> </a>
        <a href="feed.php"><i class="bi bi-houses" aria-hidden="true"></i><span class="text">Feed</span></a>
        <a href="post.php"><i class="bi bi-plus-circle" aria-hidden="true"></i><span class="text">Posts</span></a>
        <a href="messages.php"><i class="bi bi-chat" aria-hidden="true"></i><span class="text">Messages</span></a>
        <a href="search.php"><i class="bi bi-search" aria-hidden="true"></i><span class="text">Search</span> </a>
        <a href="profile.php"> <i class="bi bi-person-circle" aria-hidden="true"></i><span
            class="text">Profile</span></a>
        <a href="setting.php" class="active"> <i class="bi bi-gear" aria-hidden="true"></i><span
            class="text">Settings</span></a>
        <a href="feedback.php" class="feedback-link"><i class="bi bi-chat-square-text" aria-hidden="true"></i>
          <span class="text">Feedback</span> </a>
      </nav>
    </aside>

    <!-- Main Content -->
    <div class="main" id="main">
      <div class="topbar">
        <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
        <h1>Settings</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>
      <?php if ($msg_success): ?>
        <div class="alert alert-success text-center py-2"><?= e($msg_success) ?></div>
      <?php endif; ?>
      <?php if ($msg_error): ?>
        <div class="alert alert-danger text-center py-2"><?= e($msg_error) ?></div>
      <?php endif; ?>
      <?php if ($suspended): ?>
        <div class="alert alert-warning text-center py-2">Your account is suspended. Settings are read-only.</div>
      <?php endif; ?>

      <div class="settings-card">
        <h5>Profile Info</h5>
        <p><strong>Name:</strong> <?= e(trim($user['first_name'] . ' ' . $user['last_name'])) ?></p>
        <p><strong>Email:</strong> <?= e($user['email']) ?></p>
        <?php if (!empty($user['phone'])): ?>
          <p><strong>Phone:</strong> <?= e($user['phone']) ?></p>
        <?php endif; ?>
      </div>

      <div class="settings-card">
        <h5><?= $has_password ? 'Change Password' : 'Set a Password' ?></h5>
        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <?php if ($has_password): ?>
            <div class="mb-3">
              <label for="current_password" class="form-label">Current Password :</label>
              <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
            </div>
          <?php else: ?>
            <p class="small" style="opacity:0.8;">Your account uses Google sign-in. You can also set a password for email login.</p>
          <?php endif; ?>
          <div class="mb-3">
            <label for="new_password" class="form-label">New Password :</label>
            <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" maxlength="72" required autocomplete="new-password">
            <div class="form-text">At least 8 characters, with letters and numbers.</div>
          </div>
          <div class="mb-3">
            <label for="confirm_new_password" class="form-label">Confirm New Password :</label>
            <input type="password" class="form-control" id="confirm_new_password" name="confirm_new_password" minlength="8" maxlength="72" required autocomplete="new-password">
          </div>
          <button type="submit" name="update_password" class="btn btn-purple" <?= $suspended ? 'disabled' : '' ?>>Update Password</button>
        </form>
      </div>

      <div class="settings-card">
        <h5>Settings</h5>
        <form method="post" id="settingsForm">
          <?= csrf_field() ?>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notifications" name="notifications" <?= $cur_notify ? 'checked' : '' ?>>
            <label class="form-check-label" for="notifications">Enable Notifications</label>
          </div>

          <div class="mb-3">
            <label class="form-label" for="privacy_mode">Privacy Mode:</label>
            <select class="form-select" id="privacy_mode" name="privacy_mode" required>
              <option value="public" <?= $cur_privacy === 'public' ? 'selected' : '' ?>>Public</option>
              <option value="private" <?= $cur_privacy === 'private' ? 'selected' : '' ?>>Private (posts visible only to your followers; hidden from suggestions)</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label" for="share_platform">Share On Platform:</label>
            <select class="form-select" id="share_platform" name="share_platform" required>
              <?php foreach (['facebook' => 'Facebook', 'whatsapp' => 'WhatsApp', 'twitter' => 'Twitter', 'linkedin' => 'LinkedIn'] as $val => $label): ?>
                <option value="<?= e($val) ?>" <?= $cur_share === $val ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label" for="language">Language:</label>
            <select class="form-select" id="language" name="language" required>
              <?php foreach (['en' => 'English', 'es' => 'Spanish (coming soon)', 'hn' => 'Hindi (coming soon)'] as $val => $label): ?>
                <option value="<?= e($val) ?>" <?= $cur_lang === $val ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">The site is currently available in English only. Your choice is saved and will be applied once translations are available.</div>
          </div>

          <div class="settings-subsection">
            <h5>Auto Logout Timer</h5>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="autoLogoutToggle" name="auto_logout_enabled" value="1" <?= $auto_logout_enabled ? 'checked' : '' ?>>
              <label class="form-check-label" for="autoLogoutToggle">Enable Auto Logout</label>
            </div>

            <div id="autoLogoutSettings" style="display: <?= $auto_logout_enabled ? 'block' : 'none' ?>; margin-top: 15px;">
              <label for="logoutHours" style="display:block; margin-bottom:8px;">Select Timeout Duration (Hours):</label>
              <select id="logoutHours" name="auto_logout_timer" class="form-select" style="max-width:200px;">
                <?php foreach (SETTING_HOURS as $hour): ?>
                  <option value="<?= (int)$hour ?>" <?= $hour === $auto_logout_hours ? 'selected' : '' ?>><?= (int)$hour ?> hour<?= $hour > 1 ? 's' : '' ?></option>
                <?php endforeach; ?>
              </select>
              <p id="logoutInfo" style="margin-top:10px; font-size:14px; opacity:0.8;">
                You will be logged out automatically after <span id="hoursText"><?= (int)$auto_logout_hours ?></span>
                hours of inactivity on this page.
              </p>
            </div>
          </div>
          <button type="submit" name="save_settings" class="btn btn-purple" <?= $suspended ? 'disabled' : '' ?>>Save Settings</button>
        </form>
      </div>

      <div class="settings-card">
        <h5><i class="bi bi-music-note-list text-success"></i> &nbsp; Listen Music</h5>
        <iframe style="border-radius:12px" src="https://open.spotify.com/embed/playlist/1Oye8KBUgRPKZGqdqAS3uz"
          width="100%" height="80" frameborder="0" loading="lazy" title="Spotify playlist"
          referrerpolicy="strict-origin-when-cross-origin"
          sandbox="allow-scripts allow-same-origin allow-popups"
          allow="autoplay; clipboard-write; encrypted-media; picture-in-picture">
        </iframe>
      </div>

      <div class="settings-card">
        <h5>Danger Zone</h5>
        <p class="small" style="opacity:0.8;">Deleting your account permanently removes your profile, posts, comments, likes, followers and messages.</p>
        <form method="post"
          onsubmit="return confirm('Are you sure you want to delete your account? This action cannot be undone.');">
          <?= csrf_field() ?>
          <?php if ($has_password): ?>
            <div class="mb-3" style="max-width:320px;">
              <label for="delete_password" class="form-label">Enter your password to confirm</label>
              <input type="password" name="delete_password" id="delete_password" class="form-control" required autocomplete="current-password">
            </div>
          <?php else: ?>
            <div class="mb-3" style="max-width:320px;">
              <label for="delete_confirm" class="form-label">Type DELETE to confirm</label>
              <input type="text" name="delete_confirm" id="delete_confirm" class="form-control" required pattern="DELETE" autocomplete="off">
            </div>
          <?php endif; ?>
          <button type="submit" name="delete_account" class="btn btn-danger" <?= $suspended ? 'disabled' : '' ?>>Delete Account</button>
        </form>
      </div>

      <div class="settings-card">
        <h5>
          <i class="bi bi-telephone"></i> &nbsp; Change Phone Number
        </h5>

        <button type="button" class="btn btn-purple" id="togglePhoneForm">
          Update Phone Number
        </button>

        <form method="post" id="phoneForm" style="display: none; margin-top: 15px;">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label for="country_code" class="form-label">Country Code</label>
            <select name="country_code" id="country_code" class="form-select" style="max-width:120px;">
              <?php
              $flags = ['+91' => '🇮🇳', '+1' => '🇺🇸', '+44' => '🇬🇧', '+971' => '🇦🇪', '+61' => '🇦🇺', '+81' => '🇯🇵', '+49' => '🇩🇪', '+33' => '🇫🇷'];
              foreach (SETTING_COUNTRY as $cc): ?>
                <option value="<?= e($cc) ?>" <?= $cc === '+91' ? 'selected' : '' ?>><?= ($flags[$cc] ?? '') . ' ' . e($cc) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label for="new_phone" class="form-label">New Phone Number</label>
            <input type="text" name="new_phone" id="new_phone" class="form-control" placeholder="Enter new phone number"
              required pattern="[0-9]{7,15}" maxlength="15" inputmode="numeric">
          </div>

          <?php if ($has_password): ?>
            <div class="mb-3">
              <label for="confirm_password" class="form-label">Confirm Password</label>
              <input type="password" name="confirm_password" id="confirm_password" class="form-control"
                placeholder="Enter your current password" required autocomplete="current-password">
            </div>
          <?php endif; ?>

          <button type="submit" name="update_phone" class="btn btn-purple w-100" <?= $suspended ? 'disabled' : '' ?>>Save New Number</button>
        </form>
      </div>

      <div class="settings-card">
        <h5>
          <i class="bi bi-envelope"></i> &nbsp; Change Email
        </h5>

        <?php if ($is_google): ?>
          <p class="small mb-0" style="opacity:0.8;">This email is connected with your Google account and cannot be changed.</p>
        <?php elseif ($pending_email): ?>
          <p>Enter the 6-digit code we sent to <strong><?= e($pending_email['email']) ?></strong>.</p>
          <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3" id="otpSectionEmail">
              <label for="otp_code_email" class="form-label">Verification code</label>
              <input type="text" name="otp_code_email" id="otp_code_email" class="form-control" placeholder="Enter 6-digit code"
                required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code" style="max-width:200px;">
            </div>
            <button type="submit" name="verify_email_otp" class="btn btn-purple">Confirm New Email</button>
            <button type="submit" name="cancel_email_change" class="btn btn-outline-secondary" formnovalidate>Cancel</button>
          </form>
        <?php else: ?>
          <button type="button" class="btn btn-purple btn-sm" id="toggleEmailForm">
            Update Email
          </button>

          <form method="post" id="emailForm" style="display: none; margin-top: 15px;">
            <?= csrf_field() ?>
            <div class="mb-3">
              <label for="new_email" class="form-label">New Email</label>
              <input type="email" name="new_email" id="new_email" class="form-control"
                placeholder="Enter new email address" required maxlength="190">
            </div>

            <div class="mb-3">
              <label for="confirm_password_email" class="form-label">Confirm Password</label>
              <input type="password" name="confirm_password_email" id="confirm_password_email" class="form-control"
                placeholder="Enter your current password" required autocomplete="current-password">
            </div>

            <p class="small" style="opacity:0.8;">We'll email a verification code to the new address.</p>
            <button type="submit" name="update_email" class="btn btn-purple w-100" <?= $suspended ? 'disabled' : '' ?>>Send Verification Code</button>
          </form>
        <?php endif; ?>
      </div>

      <script>
        function toggleSidebar() {
          const sidebar = document.getElementById('sidebar');
          const main = document.getElementById('main');
          sidebar.classList.toggle('collapsed');
          main.classList.toggle('collapsed');
        }

        // Dark Mode Toggle
        function toggleDarkMode() {
          document.body.classList.toggle('dark-mode');
          try {
            localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
          } catch (e) {}
        }

        window.onload = function () {
          try {
            if (localStorage.getItem('theme') === 'dark') {
              document.body.classList.add('dark-mode');
            }
          } catch (e) {}
        };

        // Auto Logout: the saved server value is the source of truth.
        const LOGOUT_URL = <?= js('logout.php?token=' . csrf_token()) ?>;
        const savedAutoLogoutHours = <?= js($auto_logout_enabled ? $auto_logout_hours : 0) ?>;
        const autoToggle = document.getElementById('autoLogoutToggle');
        const autoSettingsBox = document.getElementById('autoLogoutSettings');
        const hourSelect = document.getElementById('logoutHours');
        const hoursText = document.getElementById('hoursText');
        let logoutTimer = null;
        let lastActivity = Date.now();

        autoToggle.addEventListener('change', function () {
          autoSettingsBox.style.display = this.checked ? 'block' : 'none';
        });

        hourSelect.addEventListener('change', () => {
          hoursText.textContent = hourSelect.value;
        });

        ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(evt =>
          document.addEventListener(evt, () => { lastActivity = Date.now(); }, { passive: true })
        );

        function startLogoutTimer(hours) {
          const ms = hours * 60 * 60 * 1000;
          clearInterval(logoutTimer);
          logoutTimer = setInterval(() => {
            if (Date.now() - lastActivity > ms) {
              clearInterval(logoutTimer);
              alert('Session expired! Auto logging out.');
              window.location.href = LOGOUT_URL;
            }
          }, 60000);
        }

        if (savedAutoLogoutHours > 0) {
          startLogoutTimer(savedAutoLogoutHours);
        }
      </script>
      <script>
        // Toggle change phone number form visibility
        const toggleBtn = document.getElementById('togglePhoneForm');
        const phoneForm = document.getElementById('phoneForm');

        toggleBtn.addEventListener('click', () => {
          if (phoneForm.style.display === "none") {
            phoneForm.style.display = "block";
            toggleBtn.textContent = "Cancel";
          } else {
            phoneForm.style.display = "none";
            toggleBtn.textContent = "Update Phone Number";
          }
        });

        // Toggle Email Update Form
        const toggleEmailBtn = document.getElementById('toggleEmailForm');
        const emailForm = document.getElementById('emailForm');

        if (toggleEmailBtn && emailForm) {
          toggleEmailBtn.addEventListener('click', () => {
            if (emailForm.style.display === "none") {
              emailForm.style.display = "block";
              toggleEmailBtn.textContent = "Cancel";
            } else {
              emailForm.style.display = "none";
              toggleEmailBtn.textContent = "Update Email";
            }
          });
        }
      </script>
    </div>
  </div>

</body>

</html>