<?php
/**
 * admin/settings.php — admin passwords.
 *  - Every admin can change their own password (current password required).
 *  - Superadmins can also set a new password for another admin (no current password needed).
 * A change ends that admin's other sessions (password_session_sync). Rate limited per session.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

$loggedRole    = require_admin();
$loggedAdmin   = (string) $_SESSION['adminname'];
$loggedAdminId = (int) $_SESSION['admin_id'];
$isSuper       = ($loggedRole === 'superadmin');

csrf_protect_post();

$selfError  = null;   // errors for "Your password"
$otherError = null;   // errors for "Another admin's password"
$otherPick  = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $target_admin_id = post_int('admin_id');
    // Passwords are never trimmed: whitespace is part of the password.
    $current_password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new_password     = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm_password = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    $isSelf = $target_admin_id === $loggedAdminId;
    $error = null;

    if (!rate_limit('admin_pw_change', 10, 600)) {
        $error = 'Too many password changes in a short time. Wait 10 minutes, then try again.';
    }

    $target = $target_admin_id > 0 ? db_one('SELECT id, adminname, password FROM admins WHERE id = ?', [$target_admin_id]) : null;
    if ($error === null && !$target) {
        $error = 'Choose an admin from the list. The one you picked no longer exists.';
    }
    if ($error === null && !$isSuper && !$isSelf) {
        $error = 'Only a superadmin can change another admin\'s password.';
    }
    if ($error === null) {
        if ($new_password === '' || $confirm_password === '') {
            $error = 'Fill in both new password fields.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'The two new passwords do not match. Type the same password in both fields.';
        } elseif ($err = password_policy_error($new_password)) {
            $error = $err;
        }
    }
    // Changing your own password requires the current one.
    if ($error === null && $isSelf) {
        if ($current_password === '' || !verify_password_and_upgrade($current_password, $target['password'], 'admins', (int) $target['id'])) {
            $error = 'Your current password is not right. Check it and try again.';
        }
    }

    if ($error === null) {
        db_query('UPDATE admins SET password = ? WHERE id = ?', [hash_password($new_password), (int) $target['id']]);
        password_session_sync('admins', (int) $target['id']); // ends that admin's other sessions
        error_log('[SocialFlow] admin "' . $loggedAdmin . '" changed password of admin id ' . (int) $target['id']);
        flash('success', $isSelf ? 'Password changed' : 'Password reset for ' . $target['adminname']);
        redirect(route('admin_settings'));
    }

    if ($isSelf) {
        $selfError = $error;
    } else {
        $otherError = $error;
        $otherPick = $target_admin_id;
        if (!$isSuper) {
            flash('error', $error); // that form is not shown to this role
        }
    }
}

// Superadmins can reset any other admin's password.
$others = $isSuper
    ? db_all('SELECT id, adminname, role FROM admins WHERE id <> ? ORDER BY adminname ASC', [$loggedAdminId])
    : [];

$roleLabels = ['superadmin' => 'Superadmin', 'editor' => 'Editor', 'viewer' => 'Viewer'];

admin_header('Settings', 'settings', ['description' => 'Admin password settings.']);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Settings</h1>
        <p>You are logged in as <?= e($loggedAdmin) ?>, with the <?= e(strtolower($roleLabels[$loggedRole] ?? $loggedRole)) ?> role.</p>
    </div>
</header>

<div class="adb-settings">
    <section class="sf-panel" aria-labelledby="pw-self-title">
        <div class="sf-panel__head"><h2 class="sf-panel__title" id="pw-self-title">Your password</h2></div>
        <p class="sf-small sf-muted">Changing it signs you out everywhere else.</p>
        <?php if ($selfError): ?>
            <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div><?= e($selfError) ?></div></div>
        <?php endif; ?>
        <form method="post" action="<?= e(route('admin_settings')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">
            <input type="hidden" name="admin_id" value="<?= $loggedAdminId ?>">
            <input type="text" name="username" value="<?= e($loggedAdmin) ?>" autocomplete="username" class="sf-visually-hidden" tabindex="-1" aria-hidden="true" readonly>
            <div class="sf-field">
                <label class="sf-label" for="cur-pw">Current password</label>
                <input class="sf-input" id="cur-pw" name="current_password" type="password" required autocomplete="current-password">
            </div>
            <div class="sf-field">
                <label class="sf-label" for="new-pw">New password</label>
                <input class="sf-input" id="new-pw" name="new_password" type="password" minlength="8" maxlength="72" required
                       autocomplete="new-password" aria-describedby="new-pw-help">
                <p class="sf-help" id="new-pw-help">At least 8 characters, with letters and numbers.</p>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="new-pw2">Confirm new password</label>
                <input class="sf-input" id="new-pw2" name="confirm_password" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
            </div>
            <div class="sf-form-actions">
                <button type="submit" class="sf-btn sf-btn--primary">Change password</button>
            </div>
        </form>
    </section>

    <?php if ($isSuper): ?>
    <section class="sf-panel" aria-labelledby="pw-other-title">
        <div class="sf-panel__head"><h2 class="sf-panel__title" id="pw-other-title">Reset another admin's password</h2></div>
        <p class="sf-small sf-muted">For an admin who is locked out. They are signed out everywhere, and you share the new password with them privately.</p>
        <?php if (!$others): ?>
            <div class="sf-empty adb-empty--small">
                <p>You are the only admin. Add someone on the Team page to reset their password here.</p>
                <a class="sf-btn sf-btn--secondary" href="<?= e(route('admin_team')) ?>#add-admin">Add admin</a>
            </div>
        <?php else: ?>
            <?php if ($otherError): ?>
                <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div><?= e($otherError) ?></div></div>
            <?php endif; ?>
            <form method="post" action="<?= e(route('admin_settings')) ?>"
                  data-sf-confirm="Reset this admin's password? They will be signed out everywhere." data-sf-confirm-label="Reset password">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="sf-field">
                    <label class="sf-label" for="other-id">Admin</label>
                    <select class="sf-select" id="other-id" name="admin_id" required>
                        <?php foreach ($others as $a): ?>
                            <option value="<?= (int) $a['id'] ?>"<?= (int) $a['id'] === $otherPick ? ' selected' : '' ?>><?= e($a['adminname']) ?> (<?= e($roleLabels[$a['role']] ?? $a['role']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="other-pw">New password</label>
                    <input class="sf-input" id="other-pw" name="new_password" type="password" minlength="8" maxlength="72" required
                           autocomplete="new-password" aria-describedby="other-pw-help">
                    <p class="sf-help" id="other-pw-help">At least 8 characters, with letters and numbers.</p>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="other-pw2">Confirm new password</label>
                    <input class="sf-input" id="other-pw2" name="confirm_password" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
                </div>
                <div class="sf-form-actions">
                    <button type="submit" class="sf-btn sf-btn--secondary">Reset password</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
<?php admin_footer();
