<?php
session_start();
include 'db_connect.php';

// --- Restrict page to logged-in admins ---
if (!isset($_SESSION['role']) || !isset($_SESSION['adminname'])) {
    header("Location: login.php");
    exit();
}

$loggedRole = $_SESSION['role']; // Role of the currently logged-in admin
$loggedAdmin = $_SESSION['adminname']; // Name of the currently logged-in admin

// --- Add new admin (Superadmin only) ---
if (isset($_POST['add_admin'])) {
    if ($loggedRole == 'superadmin') {
        $name = trim($_POST['adminname']);
        $password = trim($_POST['password']);
        $role = $_POST['role'];

        $stmt = $conn->prepare("INSERT INTO admins (adminname, password, role) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $password, $role);
        $stmt->execute();
        $stmt->close();

        header("Location: control.php");
        exit();
    } else {
        header("Location: control.php?msg=noaccess");
        exit();
    }
}

// --- Update admin (Superadmin can update all, Editor can update non-superadmins) ---
if (isset($_POST['update_admin'])) {
    $id = $_POST['id'];
    $name = trim($_POST['adminname']);
    $role = $_POST['role'];

    $res = $conn->query("SELECT role FROM admins WHERE id=$id");
    $row = $res->fetch_assoc();
    $targetRole = $row['role'];

    if ($loggedRole == 'superadmin' || ($loggedRole == 'editor' && $targetRole != 'superadmin')) {
        $stmt = $conn->prepare("UPDATE admins SET adminname=?, role=? WHERE id=?");
        $stmt->bind_param("ssi", $name, $role, $id);
        $stmt->execute();
        $stmt->close();

        header("Location: control.php?msg=updated");
        exit();
    } else {
        header("Location: control.php?msg=noaccess");
        exit();
    }
}

// --- Delete admin (Superadmin can delete all, Editor cannot delete superadmins) ---
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $res = $conn->query("SELECT role FROM admins WHERE id=$id");
    $row = $res->fetch_assoc();
    $targetRole = $row['role'];

    if ($loggedRole == 'superadmin' || ($loggedRole == 'editor' && $targetRole != 'superadmin')) {
        $conn->query("DELETE FROM admins WHERE id=$id");
        header("Location: control.php?msg=deleted");
        exit();
    } else {
        header("Location: control.php?msg=noaccess");
        exit();
    }
}

// --- Fetch admins list ---
$result = $conn->query("SELECT * FROM admins ORDER BY id ASC");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Setting</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
     <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
    <style>
        @font-face {
            font-family: "bootstrap-icons";
            src: url("./bootstrap-icons.woff2") format("woff2"),
                url("./bootstrap-icons.woff") format("woff");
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
                <a href="login.php" class="logout"><i class="bi bi-box-arrow-right"></i> <span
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
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr
                                class="<?= (trim(strtolower($row['adminname'])) === trim(strtolower($loggedAdmin))) ? 'active' : '' ?>">
                                <td><?= $row['id'] ?></td>
                                <td>
                                    <?= htmlspecialchars($row['adminname']) ?>
                                    <?php if (trim(strtolower($row['adminname'])) === trim(strtolower($loggedAdmin))): ?>
                                        <span style="font-weight:bold; color:#facc15;">(You)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['role'] ?></td>
                                <td> <?php if ($loggedRole != 'viewer' && ($loggedRole == 'superadmin' || $row['role'] != 'superadmin')): ?>
                                        <form style="display:inline;" method="post">
                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                            <input type="text" name="adminname"
                                                value="<?= htmlspecialchars($row['adminname']) ?>" required>
                                            <select name="role">
                                                <option value="superadmin" <?= $row['role'] == 'superadmin' ? 'selected' : '' ?>>
                                                    Superadmin</option>
                                                <option value="editor" <?= $row['role'] == 'editor' ? 'selected' : '' ?>>Editor
                                                </option>
                                                <option value="viewer" <?= $row['role'] == 'viewer' ? 'selected' : '' ?>>Viewer
                                                </option>
                                            </select>
                                            <button class="btn btn-success btn-sm" type="submit"
                                                name="update_admin">Update</button>
                                        </form>
                                        <a href="control.php?delete=<?= $row['id'] ?>"
                                            onclick="return confirm('Delete this admin?')">
                                            <button class="btn btn-danger btn-sm">Delete</button>
                                        </a>
                                    <?php else: ?>
                                        <span>—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($loggedRole == 'superadmin'): ?>
                <h3>Add New Admin</h3>
                <form method="post" class="mb-3">
                    <input type="text" name="adminname" placeholder="Admin Name" required>
                    <input type="text" name="password" placeholder="Password" required>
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
        });

    </script>

</body>

</html>