<?php
require_once __DIR__ . '/includes/app.php';

// Ensure admin is logged in (any role may edit their OWN profile). admin_id/role are re-read from DB.
require_admin();
$admin_id = (int) $_SESSION['admin_id'];

csrf_protect_post();

$adminData = db_one('
    SELECT a.id, a.adminname, a.role, p.admin_id AS has_profile, p.email, p.full_name, p.bio, p.profile_pic
    FROM admins a
    LEFT JOIN admin_profiles p ON a.id = p.admin_id
    WHERE a.id = ?', [$admin_id]);

if (!$adminData) {
    logout_all();
    redirect('login.php');
}

$adminname = (string) $adminData['adminname'];
$role = (string) $adminData['role'];
$email = (string) ($adminData['email'] ?? '');
$full_name = (string) ($adminData['full_name'] ?? '');
$bio = (string) ($adminData['bio'] ?? '');
$profile_pic = (string) ($adminData['profile_pic'] ?? '');

$profileError = flash('profile_error');
$profileSuccess = flash('profile_success');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['saveProfile'])) {
    $newFullName = post_str('editName', 100);
    $newEmail = post_str('editEmail', 191);
    $newBio = post_str('editBio', 500);

    if ($newEmail !== '' && !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        flash('profile_error', 'Please enter a valid email address.');
        redirect('admin_profiles.php');
    }

    $newPic = $profile_pic;
    // Handle profile picture upload (images only, random name, MIME-checked by save_upload)
    if (
        isset($_FILES['profilePic']) && is_array($_FILES['profilePic'])
        && ($_FILES['profilePic']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ) {
        $up = save_upload($_FILES['profilePic'], 'admin', false);
        if (isset($up['error'])) {
            flash('profile_error', 'Profile picture: ' . $up['error']);
            redirect('admin_profiles.php');
        }
        $newPic = $up['path'];
    }

    if ($adminData['has_profile'] !== null) {
        db_query(
            'UPDATE admin_profiles SET full_name = ?, email = ?, bio = ?, profile_pic = ? WHERE admin_id = ?',
            [$newFullName, $newEmail, $newBio, $newPic, $admin_id]
        );
    } else {
        db_query(
            'INSERT INTO admin_profiles (admin_id, full_name, email, bio, profile_pic) VALUES (?, ?, ?, ?, ?)',
            [$admin_id, $newFullName, $newEmail, $newBio, $newPic]
        );
    }

    // Remove the previous avatar file once the new one is stored.
    if ($newPic !== $profile_pic) {
        delete_upload($profile_pic);
    }

    // NOTE: the login name (admins.adminname) is intentionally NOT changed here any more;
    // rename admins from the Control panel.
    flash('profile_success', 'Profile updated.');
    redirect('admin_profiles.php');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <?= csrf_meta() ?>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <script src="assets/js/jquery-3.7.1.min.js"></script>
    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
    <style>
        /* --- YOUR DASHBOARD CSS START --- */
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
                <a href="logout.php?token=<?= e(csrf_token()) ?>" class="logout"><i class="bi bi-box-arrow-right"></i>
                    <span class="text">Logout</span></a>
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
                <?php if ($profileError): ?>
                    <div class="alert alert-danger"><?= e($profileError) ?></div>
                <?php endif; ?>
                <?php if ($profileSuccess): ?>
                    <div class="alert alert-success"><?= e($profileSuccess) ?></div>
                <?php endif; ?>
                <div class="profile-header">
                    <img src="<?= e(avatar_url($profile_pic)) ?>" alt="Profile picture" class="profile-pic">
                    <h3><i class="bi bi-person-circle" style="font-size: 25px;"></i>
                        <?= e($full_name !== '' ? $full_name : $adminname) ?></h3>
                    <p><i class="bi bi-person"></i> Login name: <?= e($adminname) ?></p>
                    <p><i class="bi bi-shield-lock"></i> Role: <?= e($role) ?></p>
                    <p><i class="bi bi-envelope"></i> Email: <?= e($email !== '' ? $email : 'Not set') ?></p>
                    <?php if ($bio !== '')
                        echo "<p><strong>Bio:</strong> " . e($bio) . "</p>"; ?>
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
                            <?= csrf_field() ?>
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Profile</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="text" name="editName" class="form-control mb-2" maxlength="100"
                                    value="<?= e($full_name) ?>" placeholder="Full Name">
                                <input type="email" name="editEmail" class="form-control mb-2" maxlength="191"
                                    value="<?= e($email) ?>" placeholder="Email">
                                <textarea name="editBio" class="form-control mb-2" maxlength="500"
                                    placeholder="Bio"><?= e($bio) ?></textarea>
                                <input type="file" name="profilePic" accept="image/jpeg,image/png,image/gif,image/webp"
                                    class="form-control mb-2">
                                <div class="form-text mb-2">JPG, PNG, GIF or WEBP. Your login name is changed from the
                                    Control panel.</div>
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