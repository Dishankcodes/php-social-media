<?php
/**
 * logout.php — logs out users and admins.
 * Use a POST form with csrf_field(), or a link: logout.php?token=<?= e(csrf_token()) ?>
 * (the token stops other sites from silently logging people out).
 * A missing/stale token shows a small confirmation page with a fresh token
 * instead of silently doing nothing.
 */
require_once __DIR__ . '/includes/app.php';

$token = $_POST['csrf_token'] ?? ($_GET['token'] ?? '');
if (is_string($token) && $token !== '' && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) {
    logout_all();
    redirect('login.php');
}

$loggedIn = current_user_id() || !empty($_SESSION['adminname']);
if (!$loggedIn) {
    redirect('login.php');
}
$backUrl = !empty($_SESSION['adminname']) ? 'admin_dashboard.php' : 'profile.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log out</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <div class="container py-5" style="max-width: 420px;">
        <div class="card shadow-sm">
            <div class="card-body text-center">
                <h1 class="h5 mb-3">Log out?</h1>
                <p class="text-muted small">Your logout link has expired. Please confirm to log out.</p>
                <form method="post" action="logout.php" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-danger">Log out</button>
                </form>
                <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary ms-2">Cancel</a>
            </div>
        </div>
    </div>
</body>
</html>
