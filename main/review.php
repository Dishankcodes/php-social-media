<?php
session_start();
include 'db_connect.php'; // Connect to database

// Check if admin is logged in
if (!isset($_SESSION['adminname'])) {
    header("Location: login.php");
    exit;
}

// Fetch all feedback from DB
$sql = "SELECT * FROM feedback ORDER BY created_at DESC";
$result = mysqli_query($conn, $sql);



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id = intval($_POST['id']);
    $sql = "DELETE FROM feedback WHERE id = $id";
    if (mysqli_query($conn, $sql)) {
        header("Location: review.php?msg=deleted");
    } else {
        header("Location: review.php?error=Unable to delete");
    }
    exit;
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Review</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap-icons.css">
     <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        @font-face {
            font-family: "bootstrap-icons";
            src: url("./bootstrap-icons.woff2") format("woff2"),
                url("./bootstrap-icons.woff") format("woff");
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
            margin-top: 20px;
        }

        th,
        td {
            padding: 10px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        th {
            background-color: #6d28d9;
            color: white;
        }

        .dropdown-menu {
            min-width: 120px;
            font-size: 14px;
        }

        .dropdown-item i {
            margin-right: 6px;
        }

        .table-responsive {
            overflow: visible !important;
        }

        /* Fix dropdown clipping inside table */
        table {
            position: relative;
            overflow: visible !important;
        }

        /* Ensure dropdown always appears on top */
        .dropdown {
            position: relative;
            z-index: 9999 !important;
        }

        /* Dropdown alignment */
        .dropdown-menu {
            min-width: 130px;
            font-size: 14px;
            padding: 5px 0;
            z-index: 99999 !important;
        }

        /* Adjust button alignment (3-dot icon) */
        .btn-light i.bi-three-dots-vertical {
            font-size: 18px;
            color: var(--text-color);
            opacity: 0.8;
        }

        .btn-light:hover i.bi-three-dots-vertical {
            opacity: 1;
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
                <a href="login.php" class="logout"><i class="bi bi-box-arrow-right"></i> <span
                        class="text">Logout</span></a>
                <a href="admin_dashboard.php"><i class="bi bi-house-door"></i> <span class="text">Dashboard</span></a>
                <a href="admin_user.php"><i class="bi bi-people"></i> <span class="text">Users</span></a>
                <a href="admin_post.php"><i class="bi bi-chat-dots"></i><span class="text">Posts</span></a>
                <a href="admin_profiles.php"><i class="bi bi-person-badge"></i>
                    <span class="text">Profile</span></a>
                <a href="control.php"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
                <a href="review.php" class="active"><i class="bi bi-chat-square-text"></i> <span
                        class="text">Review</span></a>
                <a href="admin_setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>
            </nav>
        </aside>

        <!-- Main Content -->
        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
                <h1>Reviews</h1>
                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>
            <div class="container">
                <h2>All Feedback</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Rating</th>
                            <th>Review</th>
                            <th>Submitted At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr style="position: relative;">
                                    <td><?= htmlspecialchars($row['full_name']) ?></td>
                                    <td><?= htmlspecialchars($row['email']) ?></td>
                                    <td><?= str_repeat('★', $row['rating']) . str_repeat('☆', 5 - $row['rating']) ?></td>
                                    <td><?= htmlspecialchars($row['review']) ?></td>
                                    <td style="position: relative; white-space: nowrap;">
                                        <?= $row['created_at'] ?>
                                        <div class="dropdown"
                                            style="display:inline-block; position: absolute; right: 10px; top: 50%; transform: translateY(-50%);">
                                            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown"
                                                aria-expanded="false" style="border:none; background:none; padding:0 5px;">
                                                <i class="bi bi-three-dots-vertical"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                <li>
                                                    <form method="POST" action="review.php"
                                                        onsubmit="return confirm('Delete this review?');">
                                                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                                        <button type="submit" class="dropdown-item text-danger">
                                                            <i class="bi bi-trash"></i> Delete
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>

                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center">No feedback yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>

                </table>
            </div>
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
    </script>

</body>

</html>