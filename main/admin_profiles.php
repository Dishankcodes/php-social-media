<?php
session_start();
include 'db_connect.php';

// Ensure admin is logged in
if (!isset($_SESSION['adminname'])) {
    header("Location: login.php");
    exit;
}

$adminname_session = mysqli_real_escape_string($conn, $_SESSION['adminname']);


$sql = "
    SELECT a.id, a.adminname, a.role, p.email, p.full_name, p.bio, p.profile_pic
    FROM admins a
    LEFT JOIN admin_profiles p ON a.id = p.admin_id
    WHERE a.adminname = '$adminname_session'
";

$result = mysqli_query($conn, $sql);
$adminData = mysqli_fetch_assoc($result);

if (!$adminData) {
    die("Admin not found.");
}

$admin_id   = $adminData['id'];
$adminname  = $adminData['adminname'];
$role       = $adminData['role'];
$email      = $adminData['email'];
$full_name  = $adminData['full_name'];
$bio        = $adminData['bio'];
$profile_pic = $adminData['profile_pic'];


if (isset($_POST['saveProfile'])) {

    $newFullName = mysqli_real_escape_string($conn, trim($_POST['editName']));
    $newEmail    = mysqli_real_escape_string($conn, trim($_POST['editEmail']));
    $newBio      = mysqli_real_escape_string($conn, $_POST['editBio']);

    // Handle profile picture upload
    if (isset($_FILES['profilePic']) && $_FILES['profilePic']['error'] === 0) {

        $ext = pathinfo($_FILES['profilePic']['name'], PATHINFO_EXTENSION);

        if (!is_dir('uploads')) {
            mkdir('uploads', 0755);
        }

        $filename = "uploads/admin_" . $admin_id . "." . $ext;
        move_uploaded_file($_FILES['profilePic']['tmp_name'], $filename);

        $profile_pic = $filename; // override existing
    }
$checkRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM admin_profiles WHERE admin_id=$admin_id");
$count = mysqli_fetch_assoc($checkRes)['cnt'];

if ($count > 0) {

    mysqli_query($conn, "
        UPDATE admin_profiles 
        SET full_name='$newFullName',
            email='$newEmail',
            bio='$newBio',
            profile_pic='$profile_pic'
        WHERE admin_id=$admin_id
    ");

} else {

    mysqli_query($conn, "
        INSERT INTO admin_profiles (admin_id, full_name, email, bio, profile_pic)
        VALUES ($admin_id, '$newFullName', '$newEmail', '$newBio', '$profile_pic')
    ");
}

mysqli_query($conn, "
    UPDATE admins SET adminname='$newEmail'
    WHERE id=$admin_id
");

$_SESSION['adminname'] = $newEmail;

header("Location: admin_profiles.php");
exit;
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
     <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
    <style>
        /* --- YOUR DASHBOARD CSS START --- */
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

        /* Profile CSS */
        .profile-header {
            text-align: center;
            padding: 2rem 1rem;
            background: #5b21b6;
            color: white;
            border-radius: 0 0 20px 20px;
        }

        .profile-pic {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid white;
            object-fit: cover;
            margin-bottom: 10px;
        }
    </style>
</head>

<body>

    <div class="wrapper">
        <aside class="sidebar" id="sidebar">
            <div class="logo">Admin Panel</div>
            <nav class="menu">
                <a href="login.php" class="logout"><i class="bi bi-box-arrow-right"></i> <span
                        class="text">Logout</span></a>
                <a href="admin_dashboard.php"><i class="bi bi-house-door"></i> <span class="text">Dashboard</span></a>
                <a href="admin_user.php"><i class="bi bi-people"></i> <span class="text">Users</span></a>
                <a href="admin_post.php"><i class="bi bi-chat-dots"></i><span class="text">Posts</span></a>
                <a href="admin_profiles.php" class="active"><i class="bi bi-person-badge"></i>
                    <span class="text">Profile</span></a>
                <a href="control.php"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
                <a href="review.php"><i class="bi bi-chat-square-text"></i> <span class="text">Review</span></a>
                <a href="admin_setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>
            </nav>
        </aside>

        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
                <h1>Admin Profile</h1>
                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>

            <div class="container mt-4">
                <div class="profile-header">
                    <img src="<?= htmlspecialchars($profile_pic ?: 'https://via.placeholder.com/120') ?>"
                        class="profile-pic">
                    <h3><i class="bi bi-person-circle" style="font-size: 25px;"></i> <?= htmlspecialchars($full_name) ?></h3>
                    <p><i class="bi bi-shield-lock"></i> Role: <?= htmlspecialchars($role) ?></p>
                    <p><i class="bi bi-envelope"></i> Email: <?= htmlspecialchars($email ?: $adminname) ?></p>
                    <?php if (!empty($bio))
                        echo "<p><strong>Bio:</strong> " . htmlspecialchars($bio) . "</p>"; ?>
                    <button class="btn btn-light btn-sm mt-2" data-bs-toggle="modal" data-bs-target="#editProfileModal">
                        <i class="bi bi-pencil-square"></i> Edit Profile
                    </button>
                </div>
            </div>

            <!-- Edit Profile Modal -->
            <div class="modal fade" id="editProfileModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="post" enctype="multipart/form-data">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Profile</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="text" name="editName" class="form-control mb-2"
                                    value="<?= htmlspecialchars($full_name) ?>" placeholder="Full Name">
                                <input type="email" name="editEmail" class="form-control mb-2"
                                    value="<?= htmlspecialchars($email ?: $adminname) ?>" placeholder="Email">
                                <textarea name="editBio" class="form-control mb-2"
                                    placeholder="Bio"><?= htmlspecialchars($bio) ?></textarea>
                                <input type="file" name="profilePic" accept="image/*" class="form-control mb-2">
                                <button type="submit" name="saveProfile" class="btn btn-primary">Save</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('collapsed');
            document.getElementById('main').classList.toggle('collapsed');
        }
        function toggleDarkMode() {
            document.body.classList.toggle('dark-mode');
            localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
        }
        window.onload = function () {
            if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode');
        }
    </script>

</body>

</html>