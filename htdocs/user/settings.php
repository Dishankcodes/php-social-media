<?php
/**
 * user/settings.php — account settings, one page with sections:
 * profile, account (email, phone), password, privacy, notifications, session, appearance, danger zone.
 * Every form posts back here (Post/Redirect/Get). Results: success as a toast, errors inline in their section.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';

$user_id = require_login();
csrf_protect_post();

// ===================== ALLOWED VALUES =====================
const SETTING_PRIVACY   = ['public', 'private'];
const SETTING_SHARE     = ['facebook', 'whatsapp', 'twitter', 'linkedin'];
const SETTING_LANGUAGE  = ['en'];   // English only for now; no other translations exist yet.
const SETTING_HOURS     = [1, 2, 4, 6, 8, 12];
const SETTING_COUNTRY   = ['+91', '+1', '+44', '+971', '+61', '+81', '+49', '+33'];
const SETTING_COUNTRY_NAMES = ['+91' => 'India', '+1' => 'United States and Canada', '+44' => 'United Kingdom', '+971' => 'United Arab Emirates', '+61' => 'Australia', '+81' => 'Japan', '+49' => 'Germany', '+33' => 'France'];
const SETTING_SECTIONS  = ['profile', 'account', 'password', 'privacy', 'notifications', 'session', 'appearance', 'danger'];
const EMAIL_OTP_TTL     = 900;   // 15 minutes
const EMAIL_OTP_TRIES   = 5;

// ===================== FETCH USER INFO (by id) =====================
$user = db_one(
    "SELECT id, first_name, last_name, email, status, password, phone, login_type FROM users WHERE id = ? LIMIT 1",
    [$user_id]
);
if (!$user) {
    logout_all();
    redirect(route('login'));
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

/** Finish a POST: success becomes a toast, an error is shown inside $section. Then back to that section. */
function settings_done(string $type, string $msg, string $section = ''): void
{
    $section = in_array($section, SETTING_SECTIONS, true) ? $section : '';
    if ($type === 'success') {
        flash('success', $msg);
    } else {
        $_SESSION['settings_err'] = ['section' => $section, 'msg' => $msg];
    }
    redirect(route('settings') . ($section !== '' ? '#' . $section : ''));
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

$cur_privacy = in_array($settings['privacy_mode'] ?? '', SETTING_PRIVACY, true) ? $settings['privacy_mode'] : 'public';
$cur_share   = in_array($settings['share_platform'] ?? '', SETTING_SHARE, true) ? $settings['share_platform'] : 'facebook';
$cur_notify  = !empty($settings['notifications_enabled']);

$stored_timer        = (int)($settings['auto_logout_timer'] ?? 8);
$auto_logout_hours   = $stored_timer;
$auto_logout_enabled = $auto_logout_hours > 0;
if (!in_array($auto_logout_hours, SETTING_HOURS, true)) {
    $auto_logout_hours = 8; // value shown in the select when disabled / unexpected
}

// ===================== POST HANDLERS (Post/Redirect/Get) =====================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    if ($suspended) {
        settings_done('error', 'Your account is suspended, so settings are read-only. Contact the site team if you think this is a mistake.');
    }

    // ---------- CHANGE PASSWORD ----------
    if (isset($_POST['update_password'])) {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_new_password'] ?? '');

        if (!rate_limit('settings_password', 5, 900)) {
            settings_done('error', 'Too many password attempts. Wait 15 minutes, then try again.', 'password');
        }
        if ($has_password && !settings_check_password($user, $current)) {
            settings_done('error', 'The current password is wrong. Type it again, or log out and use "Forgot password" to reset it.', 'password');
        }
        if ($new !== $confirm) {
            settings_done('error', 'The two new passwords are different. Type the same password in both fields.', 'password');
        }
        if ($err = password_policy_error($new)) {
            settings_done('error', $err, 'password');
        }

        db_query("UPDATE users SET password = ? WHERE id = ?", [hash_password($new), $user_id]);
        session_regenerate_id(true);
        password_session_sync('users', $user_id); // keeps this session; all other sessions are logged out
        settings_done('success', $has_password ? 'Password changed' : 'Password set', 'password');
    }

    // ---------- SAVE SETTINGS (one section at a time; other columns keep their current values) ----------
    if (isset($_POST['save_settings'])) {
        $section = (string)($_POST['section'] ?? '');
        if (!in_array($section, ['privacy', 'notifications', 'session'], true)) {
            settings_done('error', 'That settings form is out of date. Reload the page, then save again.');
        }

        $notifications = $section === 'notifications' ? (isset($_POST['notifications']) ? 1 : 0) : ($cur_notify ? 1 : 0);
        $privacy  = $section === 'privacy' ? (string)($_POST['privacy_mode'] ?? '') : $cur_privacy;
        $share    = (string)($_POST['share_platform'] ?? $cur_share);
        $language = (string)($_POST['language'] ?? 'en');
        if ($section === 'session') {
            $hours   = post_int('auto_logout_timer', 8);
            $enabled = isset($_POST['auto_logout_enabled']);
        } else {
            $hours   = $stored_timer;
            $enabled = $stored_timer > 0;
        }

        if (!in_array($privacy, SETTING_PRIVACY, true)
            || !in_array($share, SETTING_SHARE, true)
            || !in_array($language, SETTING_LANGUAGE, true)
            || ($enabled && !in_array($hours, SETTING_HOURS, true))) {
            settings_done('error', 'One of the values is not allowed. Choose an option from the list, then save again.', $section);
        }
        $timer = $enabled ? $hours : 0;

        db_query(
            "UPDATE settings
                SET notifications_enabled = ?, privacy_mode = ?, share_platform = ?, language = ?,
                    auto_logout_timer = ?, updated_at = NOW()
              WHERE user_id = ?",
            [$notifications, $privacy, $share, $language, $timer, $user_id]
        );
        $saved = ['privacy' => 'Privacy setting saved', 'notifications' => 'Notification setting saved', 'session' => 'Auto-logout setting saved'];
        settings_done('success', $saved[$section], $section);
    }

    // ---------- DELETE ACCOUNT ----------
    if (isset($_POST['delete_account'])) {
        if ($has_password) {
            if (!rate_limit('settings_delete', 5, 900)) {
                settings_done('error', 'Too many attempts. Wait 15 minutes, then try again.', 'danger');
            }
            if (!settings_check_password($user, (string)($_POST['delete_password'] ?? ''))) {
                settings_done('error', 'The password is wrong, so your account was not deleted. Type your current password, then try again.', 'danger');
            }
        } elseif (trim((string)($_POST['delete_confirm'] ?? '')) !== 'DELETE') {
            settings_done('error', 'Your account was not deleted. Type DELETE in capital letters to confirm.', 'danger');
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
            settings_done('error', 'The server could not delete your account, and nothing was removed. Try again in a few minutes.', 'danger');
        }

        foreach ($files as $f) {
            delete_upload($f);
        }

        logout_all();
        session_id(session_create_id()); // never reuse the old id
        session_start();
        $_SESSION['success'] = 'Account deleted';
        redirect(route('login'));
    }

    // ---------- CHANGE PHONE NUMBER ----------
    if (isset($_POST['update_phone'])) {
        $country_code = (string)($_POST['country_code'] ?? '');
        $new_phone    = preg_replace('/\s+/', '', (string)($_POST['new_phone'] ?? ''));

        if (!in_array($country_code, SETTING_COUNTRY, true)) {
            settings_done('error', 'That country code is not on the list. Choose one from the list.', 'account');
        }
        if (!preg_match('/^[0-9]{7,15}$/', $new_phone)) {
            settings_done('error', 'The phone number must be 7 to 15 digits, without spaces or symbols.', 'account');
        }
        if ($has_password) {
            if (!rate_limit('settings_phone', 5, 900)) {
                settings_done('error', 'Too many attempts. Wait 15 minutes, then try again.', 'account');
            }
            if (!settings_check_password($user, (string)($_POST['confirm_password'] ?? ''))) {
                settings_done('error', 'The password is wrong. Type your current password, then save again.', 'account');
            }
        }

        $full_phone = $country_code . $new_phone;
        if (db_one("SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1", [$full_phone, $user_id])) {
            settings_done('error', 'This phone number cannot be used. Enter a different number.', 'account');
        }

        db_query("UPDATE users SET phone = ? WHERE id = ? LIMIT 1", [$full_phone, $user_id]);
        settings_done('success', 'Phone number saved', 'account');
    }

    // ---------- CHANGE EMAIL, STEP 1: send verification code ----------
    if (isset($_POST['update_email'])) {
        if ($is_google) {
            settings_done('error', 'This email is connected to your Google account, so it cannot be changed here.', 'account');
        }

        $new_email = mb_strtolower(post_str('new_email', 190));
        if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            settings_done('error', 'That is not a valid email address. Check it, for example name@example.com.', 'account');
        }
        if ($new_email === mb_strtolower((string)$user['email'])) {
            settings_done('error', 'That is already your email address. Enter a different one.', 'account');
        }
        if (!rate_limit('settings_email_send', 3, 900)) {
            settings_done('error', 'Too many code requests. Wait 15 minutes, then try again.', 'account');
        }
        if (!settings_check_password($user, (string)($_POST['confirm_password_email'] ?? ''))) {
            settings_done('error', 'The password is wrong. Type your current password, then send the code again.', 'account');
        }

        require_once dirname(__DIR__) . '/includes/mail_helper.php';
        if (!mail_configured()) {
            settings_done('error', 'Email changes are unavailable because this site cannot send email yet. Ask the site team to set up email sending.', 'account');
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
                settings_done('error', 'The verification email could not be sent. Check the address, then try again in a few minutes.', 'account');
            }
        }

        $_SESSION['email_change'] = [
            'email'    => $new_email,
            'hash'     => $taken ? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT) : password_hash($otp, PASSWORD_DEFAULT),
            'expires'  => time() + EMAIL_OTP_TTL,
            'attempts' => 0,
        ];
        settings_done('success', 'Code sent to ' . $new_email, 'account');
    }

    // ---------- CHANGE EMAIL, STEP 2: verify code ----------
    if (isset($_POST['verify_email_otp'])) {
        $pending = $_SESSION['email_change'] ?? null;
        if (!$pending || $pending['expires'] < time()) {
            unset($_SESSION['email_change']);
            settings_done('error', 'The verification code has expired. Enter your new email again to get a new code.', 'account');
        }
        if ($pending['attempts'] >= EMAIL_OTP_TRIES) {
            unset($_SESSION['email_change']);
            settings_done('error', 'Too many wrong codes. Enter your new email again to get a new code.', 'account');
        }

        $code = preg_replace('/\D/', '', (string)($_POST['otp_code_email'] ?? ''));
        if (strlen($code) !== 6 || !password_verify($code, $pending['hash'])) {
            $_SESSION['email_change']['attempts']++;
            settings_done('error', 'That code is wrong. Check the latest email we sent and type its 6 digits.', 'account');
        }

        if (db_one("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1", [$pending['email'], $user_id])) {
            unset($_SESSION['email_change']);
            settings_done('error', 'This email address cannot be used. Enter a different one.', 'account');
        }

        try {
            db_query("UPDATE users SET email = ? WHERE id = ?", [$pending['email'], $user_id]);
        } catch (mysqli_sql_exception $ex) {
            unset($_SESSION['email_change']);
            if ($ex->getCode() === 1062) {
                settings_done('error', 'This email address cannot be used. Enter a different one.', 'account');
            }
            throw $ex;
        }

        $old_email = (string)$user['email'];
        unset($_SESSION['email_change']);
        $_SESSION['email'] = $pending['email'];
        session_regenerate_id(true);

        // Let the old address know (best effort).
        require_once dirname(__DIR__) . '/includes/mail_helper.php';
        @send_mail(
            $old_email,
            'Your SocialFlow email was changed',
            '<p>The email address on your SocialFlow account was changed to ' . e($pending['email'])
            . '.</p><p>If this was not you, contact support immediately.</p>'
        );

        settings_done('success', 'Email changed', 'account');
    }

    // ---------- CHANGE EMAIL: cancel ----------
    if (isset($_POST['cancel_email_change'])) {
        unset($_SESSION['email_change']);
        settings_done('success', 'Email change cancelled', 'account');
    }

    redirect(route('settings'));
}

$pending_email = $_SESSION['email_change'] ?? null;
if ($pending_email && $pending_email['expires'] < time()) {
    unset($_SESSION['email_change']);
    $pending_email = null;
}
$sectionErr = $_SESSION['settings_err'] ?? null;
unset($_SESSION['settings_err']);

/** Inline error for a section (set by settings_done after a redirect). */
function settings_error_for(?array $err, string $section): void
{
    if ($err && ($err['section'] ?? '') === $section && ($err['msg'] ?? '') !== '') {
        echo '<div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><div>'
            . e($err['msg']) . '</div></div>';
    }
}
$errIn = fn(string $s) => $sectionErr && ($sectionErr['section'] ?? '') === $s;

$fullName = trim($user['first_name'] . ' ' . $user['last_name']);
$dis = $suspended ? ' disabled' : '';
$navItems = [
    'profile'       => ['Profile', 'bi-person'],
    'account'       => ['Email and phone', 'bi-envelope'],
    'password'      => ['Password', 'bi-key'],
    'privacy'       => ['Privacy', 'bi-shield-lock'],
    'notifications' => ['Notifications', 'bi-bell'],
    'session'       => ['Auto-logout', 'bi-clock'],
    'appearance'    => ['Appearance', 'bi-palette'],
    'danger'        => ['Delete account', 'bi-exclamation-triangle'],
];

app_header('Settings', 'settings', [
    'wide' => true,
    'msg_count_url' => route('messages', ['count' => 1]),
]);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Settings</h1>
        <p>Manage your account, privacy and how <?= e(sf_site_name()) ?> looks on this device.</p>
    </div>
</header>

<?php if ($sectionErr && ($sectionErr['section'] ?? '') === ''): ?>
<div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><div><?= e($sectionErr['msg']) ?></div></div>
<?php endif; ?>
<?php if ($suspended): ?>
<div class="sf-alert sf-alert--info" role="note"><i class="bi bi-info-circle" aria-hidden="true"></i><div><strong>Your account is suspended.</strong>Settings are read-only until the site team lifts the suspension.</div></div>
<?php endif; ?>

<div class="sf-settings">
    <nav class="sf-settings__nav" aria-label="Settings sections">
        <ul>
<?php foreach ($navItems as $id => [$label, $icon]): ?>
            <li><a href="#<?= e($id) ?>"<?= $id === 'danger' ? ' class="is-danger"' : '' ?>><i class="bi <?= e($icon) ?>" aria-hidden="true"></i><?= e($label) ?></a></li>
<?php endforeach; ?>
        </ul>
    </nav>

    <div class="sf-settings__body">

        <section class="sf-panel sf-settings__section" id="profile" aria-labelledby="profile-title">
            <h2 class="sf-panel__title" id="profile-title">Profile</h2>
            <dl class="sf-settings__facts">
                <div><dt>Name</dt><dd><?= e($fullName) ?></dd></div>
                <div><dt>Email</dt><dd class="sf-usertext"><?= e($user['email']) ?></dd></div>
                <div><dt>Phone</dt><dd><?= $user['phone'] ? e($user['phone']) : '<span class="sf-muted">Not added</span>' ?></dd></div>
            </dl>
            <p class="sf-muted sf-small">Your name, bio and photo are edited on your profile page.</p>
            <a class="sf-btn sf-btn--secondary" href="<?= e(route('profile', ['id' => $user_id])) ?>">Edit profile</a>
        </section>

        <section class="sf-panel sf-settings__section" id="account" aria-labelledby="account-title">
            <h2 class="sf-panel__title" id="account-title">Email and phone</h2>
            <?php settings_error_for($sectionErr, 'account'); ?>

            <h3 class="sf-settings__sub">Email</h3>
<?php if (!$is_google): ?>
            <p class="sf-muted sf-small sf-usertext">Current email: <?= e($user['email']) ?>.</p>
<?php endif; ?>
<?php if ($is_google): ?>
            <p class="sf-muted sf-small">Your email, <?= e($user['email']) ?>, is connected to your Google account, so it cannot be changed here.</p>
<?php elseif ($pending_email): ?>
            <form method="post" action="<?= e(route('settings')) ?>" autocomplete="off">
                <?= csrf_field() ?>
                <p class="sf-small">We sent a 6-digit code to <strong class="sf-usertext"><?= e($pending_email['email']) ?></strong>. It is valid for 15 minutes.</p>
                <div class="sf-field sf-settings__short">
                    <label class="sf-label" for="otp_code_email">Verification code</label>
                    <input type="text" class="sf-input" name="otp_code_email" id="otp_code_email" required pattern="[0-9]{6}" maxlength="6"
                           inputmode="numeric" autocomplete="one-time-code"<?= $errIn('account') ? ' aria-invalid="true"' : '' ?>>
                </div>
                <div class="sf-btnrow">
                    <button type="submit" name="verify_email_otp" class="sf-btn sf-btn--primary"<?= $dis ?>>Change email</button>
                    <button type="submit" name="cancel_email_change" class="sf-btn sf-btn--quiet" formnovalidate<?= $dis ?>>Cancel email change</button>
                </div>
            </form>
<?php else: ?>
            <details class="sf-disclose">
                <summary class="sf-btn sf-btn--secondary sf-btn--sm">Change email</summary>
                <form method="post" action="<?= e(route('settings')) ?>" class="sf-disclose__body">
                    <?= csrf_field() ?>
                    <div class="sf-field">
                        <label class="sf-label" for="new_email">New email</label>
                        <input type="email" class="sf-input" name="new_email" id="new_email" required maxlength="190" autocomplete="email">
                        <p class="sf-help">We'll send a code to this address. The change happens once you enter it.</p>
                    </div>
                    <div class="sf-field">
                        <label class="sf-label" for="confirm_password_email">Current password</label>
                        <input type="password" class="sf-input" name="confirm_password_email" id="confirm_password_email" required autocomplete="current-password">
<?php if (!$has_password): ?>
                        <p class="sf-help">Your account has no password yet. Set one in the Password section first.</p>
<?php endif; ?>
                    </div>
                    <button type="submit" name="update_email" class="sf-btn sf-btn--primary"<?= $dis ?>>Send code</button>
                </form>
            </details>
<?php endif; ?>

            <hr class="sf-divider">
            <h3 class="sf-settings__sub">Phone number</h3>
            <p class="sf-muted sf-small"><?= $user['phone'] ? 'Current number: ' . e($user['phone']) . '.' : 'No phone number added yet.' ?></p>
            <details class="sf-disclose">
                <summary class="sf-btn sf-btn--secondary sf-btn--sm"><?= $user['phone'] ? 'Change phone number' : 'Add phone number' ?></summary>
                <form method="post" action="<?= e(route('settings')) ?>" class="sf-disclose__body">
                    <?= csrf_field() ?>
                    <div class="sf-settings__phone">
                        <div class="sf-field">
                            <label class="sf-label" for="country_code">Country code</label>
                            <select class="sf-select" name="country_code" id="country_code">
<?php foreach (SETTING_COUNTRY as $cc): ?>
                                <option value="<?= e($cc) ?>"<?= $cc === '+91' ? ' selected' : '' ?>><?= e($cc . ' ' . (SETTING_COUNTRY_NAMES[$cc] ?? '')) ?></option>
<?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="new_phone">Phone number</label>
                            <input type="text" class="sf-input" name="new_phone" id="new_phone" required pattern="[0-9]{7,15}" maxlength="15"
                                   inputmode="numeric" autocomplete="tel-national" aria-describedby="new_phone_help">
                            <p class="sf-help" id="new_phone_help">7 to 15 digits, no spaces.</p>
                        </div>
                    </div>
<?php if ($has_password): ?>
                    <div class="sf-field">
                        <label class="sf-label" for="confirm_password">Current password</label>
                        <input type="password" class="sf-input" name="confirm_password" id="confirm_password" required autocomplete="current-password">
                    </div>
<?php endif; ?>
                    <button type="submit" name="update_phone" class="sf-btn sf-btn--primary"<?= $dis ?>>Save phone number</button>
                </form>
            </details>
        </section>

        <section class="sf-panel sf-settings__section" id="password" aria-labelledby="password-title">
            <h2 class="sf-panel__title" id="password-title"><?= $has_password ? 'Password' : 'Set a password' ?></h2>
            <?php settings_error_for($sectionErr, 'password'); ?>
<?php if (!$has_password): ?>
            <p class="sf-muted sf-small">You sign in with Google. Set a password to also log in with your email.</p>
<?php else: ?>
            <p class="sf-muted sf-small">Changing your password logs you out everywhere else.</p>
<?php endif; ?>
            <form method="post" action="<?= e(route('settings')) ?>" class="sf-settings__form" autocomplete="off">
                <?= csrf_field() ?>
<?php if ($has_password): ?>
                <div class="sf-field">
                    <label class="sf-label" for="current_password">Current password</label>
                    <input type="password" class="sf-input" id="current_password" name="current_password" required autocomplete="current-password"<?= $errIn('password') ? ' aria-invalid="true"' : '' ?>>
                </div>
<?php endif; ?>
                <div class="sf-field">
                    <label class="sf-label" for="new_password">New password</label>
                    <input type="password" class="sf-input" id="new_password" name="new_password" minlength="8" maxlength="72" required autocomplete="new-password" aria-describedby="new_password_help">
                    <p class="sf-help" id="new_password_help">At least 8 characters, with letters and numbers.</p>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="confirm_new_password">Confirm new password</label>
                    <input type="password" class="sf-input" id="confirm_new_password" name="confirm_new_password" minlength="8" maxlength="72" required autocomplete="new-password">
                </div>
                <button type="submit" name="update_password" class="sf-btn sf-btn--primary"<?= $dis ?>><?= $has_password ? 'Change password' : 'Set password' ?></button>
            </form>
        </section>

        <section class="sf-panel sf-settings__section" id="privacy" aria-labelledby="privacy-title">
            <h2 class="sf-panel__title" id="privacy-title">Privacy</h2>
            <?php settings_error_for($sectionErr, 'privacy'); ?>
            <form method="post" action="<?= e(route('settings')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="privacy">
                <fieldset class="sf-fieldset">
                    <legend class="sf-label">Who can see your posts</legend>
                    <label class="sf-check sf-settings__choice">
                        <input type="radio" name="privacy_mode" value="public"<?= $cur_privacy === 'public' ? ' checked' : '' ?>>
                        <span><strong>Public</strong><span class="sf-help">Anyone signed in can see your posts, and you can appear in suggestions.</span></span>
                    </label>
                    <label class="sf-check sf-settings__choice">
                        <input type="radio" name="privacy_mode" value="private"<?= $cur_privacy === 'private' ? ' checked' : '' ?>>
                        <span><strong>Private</strong><span class="sf-help">Only your followers see your posts, and you are left out of suggestions.</span></span>
                    </label>
                </fieldset>
                <button type="submit" name="save_settings" class="sf-btn sf-btn--primary"<?= $dis ?>>Save privacy setting</button>
            </form>
        </section>

        <section class="sf-panel sf-settings__section" id="notifications" aria-labelledby="notifications-title">
            <h2 class="sf-panel__title" id="notifications-title">Notifications</h2>
            <?php settings_error_for($sectionErr, 'notifications'); ?>
            <form method="post" action="<?= e(route('settings')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="notifications">
                <label class="sf-switch">
                    <input type="checkbox" role="switch" id="notifications_toggle" name="notifications"<?= $cur_notify ? ' checked' : '' ?>>
                    <span>Notify me about likes, comments, follows and messages</span>
                </label>
                <p class="sf-help">When this is off, nothing new is added to your notifications. Messages still arrive in Messages.</p>
                <button type="submit" name="save_settings" class="sf-btn sf-btn--primary"<?= $dis ?>>Save notification setting</button>
            </form>
        </section>

        <section class="sf-panel sf-settings__section" id="session" aria-labelledby="session-title">
            <h2 class="sf-panel__title" id="session-title">Auto-logout</h2>
            <?php settings_error_for($sectionErr, 'session'); ?>
            <form method="post" action="<?= e(route('settings')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="session">
                <label class="sf-switch">
                    <input type="checkbox" role="switch" id="autoLogoutToggle" name="auto_logout_enabled" value="1"<?= $auto_logout_enabled ? ' checked' : '' ?> aria-controls="autoLogoutSettings">
                    <span>Log me out after a period of inactivity</span>
                </label>
                <div class="sf-field sf-settings__short" id="autoLogoutSettings"<?= $auto_logout_enabled ? '' : ' hidden' ?>>
                    <label class="sf-label" for="logoutHours">Log out after</label>
                    <select class="sf-select" id="logoutHours" name="auto_logout_timer" aria-describedby="logoutInfo">
<?php foreach (SETTING_HOURS as $hour): ?>
                        <option value="<?= (int)$hour ?>"<?= $hour === $auto_logout_hours ? ' selected' : '' ?>><?= (int)$hour ?> hour<?= $hour > 1 ? 's' : '' ?> of inactivity</option>
<?php endforeach; ?>
                    </select>
                    <p class="sf-help" id="logoutInfo">Applies to every device where you're logged in.</p>
                </div>
                <button type="submit" name="save_settings" class="sf-btn sf-btn--primary"<?= $dis ?>>Save auto-logout setting</button>
            </form>
        </section>

        <section class="sf-panel sf-settings__section" id="appearance" aria-labelledby="appearance-title">
            <h2 class="sf-panel__title" id="appearance-title">Appearance</h2>
            <div class="sf-field sf-settings__short">
                <label class="sf-label" for="themeSelect">Theme</label>
                <select class="sf-select" id="themeSelect" aria-describedby="themeHelp">
                    <option value="light">Light</option>
                    <option value="dark">Dark</option>
                </select>
                <p class="sf-help" id="themeHelp">Changes right away and is remembered on this device.</p>
            </div>
            <h3 class="sf-settings__sub">Language</h3>
            <p class="sf-muted sf-small"><?= e(sf_site_name()) ?> is available in English. Other languages are not available yet.</p>
        </section>

        <section class="sf-panel sf-settings__section sf-settings__danger" id="danger" aria-labelledby="danger-title">
            <h2 class="sf-panel__title" id="danger-title">Delete account</h2>
            <?php settings_error_for($sectionErr, 'danger'); ?>
            <p class="sf-small">This permanently removes your profile, posts, comments, likes, followers and messages. It cannot be undone.</p>
            <form method="post" action="<?= e(route('settings')) ?>" class="sf-settings__form"
                  data-sf-confirm="Delete your account permanently? Your posts, messages and followers will be removed and cannot be restored."
                  data-sf-confirm-label="Delete account">
                <?= csrf_field() ?>
<?php if ($has_password): ?>
                <div class="sf-field">
                    <label class="sf-label" for="delete_password">Type your password to confirm</label>
                    <input type="password" class="sf-input" name="delete_password" id="delete_password" required autocomplete="current-password"<?= $errIn('danger') ? ' aria-invalid="true"' : '' ?>>
                </div>
<?php else: ?>
                <div class="sf-field">
                    <label class="sf-label" for="delete_confirm">Type DELETE to confirm</label>
                    <input type="text" class="sf-input" name="delete_confirm" id="delete_confirm" required pattern="DELETE" autocomplete="off" autocapitalize="characters" spellcheck="false"<?= $errIn('danger') ? ' aria-invalid="true"' : '' ?>>
                </div>
<?php endif; ?>
                <button type="submit" name="delete_account" class="sf-btn sf-btn--danger"<?= $dis ?>>Delete account</button>
            </form>
        </section>
    </div>
</div>

<script>
(function () {
    'use strict';
    // Auto-logout switch shows the duration picker.
    var autoToggle = document.getElementById('autoLogoutToggle');
    var autoBox = document.getElementById('autoLogoutSettings');
    if (autoToggle && autoBox) {
        autoToggle.addEventListener('change', function () { autoBox.hidden = !autoToggle.checked; });
    }

    // Theme: same store as the menu toggle (SF.setTheme).
    var theme = document.getElementById('themeSelect');
    if (theme) {
        theme.value = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        theme.addEventListener('change', function () {
            SF.setTheme(theme.value);
            SF.toast(theme.value === 'dark' ? 'Dark theme on' : 'Light theme on');
        });
        document.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-theme-toggle]')) {
                setTimeout(function () { theme.value = document.documentElement.getAttribute('data-theme'); }, 0);
            }
        });
    }

    // Open the section an error belongs to, and highlight the section in view in the sub-nav.
    var hash = location.hash ? location.hash.slice(1) : '';
    var errSection = <?= js($sectionErr['section'] ?? '') ?>;
    if (errSection) {
        var sec = document.getElementById(errSection);
        if (sec) sec.querySelectorAll('details').forEach(function (d) { d.open = true; });
    }
    var links = {};
    document.querySelectorAll('.sf-settings__nav a').forEach(function (a) { links[a.getAttribute('href').slice(1)] = a; });
    function setCurrent(id) {
        Object.keys(links).forEach(function (k) {
            if (k === id) links[k].setAttribute('aria-current', 'true'); else links[k].removeAttribute('aria-current');
        });
    }
    setCurrent(hash && links[hash] ? hash : 'profile');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { if (en.isIntersecting) setCurrent(en.target.id); });
        }, { rootMargin: '-20% 0px -70% 0px' });
        Object.keys(links).forEach(function (id) { var s = document.getElementById(id); if (s) io.observe(s); });
    }

    // Client-side auto-logout while this page is open (the server enforces the same limit on every request).
    var LOGOUT_URL = <?= js(route('logout', ['token' => csrf_token()])) ?>;
    var hours = <?= js($auto_logout_enabled ? $auto_logout_hours : 0) ?>;
    if (hours > 0) {
        var last = Date.now();
        ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(function (evt) {
            document.addEventListener(evt, function () { last = Date.now(); }, { passive: true });
        });
        setInterval(function () {
            if (Date.now() - last > hours * 3600000) window.location.href = LOGOUT_URL;
        }, 60000);
    }
})();
</script>
<?php app_footer();
