<?php
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/auth_helpers.php';
require_once __DIR__ . '/includes/auth_chrome.php';

const LOGIN_GENERIC_ERROR = 'Invalid email or password.';
const LOGIN_LOCKED_ERROR  = 'Too many failed attempts. Please wait 15 minutes and try again.';
// Dummy bcrypt hash so a missing account takes about as long as a wrong password.
const LOGIN_DUMMY_HASH    = '$2y$10$mptxIhpcH.HgOYyJeSv.uuTctoT2tAe28TD18pYy61ilMfXdf108y';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Already logged in? Go straight to the right place.
if ($method === 'GET') {
    if (!empty($_SESSION['adminname']) && !empty($_SESSION['role'])) {
        redirect('admin_dashboard.php');
    }
    if (current_user_id()) {
        redirect('profile.php');
    }
}

csrf_protect_post();

// ---------------------------------------------------------------- admin login
if ($method === 'POST' && isset($_POST['admin_login'])) {
    $adminname = post_str('adminname', 190);
    $password  = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($adminname === '' || $password === '') {
        $_SESSION['error'] = 'Please enter your admin email and password.';
        redirect('login.php?tab=admin');
    }
    if (auth_too_many_attempts('admin_login', $adminname, 5, 20, 900)) {
        $_SESSION['error'] = LOGIN_LOCKED_ERROR;
        redirect('login.php?tab=admin');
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
        redirect('admin_dashboard.php');
    }

    auth_record_attempt('admin_login', $adminname);
    $_SESSION['error'] = 'Invalid admin email or password.';
    redirect('login.php?tab=admin');
}

// ---------------------------------------------------------------- user login
if ($method === 'POST' && isset($_POST['user_login'])) {
    $email    = post_str('username', 190);   // field is named "username" but holds the email
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($email === '' || $password === '') {
        $_SESSION['error'] = 'Please enter your email and password.';
        redirect('login.php');
    }
    if (auth_too_many_attempts('user_login', $email, 5, 30, 900)) {
        $_SESSION['error'] = LOGIN_LOCKED_ERROR;
        redirect('login.php');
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
        redirect('login.php');
    }

    auth_clear_attempts('user_login', $email);

    $blocked = auth_status_block_message($user['status'] ?? '');
    if ($blocked !== null) {
        $_SESSION['error'] = $blocked;
        redirect('login.php');
    }

    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since'], $_SESSION['login_email']);
    unset($user['password']);
    login_user($user);
    redirect('profile.php');
}

$errorMsg   = auth_take_message('error');
$successMsg = auth_take_message('success');
$oldEmail   = is_string($_SESSION['login_email'] ?? null) ? $_SESSION['login_email'] : '';
unset($_SESSION['login_email']);
$activeTab  = (($_GET['tab'] ?? '') === 'admin') ? 'admin' : 'user';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title>Log in · <?= e(auth_site_name()) ?></title>
    <meta name="description" content="Log in to <?= e(auth_site_name()) ?>, an open-source social network built with PHP and MySQL as a student portfolio project.">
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
            position: relative;
            z-index: 1;
        }

        body.dark-mode .login-box {
            background: rgba(30, 30, 30, 0.9);
        }

        .tab-btn {
            cursor: pointer;
            padding: 10px;
            border-bottom: 2px solid transparent;
        }

        .tab-btn.active {
            border-bottom: 2px solid #0d6efd;
            font-weight: bold;
            color: #0d6efd;
        }

        /* Sidebar Styles */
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
            z-index: 2;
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

        .text-primary {
            --bs-text-opacity: 1;
            color: white;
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
        <div class="login-box shadow" style="padding:30px; width:200%;">
            <?php auth_brand_row(); ?>
            <h1 class="auth-title">Log in to <?= e(auth_site_name()) ?></h1>
            <p class="auth-sub">Welcome back. New here? <a href="register.php">Create a free account</a>.</p>

            <div class="d-flex mb-3 justify-content-around border-bottom">
                <div id="userTab" class="tab-btn active" onclick="switchTab('user')">👤 User</div>
                <div id="adminTab" class="tab-btn" onclick="switchTab('admin')">🛡 Admin</div>
            </div>

            <?php if ($errorMsg !== null): ?>
                <div class="alert alert-danger text-center py-2"><?= e($errorMsg) ?></div>
            <?php endif; ?>

            <?php if ($successMsg !== null): ?>
                <div class="alert alert-success text-center py-2"><?= e($successMsg) ?></div>
            <?php endif; ?>

            <!-- User Form -->
            <form id="userForm" method="POST" action="login.php">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <input type="email" class="form-control" placeholder="user@example.com" name="username"
                        value="<?= e($oldEmail) ?>" autocomplete="email" maxlength="190" required>
                </div>
                <div class="mb-1">
                    <input type="password" class="form-control" placeholder="Enter your password" name="password"
                        autocomplete="current-password" required>
                </div>

                <!-- Forgot password -->
                <div class="text-end mb-3">
                    <a href="forget.php" id="forgotPasswordLink" style="text-decoration:none;">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary w-100" name="user_login" value="1">Log in</button>
                <?php if (google_login_enabled()): ?>
                    <a href="google_login.php"
                        class="btn btn-light w-100 mt-2 d-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-google"></i> <span>Sign in with Google</span>
                    </a>
                <?php endif; ?>
                <p class="signup-link mt-2" style="text-align:center">
                    Don’t have an account?
                    <a href="register.php">Create one</a>
                </p>
            </form>

            <!-- Admin Form -->
            <form id="adminForm" method="POST" action="login.php" style="display:none;">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <input type="email" class="form-control" placeholder="admin@example.com" name="adminname"
                        autocomplete="username" maxlength="190" required>
                </div>
                <div class="mb-1">
                    <input type="password" class="form-control" placeholder="Enter admin password" name="password"
                        autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 mt-2" name="admin_login" value="1">Log in as admin</button>
            </form>

            <?php auth_trust_note(); ?>

            <div class="mt-3 text-center">
                <button id="themeToggle" class="btn btn-sm btn-outline-primary" type="button"> ☀ Light Mode</button>
            </div>
        </div>
    </div>

    <?php auth_footer(); ?>

    <script>
        // Theme Toggle
        const toggleBtn = document.getElementById('themeToggle');
        toggleBtn.addEventListener('click', () => {
            document.body.classList.toggle('dark-mode');
            document.body.classList.toggle('light-mode');
            toggleBtn.textContent = document.body.classList.contains('dark-mode') ? '☀ Light Mode' : '🌙 Dark Mode';
        });

        // Tab Switching
        function switchTab(type) {
            document.getElementById('userTab').classList.remove('active');
            document.getElementById('adminTab').classList.remove('active');
            document.getElementById(type + 'Tab').classList.add('active');

            document.getElementById('userForm').style.display = type === 'user' ? 'block' : 'none';
            document.getElementById('adminForm').style.display = type === 'admin' ? 'block' : 'none';
        }

        // Sidebar Toggle
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        sidebarToggle.addEventListener('click', () => {
            sidebar.style.left = sidebar.style.left === '0px' ? '-250px' : '0px';
        });
        sidebarToggle.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); sidebarToggle.click(); }
        });

        // Re-open the tab that was used (e.g. after a failed admin login)
        switchTab(<?= js($activeTab) ?>);
    </script>
</body>

</html>
