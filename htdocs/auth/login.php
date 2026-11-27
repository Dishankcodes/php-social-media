<?php
/**
 * auth/login.php — log in as a member (default) or as an admin (?tab=admin).
 * Members land on the feed, admins on the admin dashboard.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/auth_helpers.php';
require_once dirname(__DIR__) . '/includes/layout_auth.php';

const LOGIN_GENERIC_ERROR = "That email and password don't match an account. Check both and try again, or reset your password.";
const LOGIN_LOCKED_ERROR  = 'Too many failed attempts. Wait 15 minutes, then try again, or reset your password.';
// Dummy bcrypt hash so a missing account takes about as long as a wrong password.
const LOGIN_DUMMY_HASH    = '$2y$10$mptxIhpcH.HgOYyJeSv.uuTctoT2tAe28TD18pYy61ilMfXdf108y';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Already logged in? Go straight to the right place.
if ($method === 'GET') {
    if (!empty($_SESSION['adminname']) && !empty($_SESSION['role'])) {
        redirect(route('admin'));
    }
    if (current_user_id()) {
        redirect(route('feed'));
    }
}

csrf_protect_post();

// ---------------------------------------------------------------- admin login
if ($method === 'POST' && isset($_POST['admin_login'])) {
    $adminname = post_str('adminname', 190);
    $password  = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($adminname === '' || $password === '') {
        $_SESSION['error'] = 'Enter your admin email and password to log in.';
        redirect(route('login', ['tab' => 'admin']));
    }
    if (auth_too_many_attempts('admin_login', $adminname, 5, 20, 900)) {
        $_SESSION['error'] = 'Too many failed attempts. Wait 15 minutes, then try again.';
        redirect(route('login', ['tab' => 'admin']));
    }

    $admin = db_one('SELECT id, adminname, password, role FROM admins WHERE adminname = ? LIMIT 1', [$adminname]);
    if ($admin) {
        $ok = verify_password_and_upgrade($password, $admin['password'], 'admins', (int)$admin['id']);
    } else {
        password_verify($password, LOGIN_DUMMY_HASH);
        $ok = false;
    }

    if ($ok) {
        auth_clear_attempts('admin_login', $adminname);
        unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
        login_admin($admin);
        redirect(route('admin'));
    }

    auth_record_attempt('admin_login', $adminname);
    $_SESSION['error'] = "That admin email and password don't match. Check both and try again.";
    $_SESSION['login_admin_email'] = $adminname;
    redirect(route('login', ['tab' => 'admin']));
}

// ---------------------------------------------------------------- user login
if ($method === 'POST' && isset($_POST['user_login'])) {
    $email    = post_str('username', 190);   // field is named "username" but holds the email
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($email === '' || $password === '') {
        $_SESSION['error'] = 'Enter your email and password to log in.';
        $_SESSION['login_email'] = $email;
        redirect(route('login'));
    }
    if (auth_too_many_attempts('user_login', $email, 5, 30, 900)) {
        $_SESSION['error'] = LOGIN_LOCKED_ERROR;
        redirect(route('login'));
    }

    $user = db_one(
        'SELECT id, email, first_name, last_name, password, status, login_type FROM users WHERE email = ? LIMIT 1',
        [$email]
    );
    if ($user) {
        // An empty stored password (e.g. unfinished Google signup) never matches.
        $ok = verify_password_and_upgrade($password, $user['password'], 'users', (int)$user['id']);
    } else {
        password_verify($password, LOGIN_DUMMY_HASH);
        $ok = false;
    }

    if (!$ok) {
        auth_record_attempt('user_login', $email);
        $_SESSION['error'] = LOGIN_GENERIC_ERROR;
        $_SESSION['login_email'] = $email;
        redirect(route('login'));
    }

    auth_clear_attempts('user_login', $email);

    $blocked = auth_status_block_message($user['status'] ?? '');
    if ($blocked !== null) {
        $_SESSION['error'] = $blocked;
        redirect(route('login'));
    }

    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since'], $_SESSION['login_email']);
    unset($user['password']);
    login_user($user);
    redirect(route('feed'));
}

if ($method === 'POST') {
    redirect(route('login'));
}

// Success messages (account created, password reset, logged out) become toasts in the footer.
$errorMsg   = auth_take_message('error');
$activeTab  = (($_GET['tab'] ?? '') === 'admin') ? 'admin' : 'user';
$oldEmail   = is_string($_SESSION['login_email'] ?? null) ? $_SESSION['login_email'] : '';
$oldAdmin   = is_string($_SESSION['login_admin_email'] ?? null) ? $_SESSION['login_admin_email'] : '';
unset($_SESSION['login_email'], $_SESSION['login_admin_email']);
$site = sf_site_name();

auth_header($activeTab === 'admin' ? 'Admin log in' : 'Log in', [
    'description' => 'Log in to ' . $site . ', a small, calm social network for people you actually know.',
]);
?>
<h1><?= $activeTab === 'admin' ? 'Log in to the admin area' : 'Log in to ' . e($site) ?></h1>
<p class="sf-auth__lead">
    <?php if ($activeTab === 'admin'): ?>
        For team members who look after <?= e($site) ?>. Members log in on the other tab.
    <?php else: ?>
        Welcome back. See what the people you follow have posted.
    <?php endif; ?>
</p>

<nav class="sf-tabs sf-auth__tabs" aria-label="Account type">
    <a href="<?= e(route('login')) ?>"<?= sf_current('user', $activeTab) ?>><i class="bi bi-person" aria-hidden="true"></i>Member</a>
    <a href="<?= e(route('login', ['tab' => 'admin'])) ?>"<?= sf_current('admin', $activeTab) ?>><i class="bi bi-shield-lock" aria-hidden="true"></i>Admin</a>
</nav>

<?php if ($errorMsg !== null): ?>
    <div class="sf-alert sf-alert--error" role="alert" id="login-error">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        <div><?= e($errorMsg) ?>
            <?php if (str_contains($errorMsg, 'contact page')): ?>
                <p class="sf-auth__alertlinks"><a href="<?= e(route('contact')) ?>">Open the contact page</a></p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($activeTab === 'admin'): ?>
    <form method="post" action="<?= e(route('login', ['tab' => 'admin'])) ?>">
        <?= csrf_field() ?>
        <div class="sf-field">
            <label class="sf-label" for="admin-email">Admin email</label>
            <input class="sf-input" id="admin-email" type="email" name="adminname" value="<?= e($oldAdmin) ?>"
                autocomplete="username" maxlength="190" required<?= $errorMsg !== null ? ' aria-describedby="login-error"' : '' ?>
                <?= $oldAdmin === '' ? 'autofocus' : '' ?>>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="admin-password">Password</label>
            <input class="sf-input" id="admin-password" type="password" name="password"
                autocomplete="current-password" required<?= $oldAdmin !== '' ? ' autofocus' : '' ?>>
            <p class="sf-help">Forgot it? Ask a superadmin to reset it for you.</p>
        </div>
        <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="admin_login" value="1" data-busy-label="Logging in…">Log in as admin</button>
    </form>
    <p class="sf-auth__alt">Not on the team? <a href="<?= e(route('login')) ?>">Log in as a member</a></p>
<?php else: ?>
    <form method="post" action="<?= e(route('login')) ?>">
        <?= csrf_field() ?>
        <div class="sf-field">
            <label class="sf-label" for="login-email">Email</label>
            <input class="sf-input" id="login-email" type="email" name="username" value="<?= e($oldEmail) ?>"
                autocomplete="email" maxlength="190" required<?= $errorMsg !== null ? ' aria-describedby="login-error"' : '' ?>
                <?= $oldEmail === '' ? 'autofocus' : '' ?>>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="login-password">Password</label>
            <input class="sf-input" id="login-password" type="password" name="password"
                autocomplete="current-password" required<?= $oldEmail !== '' ? ' autofocus' : '' ?>>
            <p class="sf-help"><a href="<?= e(route('forgot')) ?>">Forgot your password?</a></p>
        </div>
        <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="user_login" value="1" data-busy-label="Logging in…">Log in</button>
    </form>

    <?php if (google_login_enabled()): ?>
        <div class="sf-or">or</div>
        <a class="sf-btn sf-btn--google sf-btn--block sf-btn--lg" href="<?= e(route('google_login')) ?>">
            <i class="bi bi-google" aria-hidden="true"></i>Continue with Google
        </a>
    <?php endif; ?>

    <p class="sf-auth__alt">New here? <a href="<?= e(route('register')) ?>">Create an account</a></p>
<?php endif; ?>
<?php auth_footer();
