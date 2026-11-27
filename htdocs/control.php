<?php
require_once __DIR__ . '/includes/app.php';

// --- Restrict page to logged-in admins (role re-read from DB every request) ---
$loggedRole    = require_admin();
$loggedAdmin   = (string)$_SESSION['adminname'];
$loggedAdminId = (int)$_SESSION['admin_id'];

csrf_protect_post();

$ALLOWED_ROLES = ['superadmin', 'editor', 'viewer'];

/** Number of superadmins currently in the table. */
function ctl_superadmin_count(): int
{
    $r = db_one("SELECT COUNT(*) AS c FROM admins WHERE role = 'superadmin'");
    return (int)($r['c'] ?? 0);
}

function ctl_validate_name(string $name): ?string
{
    if ($name === '') return 'Admin name is required.';
    if (mb_strlen($name) > 100) return 'Admin name is too long (max 100 characters).';
    if (!preg_match('/^[\p{L}\p{N} ._@+-]+$/u', $name)) return 'Admin name may only contain letters, numbers, spaces and . _ @ + -';
    return null;
}

function ctl_back(string $msg, ?string $error = null): void
{
    if ($error !== null) flash('control_error', $error);
    redirect('control.php?msg=' . rawurlencode($msg));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Add new admin (Superadmin only) ---
    if (isset($_POST['add_admin'])) {
        if ($loggedRole !== 'superadmin') ctl_back('noaccess');

        $name = post_str('adminname', 100);
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $role = post_str('role', 20);

        if ($err = ctl_validate_name($name)) ctl_back('error', $err);
        if (!in_array($role, $ALLOWED_ROLES, true)) ctl_back('error', 'Invalid role.');
        if ($err = password_policy_error($password)) ctl_back('error', $err);
        if (db_one('SELECT id FROM admins WHERE adminname = ?', [$name])) ctl_back('error', 'An admin with that name already exists.');

        db_query('INSERT INTO admins (adminname, password, role) VALUES (?, ?, ?)', [$name, hash_password($password), $role]);
        ctl_back('added');
    }

    // --- Update admin (Superadmin can update all, Editor can update non-superadmins) ---
    if (isset($_POST['update_admin'])) {
        if (!in_array($loggedRole, ['superadmin', 'editor'], true)) ctl_back('noaccess');

        $id = post_int('id');
        $name = post_str('adminname', 100);
        $role = post_str('role', 20);

        if ($id <= 0) ctl_back('error', 'Invalid admin.');
        $target = db_one('SELECT id, adminname, role FROM admins WHERE id = ?', [$id]);
        if (!$target) ctl_back('error', 'Admin not found.');
        if ($err = ctl_validate_name($name)) ctl_back('error', $err);
        if (!in_array($role, $ALLOWED_ROLES, true)) ctl_back('error', 'Invalid role.');

        if ($loggedRole === 'editor') {
            // Editors: no touching superadmins, no granting superadmin, no changing their own role.
            if ($target['role'] === 'superadmin' || $role === 'superadmin') ctl_back('noaccess');
            if ($id === $loggedAdminId && $role !== $target['role']) ctl_back('error', 'You cannot change your own role.');
        }
        // Never leave the system without a superadmin.
        if ($target['role'] === 'superadmin' && $role !== 'superadmin' && ctl_superadmin_count() <= 1) {
            ctl_back('error', 'You cannot demote the last superadmin.');
        }
        if (db_one('SELECT id FROM admins WHERE adminname = ? AND id <> ?', [$name, $id])) {
            ctl_back('error', 'An admin with that name already exists.');
        }

        db_query('UPDATE admins SET adminname = ?, role = ? WHERE id = ?', [$name, $role, $id]);

        // Keep our own session in sync when renaming / re-roling ourselves.
        if ($id === $loggedAdminId) {
            $_SESSION['adminname'] = $name;
            $_SESSION['role'] = $role;
        }
        ctl_back('updated');
    }

    // --- Delete admin (POST only; Superadmin can delete all, Editor cannot delete superadmins) ---
    if (isset($_POST['delete_admin'])) {
        if (!in_array($loggedRole, ['superadmin', 'editor'], true)) ctl_back('noaccess');

        $id = post_int('id');
        $target = $id > 0 ? db_one('SELECT id, role FROM admins WHERE id = ?', [$id]) : null;
        if (!$target) ctl_back('error', 'Admin not found.');
        if ($id === $loggedAdminId) ctl_back('error', 'You cannot delete your own account.');
        if ($loggedRole === 'editor' && $target['role'] === 'superadmin') ctl_back('noaccess');
        if ($target['role'] === 'superadmin' && ctl_superadmin_count() <= 1) ctl_back('error', 'You cannot delete the last superadmin.');

        $prof = db_one('SELECT profile_pic FROM admin_profiles WHERE admin_id = ?', [$id]);
        db_query('DELETE FROM admin_profiles WHERE admin_id = ?', [$id]);
        db_query('DELETE FROM admins WHERE id = ?', [$id]);
        if ($prof) delete_upload($prof['profile_pic'] ?? null);
        ctl_back('deleted');
    }
}

$controlError = flash('control_error');

// --- Fetch admins list (never load password column) ---
$admins = db_all('SELECT id, adminname, role FROM admins ORDER BY id ASC');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Control Panel</title>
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

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            transition: background-color 0.3s, color 0.3s;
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

        .sidebar .menu a span.text {
            transition: all 0.3s;
        }

        .sidebar.collapsed .menu a span.text {
            display: none;
        }

        /* Main content */
        .main {
            flex-grow: 1;
            padding: 20px;
            transition: margin-left 0.3s ease;
            margin-left: 240px;
        }

        .sidebar.collapsed+.main {
            margin-left: 70px;
        }

        /* Topbar */
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .toggle-btn,
        .dark-mode-btn {
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: var(--text-color);
        }

        /* Table */
        /* Table Header */
        .table thead th {
            background-color: #6d28d9;
            color: #fff;
        }

        /* Table Body */
        .table tbody tr {
            background-color: var(--bg-color);
            color: var(--text-color);
            transition: background-color 0.3s, color 0.3s;
        }


        /* Inputs, selects, buttons inside table */
        input,
        select,
        textarea,
        button {
            background-color: var(--bg-color);
            color: var(--text-color);
            border: 1px solid #ccc;
            border-radius: 4px;
            padding: 5px 10px;
            transition: background-color 0.3s, color 0.3s, border-color 0.3s;
        }

        /* Dark mode overrides */
        body.dark-mode {
            --bg-color: #1f2937;
            --text-color: #f9fafb;
            --hover-bg: #374151;
        }

        body.dark-mode .table tbody tr,
        thead,
        th {
            background-color: var(--bg-color) !important;
            color: var(--text-color) !important;
        }

        body.dark-mode input,
        body.dark-mode select,
        body.dark-mode textarea,
        body.dark-mode button {
            background-color: #374151;
            color: #f9fafb;
            border: 1px solid #4b5563;
        }

        /* Table wrapper */
        .table-responsive {
            background-color: var(--bg-color);
            padding: 10px;
            border-radius: 6px;
            transition: background-color 0.3s;
        }

        body.dark-mode .table tbody tr,
        tbody td {
            background-color: var(--bg-color) !important;
            color: var(--text-color) !important;
        }

        /* Light mode logged-in admin row */
        .table tbody tr.active {
            background-color: #6d28d9;
            /* Light mode highlight */
            color: #fff;
            font-weight: bold;
        }

        /* Dark mode logged-in admin row */
        body.dark-mode .table tbody tr.active {
            background-color: #8b5cf6 !important;
            /* Dark mode highlight */
            color: #1f2937 !important;
            /* Dark mode text color */
        }
    </style>
</head>

<body>

    <div class="wrapper">

        <aside class="sidebar" id="sidebar">
            <div class="logo">SocialFlow</div>
            <nav class="menu">
                <a href="logout.php?token=<?= e(csrf_token()) ?>" class="logout"><i class="bi bi-box-arrow-right"></i> <span
                        class="text">Logout</span></a>
                <a href="admin_dashboard.php"><i class="bi bi-house-door"></i> <span class="text">Dashboard</span></a>
                <a href="admin_user.php"><i class="bi bi-people"></i> <span class="text">Users</span></a>
                <a href="admin_post.php"><i class="bi bi-chat-dots"></i><span class="text">Posts</span></a>
                <a href="admin_profiles.php"><i class="bi bi-person-badge"></i>
                    <span class="text">Profile</span></a>
                <a href="control.php" class="active"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
                <a href="review.php"><i class="bi bi-chat-square-text"></i> <span class="text">Review</span></a>
                <a href="admin_setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>
            </nav>
        </aside>

        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
                <h2>Control Admin</h2>
                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>

            <?php if ($controlError): ?>
                <div class="alert alert-danger"><?= e($controlError) ?></div>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Admin Name</th>
                            <th>Role</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$admins): ?>
                            <tr><td colspan="4" class="text-center">No admins found.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($admins as $row): $isSelf = ((int)$row['id'] === $loggedAdminId); ?>
                            <tr class="<?= $isSelf ? 'active' : '' ?>">
                                <td><?= (int)$row['id'] ?></td>
                                <td>
                                    <?= e($row['adminname']) ?>
                                    <?php if ($isSelf): ?>
                                        <span style="font-weight:bold; color:#facc15;">(You)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($row['role']) ?></td>
                                <td> <?php if ($loggedRole !== 'viewer' && ($loggedRole === 'superadmin' || $row['role'] !== 'superadmin')): ?>
                                        <form style="display:inline;" method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <input type="text" name="adminname" maxlength="100"
                                                value="<?= e($row['adminname']) ?>" required>
                                            <select name="role">
                                                <?php if ($loggedRole === 'superadmin'): ?>
                                                <option value="superadmin" <?= $row['role'] === 'superadmin' ? 'selected' : '' ?>>
                                                    Superadmin</option>
                                                <?php endif; ?>
                                                <option value="editor" <?= $row['role'] === 'editor' ? 'selected' : '' ?>>Editor
                                                </option>
                                                <option value="viewer" <?= $row['role'] === 'viewer' ? 'selected' : '' ?>>Viewer
                                                </option>
                                            </select>
                                            <button class="btn btn-success btn-sm" type="submit"
                                                name="update_admin">Update</button>
                                        </form>
                                        <?php if (!$isSelf): ?>
                                        <form style="display:inline;" method="post"
                                            onsubmit="return confirm('Delete this admin?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <button class="btn btn-danger btn-sm" type="submit" name="delete_admin" value="1">Delete</button>
                                        </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span>—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($loggedRole == 'superadmin'): ?>
                <h3>Add New Admin</h3>
                <form method="post" class="mb-3">
                    <?= csrf_field() ?>
                    <input type="text" name="adminname" placeholder="Admin Name" maxlength="100" required>
                    <input type="password" name="password" placeholder="Password (8+ chars, letters &amp; numbers)"
                        minlength="8" maxlength="72" autocomplete="new-password" required>
                    <select name="role">
                        <option value="superadmin">Superadmin</option>
                        <option value="editor">Editor</option>
                        <option value="viewer">Viewer</option>
                    </select>
                    <button type="submit" name="add_admin" class="btn btn-primary">Add Admin</button>
                </form>
            <?php endif; ?>

        </div> <!-- main -->

    </div> <!-- wrapper -->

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
            localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
        }

        // Load saved theme
        window.onload = function () {
            if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode');
        }

        // Show alert based on URL msg parameter
        window.addEventListener('DOMContentLoaded', () => {
            const params = new URLSearchParams(window.location.search);
            const msg = params.get('msg');
            if (msg === 'updated') {
                alert('Admin updated successfully!');
            } else if (msg === 'added') {
                alert('Admin added successfully!');
            } else if (msg === 'deleted') {
                alert('Admin deleted successfully!');
            } else if (msg === 'noaccess') {
                alert('You do not have access to perform this action!');
            }
            if (msg) history.replaceState(null, '', 'control.php');
        });

    </script>

</body>

</html>