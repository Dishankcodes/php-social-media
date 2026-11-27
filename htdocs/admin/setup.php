<?php
/**
 * admin/setup.php — ONE-TIME creation of the first superadmin.
 * Works only while the `admins` table is empty. Delete this file after use.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_auth.php';

$count = (int) (db_one('SELECT COUNT(*) AS c FROM admins')['c'] ?? 0);

if ($count > 0) {
    http_response_code(403);
    auth_header('Setup is done', ['description' => 'Admin setup is already complete.']);
    ?>
    <h1>Setup is already done</h1>
    <p class="sf-auth__lead">An admin account exists, so this page is switched off. For safety, delete admin/setup.php from the server.</p>
    <a class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg" href="<?= e(route('login', ['tab' => 'admin'])) ?>">Go to admin login</a>
    <?php
    auth_footer();
    exit;
}

$errors = [];   // field => message
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = post_str('adminname', 191);
    $pass  = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $conf  = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['adminname'] = 'Enter a full email address, like name@example.com. You will log in with it.';
    }
    if ($err = password_policy_error($pass)) {
        $errors['password'] = $err;
    } elseif ($pass !== $conf) {
        $errors['confirm_password'] = 'The two passwords do not match. Type the same password in both fields.';
    }
    if (!$errors) {
        db_query("INSERT INTO admins (adminname, password, role) VALUES (?, ?, 'superadmin')", [$email, hash_password($pass)]);
        flash('success', 'Superadmin created. Log in on the Admin tab, then delete admin/setup.php from the server.');
        redirect(route('login', ['tab' => 'admin']));
    }
}

function setup_invalid(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . e($field) . '-err"' : '';
}

function setup_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<p class="sf-error" id="' . e($field) . '-err">' . e($errors[$field]) . '</p>' : '';
}

auth_header('Set up admin', ['description' => 'Create the first superadmin account.']);
?>
<h1>Create the first superadmin</h1>
<p class="sf-auth__lead">This page works only while no admin exists. The account you create here can add every other admin.</p>
<?php if ($errors): ?>
    <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div>The account was not created. Fix the highlighted fields and try again.</div></div>
<?php endif; ?>
<form method="post" action="<?= e(route('admin_setup')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="sf-field">
        <label class="sf-label" for="setup-email">Admin email</label>
        <input class="sf-input" id="setup-email" type="email" name="adminname" maxlength="191" required autocomplete="username" value="<?= e($email) ?>"<?= setup_invalid($errors, 'adminname') ?>>
        <?= setup_error($errors, 'adminname') ?>
    </div>
    <div class="sf-field">
        <label class="sf-label" for="setup-pw">Password</label>
        <input class="sf-input" id="setup-pw" type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"<?= isset($errors['password']) ? setup_invalid($errors, 'password') : ' aria-describedby="setup-pw-help"' ?>>
        <?= isset($errors['password']) ? setup_error($errors, 'password') : '<p class="sf-help" id="setup-pw-help">At least 8 characters, with letters and numbers.</p>' ?>
    </div>
    <div class="sf-field">
        <label class="sf-label" for="setup-pw2">Confirm password</label>
        <input class="sf-input" id="setup-pw2" type="password" name="confirm_password" minlength="8" maxlength="72" required autocomplete="new-password"<?= setup_invalid($errors, 'confirm_password') ?>>
        <?= setup_error($errors, 'confirm_password') ?>
    </div>
    <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg">Create superadmin</button>
</form>
<p class="sf-auth__alt">After this, delete admin/setup.php from the server.</p>
<?php auth_footer();
