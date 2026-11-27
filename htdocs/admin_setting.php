<?php
require_once __DIR__ . '/includes/app.php';

// --- Restrict page to logged-in admins (role + admin_id re-read from DB) ---
$loggedRole = require_admin();
$loggedAdmin = (string) $_SESSION['adminname'];
$loggedAdminId = (int) $_SESSION['admin_id'];
$isSuper = ($loggedRole === 'superadmin');

csrf_protect_post();

$errors = [];
$success = flash('setting_success');

// Handle password change POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $target_admin_id = post_int('admin_id');
    // Passwords are never trimmed: whitespace is part of the password.
    $current_password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new_password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm_password = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    if (!rate_limit('admin_pw_change', 10, 600)) {
        $errors[] = 'Too many attempts. Please wait a few minutes and try again.';
    }

    $target = $target_admin_id > 0 ? db_one('SELECT id, adminname, password FROM admins WHERE id = ?', [$target_admin_id]) : null;
    if (!$target) {
        $errors[] = 'Invalid admin selected.';
    }

    $isSelf = $target && (int) $target['id'] === $loggedAdminId;
    if ($target && !$isSuper && !$isSelf) {
        $errors[] = 'You are not authorized to change this admin\'s password.';
    }

    if ($new_password === '' || $confirm_password === '') {
        $errors[] = 'Please fill both password fields.';
    } elseif ($new_password !== $confirm_password) {
        $errors[] = 'Passwords do not match.';
    } elseif ($err = password_policy_error($new_password)) {
        $errors[] = $err;
    }

    // Changing your own password requires the current one.
    if (empty($errors) && $isSelf) {
        if ($current_password === '' || !verify_password_and_upgrade($current_password, $target['password'], 'admins', (int) $target['id'])) {
            $errors[] = 'Current password is incorrect.';
        }
    }

    if (empty($errors)) {
        db_query('UPDATE admins SET password = ? WHERE id = ?', [hash_password($new_password), (int) $target['id']]);
        password_session_sync('admins', (int) $target['id']); // ends that admin's other sessions
        error_log('[SocialFlow] admin "' . $loggedAdmin . '" changed password of admin id ' . (int) $target['id']);
        flash('setting_success', $isSelf ? 'Your password was changed successfully.'
            : 'Password changed successfully for ' . $target['adminname'] . '.');
        redirect('admin_setting.php');
    }
}

// Non-superadmins may only manage their own account.
if ($isSuper) {
    $admins = db_all('SELECT id, adminname, role FROM admins ORDER BY id ASC');
} else {
    $admins = db_all('SELECT id, adminname, role FROM admins WHERE id = ?', [$loggedAdminId]);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Setting</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <?= csrf_meta() ?>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <script src="assets/js/jquery-3.7.1.min.js"></script>
    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
    <style>
        @font-face {
            font-family: "bootstrap-icons";
            src: url("assets/fonts/bootstrap-icons.woff2") format("woff2"),
                url("assets/fonts/bootstrap-icons.woff") format("woff");
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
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

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px
        }

        th,
        td {
            padding: 10px;
            border: 1px solid #ddd;
            text-align: left
        }

        th {
            background: #f4f4f4
        }

        .notice {
            padding: 12px;
            background: #e8f5e9;
            border: 1px solid #c8e6c9;
            margin-bottom: 12px
        }

        .error {
            padding: 12px;
            background: #ffebee;
            border: 1px solid #ffcdd2;
            margin-bottom: 12px
        }

        .btn {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 6px;
            border: 0;
            cursor: pointer
        }

        .btn-primary {
            background: #1976d2;
            color: #fff
        }

        .btn-danger {
            background: #d32f2f;
            color: #fff
        }

        .small {
            font-size: 0.9em;
            color: #555
        }

        .form-row {
            margin-bottom: 8px
        }

        .input {
            padding: 8px;
            width: 100%;
            box-sizing: border-box
        }

        .container {
            display: grid;
            grid-template-columns: 1fr 360px;
            gap: 20px
        }

        @media(max-width:900px) {
            .container {
                grid-template-columns: 1fr
            }
        }

        .card {
            background-color: var(--card-bg);
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }


        .toggle-btn,
        .dark-mode-btn {
            background: none;
            border: none;
            color: var(--text);
            font-size: 20px;
            cursor: pointer;
        }

        body.dark-mode th {
            background-color: #1f2937;
            ;
            color: #fff;
        }

        body.dark-mode .error {
            background-color: #222;
            color: #fff;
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
                <a href="logout.php?token=<?= e(csrf_token()) ?>" class="logout"><i class="bi bi-box-arrow-right"></i>
                    <span class="text">Logout</span></a>
                <a href="admin_dashboard.php"><i class="bi bi-house-door"></i> <span class="text">Dashboard</span></a>
                <a href="admin_user.php"><i class="bi bi-people"></i> <span class="text">Users</span></a>
                <a href="admin_post.php"><i class="bi bi-chat-dots"></i><span class="text">Posts</span></a>
                <a href="admin_profiles.php"><i class="bi bi-person-badge"></i>
                    <span class="text">Profile</span></a>
                <a href="control.php"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
                <a href="review.php"><i class="bi bi-chat-square-text"></i> <span class="text">Review</span></a>
                <a href="admin_setting.php" class="active"><i class="bi bi-gear"></i><span
                        class="text">Settings</span></a>
            </nav>
        </aside>

        <!-- Main Content -->
        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>

                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>
            <h1>Admin Settings</h1>
            <p class="small">Logged in as <strong><?= e($loggedAdmin) ?></strong>
                (<?= e($loggedRole) ?>)</p>

            <?php if (!empty($errors)): ?>
                <div class="error">
                    <?php foreach ($errors as $err) {
                        echo '<div>' . e($err) . '</div>';
                    } ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="notice"><?= e($success) ?></div>
            <?php endif; ?>

            <div class="container">
                <div>
                    <h2>Admins</h2>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Admin Name</th>
                                <th>Role</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($admins as $a): ?>
                                <tr>
                                    <td><?php echo (int) $a['id']; ?></td>
                                    <td><?= e($a['adminname']) ?></td>
                                    <td><?= e($a['role']) ?></td>
                                    <td><button type="button" class="btn btn-primary select-admin"
                                            data-id="<?= (int) $a['id'] ?>" data-name="<?= e($a['adminname']) ?>">Change
                                            Password</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div>
                    <h2 id="form-title">Change Password</h2>
                    <form method="post" onsubmit="return validateForm();">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-row">
                            <label for="admin_id">Select Admin</label>
                            <select id="admin_id" name="admin_id" class="input">
                                <?php foreach ($admins as $a): ?>
                                    <option value="<?= (int) $a['id'] ?>" <?= (int) $a['id'] === $loggedAdminId ? 'selected' : '' ?>>
                                        <?= (int) $a['id'] . ' — ' . e($a['adminname']) . ' (' . e($a['role']) . ')' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row" id="current-row">
                            <label for="current_password">Current password</label>
                            <input id="current_password" name="current_password" type="password" class="input"
                                autocomplete="current-password">
                        </div>
                        <div class="form-row">
                            <label for="new_password">New password</label>
                            <input id="new_password" name="new_password" type="password" class="input" minlength="8"
                                maxlength="72" autocomplete="new-password" required>
                            <div class="small">At least 8 characters, with letters and numbers.</div>
                        </div>
                        <div class="form-row">
                            <label for="confirm_password">Confirm password</label>
                            <input id="confirm_password" name="confirm_password" type="password" class="input"
                                minlength="8" maxlength="72" autocomplete="new-password" required>
                        </div>
                        <div class="form-row">
                            <button type="submit" class="btn btn-primary">Save</button>
                            <button type="button" class="btn btn-danger" onclick="resetForm();">Reset</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Sidebar toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const main = document.getElementById('main');
            sidebar.classList.toggle('collapsed');
            main.classList.toggle('collapsed');
        }

        // Dark mode toggle
        function toggleDarkMode() {
            document.body.classList.toggle('dark-mode');
            // Save preference
            if (document.body.classList.contains('dark-mode')) {
                localStorage.setItem('theme', 'dark');
            } else {
                localStorage.setItem('theme', 'light');
            }
        }

        // Load saved theme
        window.onload = function () {
            if (localStorage.getItem('theme') === 'dark') {
                document.body.classList.add('dark-mode');
            }
        }

        var LOGGED_ADMIN_ID = <?= js($loggedAdminId) ?>;
        function syncCurrentField() {
            var sel = document.getElementById('admin_id');
            var self = sel && parseInt(sel.value, 10) === LOGGED_ADMIN_ID;
            document.getElementById('current-row').style.display = self ? '' : 'none';
            document.getElementById('current_password').required = !!self;
        }
        function selectAdmin(id, name) {
            var sel = document.getElementById('admin_id');
            if (!sel) return;
            sel.value = id;
            document.getElementById('form-title').innerText = 'Change Password for ' + name;
            syncCurrentField();
        }
        function resetForm() {
            document.querySelector('form[method=post]').reset();
            document.getElementById('form-title').innerText = 'Change Password';
            syncCurrentField();
        }
        document.querySelectorAll('.select-admin').forEach(function (btn) {
            btn.addEventListener('click', function () {
                selectAdmin(parseInt(btn.getAttribute('data-id'), 10), btn.getAttribute('data-name'));
            });
        });
        document.getElementById('admin_id').addEventListener('change', syncCurrentField);
        syncCurrentField();
        function validateForm() {
            var p1 = document.getElementById('new_password').value;
            var p2 = document.getElementById('confirm_password').value;
            if (p1 !== p2) { alert('Passwords do not match.'); return false; }
            if (p1.length < 8 || !/[A-Za-z]/.test(p1) || !/\d/.test(p1)) { alert('Password must be at least 8 characters and contain letters and numbers.'); return false; }
            return true;
        }
    </script>

</body>

</html>