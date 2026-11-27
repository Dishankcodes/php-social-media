<?php
/**
 * setup_admin.php — ONE-TIME creation of the first superadmin.
 * Works only while the `admins` table is empty. DELETE THIS FILE after use.
 */
require_once __DIR__ . '/includes/app.php';

$count = (int)(db_one('SELECT COUNT(*) AS c FROM admins')['c'] ?? 0);
if ($count > 0) {
    http_response_code(403);
    exit('Setup is already complete. Delete setup_admin.php from the server.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = post_str('adminname', 191);
    $pass  = (string)($_POST['password'] ?? '');
    $conf  = (string)($_POST['confirm_password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email (used as the admin login).';
    } elseif ($pass !== $conf) {
        $error = 'Passwords do not match.';
    } elseif ($err = password_policy_error($pass)) {
        $error = $err;
    } else {
        db_query("INSERT INTO admins (adminname, password, role) VALUES (?, ?, 'superadmin')", [$email, hash_password($pass)]);
        flash('success', 'Superadmin created. Log in on the Admin tab — and delete setup_admin.php now.');
        redirect('login.php?tab=admin');
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SocialFlow setup</title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:440px">
  <h1 class="h4 mb-3">Create the first superadmin</h1>
  <p class="text-muted small">This page only works while no admin exists. Delete <code>setup_admin.php</code> afterwards.</p>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="card card-body">
    <?= csrf_field() ?>
    <label class="form-label" for="a">Admin email</label>
    <input class="form-control mb-3" id="a" type="email" name="adminname" required value="<?= e($_POST['adminname'] ?? '') ?>">
    <label class="form-label" for="p">Password (8+ chars, letters and numbers)</label>
    <input class="form-control mb-3" id="p" type="password" name="password" required minlength="8" autocomplete="new-password">
    <label class="form-label" for="c">Confirm password</label>
    <input class="form-control mb-3" id="c" type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
    <button class="btn btn-primary w-100">Create superadmin</button>
  </form>
</div>
</body>
</html>
