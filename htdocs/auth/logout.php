<?php
/**
 * auth/logout.php — logs out users and admins.
 * Use a POST form with csrf_field(), or a link: route('logout', ['token' => csrf_token()])
 * (the token stops other sites from silently logging people out).
 * A missing/stale token shows a small confirmation page with a fresh token
 * instead of silently doing nothing.
 */
require_once dirname(__DIR__) . '/includes/app.php';

$token = $_POST['csrf_token'] ?? ($_GET['token'] ?? '');
if (is_string($token) && $token !== '' && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) {
    logout_all();
    // Fresh session (new id) just to carry the confirmation toast to the login page.
    session_id(session_create_id());
    session_start();
    flash('success', 'Logged out');
    redirect(route('login'));
}

$isAdmin  = !empty($_SESSION['adminname']);
$loggedIn = current_user_id() || $isAdmin;
if (!$loggedIn) {
    redirect(route('login'));
}
$backUrl = $isAdmin ? route('admin') : route('feed');

require_once dirname(__DIR__) . '/includes/layout_auth.php';
auth_header('Log out');
?>
<h1>Log out?</h1>
<p class="sf-auth__lead">Your logout link was out of date, so nothing has happened yet. Confirm below to log out of <?= e(sf_site_name()) ?> on this device.</p>
<form method="post" action="<?= e(route('logout')) ?>" class="sf-btnrow">
    <?= csrf_field() ?>
    <button type="submit" class="sf-btn sf-btn--primary sf-btn--lg">Log out</button>
    <a class="sf-btn sf-btn--secondary sf-btn--lg" href="<?= e($backUrl) ?>">Stay logged in</a>
</form>
<?php auth_footer();
