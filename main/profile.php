<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$logged_user_id = $_SESSION['user_id'];
$logged_user_email = $_SESSION['email'];


// Logged-in user email
$email = mysqli_real_escape_string($conn, $_SESSION['email']);

$sql = "
    SELECT u.id, u.first_name, u.last_name, u.email, u.status,
           up.bio, up.profile_pic
    FROM users u
    LEFT JOIN user_profiles up ON u.id = up.user_id
    WHERE u.email = '$email'
";

$userData = mysqli_fetch_assoc(mysqli_query($conn, $sql));

if (!$userData) {
    die("User not found.");
}

$user_id    = $userData['id'];
$first_name = $userData['first_name'];
$last_name  = $userData['last_name'];
$email      = $userData['email'];
$status     = $userData['status'];
$bio        = $userData['bio'];
$profile_pic = $userData['profile_pic'];

if ($status === 'blocked') {
    session_destroy();
    echo "<script>
            alert('Your account has been blocked by the admin.');
            window.location.href='login.php';
          </script>";
    exit;
}

$suspended = ($status === 'suspended');

if (isset($_POST['saveProfile'])) {

    if ($suspended) {
        echo "<script>
                alert('You cannot edit your profile while suspended.');
                window.location.href='profile.php';
              </script>";
        exit;
    }

    $fullName = mysqli_real_escape_string($conn, trim($_POST['editName']));
    $newBio   = mysqli_real_escape_string($conn, $_POST['editBio']);

    // Split full name
    $nameParts = explode(' ', $fullName, 2);
    $newFirstName = $nameParts[0];
    $newLastName  = isset($nameParts[1]) ? $nameParts[1] : '';

    // Handle profile picture
    if (isset($_FILES['profilePic']) && $_FILES['profilePic']['error'] === 0) {
        $ext = pathinfo($_FILES['profilePic']['name'], PATHINFO_EXTENSION);
        if (!is_dir('uploads')) mkdir('uploads', 0755);

        $filename = 'uploads/profile_' . $user_id . '.' . $ext;
        move_uploaded_file($_FILES['profilePic']['tmp_name'], $filename);

        $profile_pic = $filename;
    }

    mysqli_query($conn, "
        UPDATE users 
        SET first_name='$newFirstName', last_name='$newLastName'
        WHERE id=$user_id
    ");

    $countRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM user_profiles WHERE user_id=$user_id");
    $count    = mysqli_fetch_assoc($countRes)['cnt'];

    if ($count > 0) {
        mysqli_query($conn, "
            UPDATE user_profiles
            SET bio='$newBio', profile_pic='$profile_pic'
            WHERE user_id=$user_id
        ");
    } else {
        mysqli_query($conn, "
            INSERT INTO user_profiles (user_id, bio, profile_pic)
            VALUES ($user_id, '$newBio', '$profile_pic')
        ");
    }

    header("Location: profile.php");
    exit;
}

$followers_count = mysqli_fetch_assoc(
    mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM followers WHERE following_id=$user_id")
)['cnt'];

$following_count = mysqli_fetch_assoc(
    mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM followers WHERE follower_id=$user_id")
)['cnt'];

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile</title>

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

        body {
            margin: 0;
            font-family: 'Segoe UI', sans-serif;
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

        .profile-header {
            text-align: center;
            padding: 2rem 1rem;
            background: #5b21b6;
            border-radius: 0 0 20px 20px;
            color: white;
        }

        .profile-pic {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid white;
            object-fit: cover;
            margin-bottom: 10px;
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
    </style>
</head>
<body>

<?php if($suspended): ?>
<script>
    alert('Your account is currently suspended. You can only view content.');
</script>
<?php endif; ?>

    <div class="wrapper">

        <aside class="sidebar" id="sidebar">
            <div class="logo">
                <p>SocialFlow</p>
            </div>
            <nav class="menu">

                <a href="login.php" style="color:red;">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="text">Logout</span> </a>

                <a href="feed.php">
                    <i class="bi bi-houses" aria-hidden="true"></i><span class="text">Feed</span></a>

                <a href="post.php">
                    <i class="bi bi-plus-circle" aria-hidden="true"></i><span class="text">Posts</span></a>

                <a href="messages.php">
                    <i class="bi bi-chat" aria-hidden="true"></i><span class="text">Messages</span></a>

                <a href="search.php">
                    <i class="bi bi-search" aria-hidden="true"></i><span class="text">Search</span> </a>

                <a href="profile.php" class="active">
                    <i class="bi bi-person-circle" aria-hidden="true"></i><span class="text">Profile</span>
                </a>

                <a href="setting.php">
                    <i class="bi bi-gear" aria-hidden="true"></i><span class="text">Settings</span>
                </a>
                <a href="feedback.php" class="feedback-link">
                    <i class="bi bi-chat-square-text" aria-hidden="true"></i> <span class="text">Feedback</span>
                </a>

            </nav>
        </aside>

        <!-- Main Content -->
        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
                <h1></h1>
                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>

        <div class="container mt-4">
            <div class="profile-header">
                <img src="<?= $profile_pic ?: 'https://via.placeholder.com/120' ?>" class="profile-pic" id="profileImg">
                <h3><?= htmlspecialchars($first_name . ' ' . $last_name) ?></h3>
                <p><?= htmlspecialchars($bio ?: "Add your bio here") ?></p>
                <div class="d-flex justify-content-center gap-4 mt-2">
                    <div style="cursor:pointer" onclick="showList('followers')">
                        <b><?= $followers_count ?></b><br>Followers
                    </div>
                    <div style="cursor:pointer" onclick="showList('following')">
                        <b><?= $following_count ?></b><br>Following
                    </div>
                </div>
                <button class="btn btn-light btn-sm mt-2" data-bs-toggle="modal" data-bs-target="#editProfileModal" 
                        <?= $suspended ? 'disabled title="Your account is suspended"' : '' ?>>
                    <i class="bi bi-pencil-square"></i> Edit Profile
                </button>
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
                                       value="<?= htmlspecialchars($first_name . ' ' . $last_name) ?>"
                                       <?= $suspended ? 'disabled' : '' ?>>
                                <textarea name="editBio" class="form-control mb-2" <?= $suspended ? 'disabled' : '' ?>><?= htmlspecialchars($bio) ?></textarea>
                                <input type="file" name="profilePic" accept="image/*" class="form-control mb-2" <?= $suspended ? 'disabled' : '' ?>>
                                <button type="submit" name="saveProfile" class="btn btn-primary" <?= $suspended ? 'disabled' : '' ?>>Save</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Followers/Following List Modal -->
            <div class="modal fade" id="listModal" tabindex="-1">
                <div class="modal-dialog modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="listModalTitle"></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="listModalBody"></div>
                    </div>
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
    localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
}

// Load saved theme
window.onload = function() {
    if (localStorage.getItem('theme') === 'dark') {
        document.body.classList.add('dark-mode');
    }
}
</script>

</body>
</html>
