<?php
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/auth_helpers.php';
require_once __DIR__ . '/includes/auth_chrome.php';

// Logged-in users don't need to register.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && current_user_id()) {
    redirect('profile.php');
}

csrf_protect_post();

$countryCodes = auth_country_codes();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['register'])) {
    $first_name   = post_str('first_name', 100);
    $last_name    = post_str('last_name', 100);
    $country_code = post_str('country_code', 5);
    $phone        = auth_digits(post_str('phone', 30));
    $email        = post_str('email', 200);
    $password     = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm      = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $honeypot     = post_str('website', 200);

    // Keep what the user typed (never the password) so they don't have to retype it.
    $_SESSION['register_old'] = [
        'first_name' => $first_name, 'last_name' => $last_name,
        'country_code' => $country_code, 'phone' => $phone, 'email' => $email,
    ];

    $error = null;
    if ($honeypot !== '') {
        $error = 'Registration failed. Please try again.';
    } elseif (auth_too_many_attempts('register', '', 1000, 10, 3600)) {
        $error = 'Too many sign-ups from your network. Please try again later.';
    } elseif ($first_name === '' || mb_strlen($first_name) > 50 || !preg_match('/^[\p{L}\p{M}\' .-]+$/u', $first_name)) {
        $error = 'Please enter a valid first name (letters only, max 50 characters).';
    } elseif ($last_name === '' || mb_strlen($last_name) > 50 || !preg_match('/^[\p{L}\p{M}\' .-]+$/u', $last_name)) {
        $error = 'Please enter a valid last name (letters only, max 50 characters).';
    } elseif (!isset($countryCodes[$country_code])) {
        $error = 'Please choose a valid country code.';
    } elseif (!preg_match('/^[0-9]{7,15}$/', $phone)) {
        $error = 'Phone number must be 7 to 15 digits.';
    } elseif (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (($pErr = password_policy_error($password)) !== null) {
        $error = $pErr;
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Passwords do not match.';
    }

    if ($error === null) {
        $full_phone = $country_code . $phone;
        $exists = db_one('SELECT id FROM users WHERE email = ? OR phone = ? LIMIT 1', [$email, $full_phone]);
        if ($exists) {
            $error = 'Email or phone number already registered.';
        } else {
            try {
                db_query(
                    'INSERT INTO users (first_name, last_name, phone, email, password) VALUES (?, ?, ?, ?, ?)',
                    [$first_name, $last_name, $full_phone, $email, hash_password($password)]
                );
                auth_record_attempt('register', '');
                unset($_SESSION['register_old']);
                $_SESSION['success'] = 'Registration successful! You can now log in.';
                redirect('login.php');
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() === 1062) {
                    $error = 'Email or phone number already registered.';
                } else {
                    error_log('[SocialFlow] register insert failed: ' . $e->getMessage());
                    $error = 'Something went wrong while creating your account. Please try again.';
                }
            }
        }
    }

    $_SESSION['error'] = $error;
    redirect('register.php');
}

$errorMsg   = auth_take_message('error');
$successMsg = auth_take_message('success');
$old = is_array($_SESSION['register_old'] ?? null) ? $_SESSION['register_old'] : [];
unset($_SESSION['register_old']);
$oldCode = $old['country_code'] ?? '+91';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title>Create an account · <?= e(auth_site_name()) ?></title>
    <meta name="description" content="Create a free account on <?= e(auth_site_name()) ?>, an open-source social network built with PHP and MySQL as a student portfolio project.">
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <script src="assets/js/jquery-3.7.1.min.js"></script>
    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
    <style>
        @font-face {
            font-family: "bootstrap-icons";
            src: url("assets/fonts/bootstrap-icons.woff2") format("woff2"),
                url("assets/fonts/bootstrap-icons.woff") format("woff");
        }

        body.light-mode {
            background-color: rgb(248, 249, 250);
            color: #000;
        }

        body.dark-mode {
            background-color: rgb(18, 18, 18);
            color: #fff;
        }

        .login-box {
            max-width: 400px;
            margin: auto;
            background: rgba(255, 255, 255, 0.9);
            padding: 20px;
            border-radius: 8px;
        }

        body.dark-mode .login-box {
            background: rgba(30, 30, 30, 0.9);
        }

        #sidebar {
            position: fixed;
            left: -250px;
            top: 0;
            width: 250px;
            height: 100%;
            background: #343a40;
            color: white;
            padding-top: 60px;
            transition: left 0.3s;
        }

        #sidebar a {
            display: block;
            padding: 10px 20px;
            color: white;
            text-decoration: none;
        }

        #sidebar a:hover {
            background: #495057;
        }

        #sidebarToggle {
            position: absolute;
            top: 15px;
            left: 15px;
            font-size: 24px;
            cursor: pointer;
            z-index: 3;
        }

        .hp-field {
            position: absolute;
            left: -10000px;
            width: 1px;
            height: 1px;
            overflow: hidden;
        }

        footer {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            text-align: center;
            padding: 10px 0;
            font-size: 14px;
            transition: background-color 0.3s, color 0.3s;
        }

        body.light-mode footer {
            background-color: #ffffff;
            color: #000000;
            border-top: 1px solid #ccc;
        }

        body.dark-mode footer {
            background-color: #121212;
            color: #ffffff;
            border-top: 1px solid #333;
        }

        footer a {
            color: #0d6efd;
            text-decoration: none;
        }

        footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="dark-mode d-flex flex-column min-vh-100">

    <?php if (google_login_enabled()): ?>
    <!-- TOP RIGHT GOOGLE SIGN-IN BUTTON -->
    <div style="
        position: fixed;
        top: 15px;
        right: 15px;
        z-index: 5;
    ">
        <a href="google_login.php"
           class="btn btn-light btn-sm d-flex align-items-center gap-2 px-3 rounded-pill shadow-sm">
            <i class="bi bi-google"></i>
            <span style="font-weight: 500;">Sign in with Google</span>
        </a>
    </div>
    <?php endif; ?>
    <div id="sidebar">
        <a href="index.php">Home</a>
        <a href="about.php">About</a>
        <a href="help.php">Help / FAQ</a>
        <a href="privacy.php">Privacy Policy</a>
        <a href="terms.php">Terms of Use</a>
        <a href="contact.php">Contact Us</a>
    </div>
    <div id="sidebarToggle" role="button" tabindex="0" aria-label="Open site menu">☰</div>

    <div class="flex-grow-1 d-flex align-items-center px-3 pt-5">
        <div class="login-box shadow" style="padding:30px; width:100%;">
            <?php auth_brand_row(); ?>
            <h1 class="auth-title">Create your <?= e(auth_site_name()) ?> account</h1>
            <p class="auth-sub">It's free. Already a member? <a href="login.php">Log in</a>.</p>
            <?php if ($errorMsg !== null): ?>
                <div class="alert alert-danger text-center py-2"><?= e($errorMsg) ?></div>
            <?php endif; ?>

            <?php if ($successMsg !== null): ?>
                <div class="alert alert-success text-center py-2"><?= e($successMsg) ?></div>
            <?php endif; ?>

            <form method="POST" action="register.php" autocomplete="on">
                <?= csrf_field() ?>
                <!-- Honeypot: humans never see or fill this -->
                <div class="hp-field" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>
                <div class="mb-3">
                    <input type="text" class="form-control" placeholder="First Name" name="first_name"
                        value="<?= e($old['first_name'] ?? '') ?>" maxlength="50" autocomplete="given-name" required>
                </div>
                <div class="mb-3">
                    <input type="text" class="form-control" placeholder="Last Name" name="last_name"
                        value="<?= e($old['last_name'] ?? '') ?>" maxlength="50" autocomplete="family-name" required>
                </div>
                <div class="mb-3">
                    <div class="input-group">
                        <select name="country_code" class="form-select" style="max-width: 120px;" required>
                            <?php foreach ($countryCodes as $code => $label): ?>
                                <option value="<?= e($code) ?>" <?= $code === $oldCode ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" class="form-control" placeholder="Phone Number" name="phone"
                            value="<?= e($old['phone'] ?? '') ?>" inputmode="numeric"
                            pattern="[0-9]{7,15}" maxlength="15" autocomplete="tel-national" required>
                    </div>
                </div>
                <div class="mb-3">
                    <input type="email" class="form-control" placeholder="Email" name="email"
                        value="<?= e($old['email'] ?? '') ?>" maxlength="190" autocomplete="email" required>
                </div>
                <div class="mb-3">
                    <input type="password" class="form-control" placeholder="Password" name="password"
                        minlength="8" maxlength="72" autocomplete="new-password" required>
                    <div class="form-text" style="color:#adb5bd;">At least 8 characters, with letters and numbers.</div>
                </div>
                <div class="mb-3">
                    <input type="password" class="form-control" placeholder="Confirm Password" name="confirm_password"
                        minlength="8" maxlength="72" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100" name="register" value="1">Create Account</button>
            </form>

            <?php auth_trust_note(); ?>

            <div class="mt-3 text-center">
                Already have an account? <a href="login.php" style="color:#0d6efd;">Log in</a>
            </div>
        </div>
    </div>

    <?php auth_footer(); ?>

    <script>
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        sidebarToggle.addEventListener('click', () => {
            sidebar.style.left = sidebar.style.left === '0px' ? '-250px' : '0px';
        });
        sidebarToggle.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); sidebarToggle.click(); }
        });
    </script>
</body>

</html>
