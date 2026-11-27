<?php
require_once __DIR__ . '/includes/app.php';

$user_id = require_login();
csrf_protect_post();

// ---------------------------------------------------------------- AJAX: followers / following list
if (isset($_GET['ajax'])) {
    $type = $_GET['ajax'];
    if ($type === 'followers') {
        $rows = db_all(
            "SELECT u.id, u.first_name, u.last_name, up.profile_pic
               FROM followers f
               JOIN users u ON u.id = f.follower_id
               LEFT JOIN user_profiles up ON up.user_id = u.id
              WHERE f.following_id = ?
                AND (u.status IS NULL OR u.status NOT IN ('blocked','suspended','banned','deleted'))
              ORDER BY u.first_name, u.last_name
              LIMIT 500",
            [$user_id]
        );
    } elseif ($type === 'following') {
        $rows = db_all(
            "SELECT u.id, u.first_name, u.last_name, up.profile_pic
               FROM followers f
               JOIN users u ON u.id = f.following_id
               LEFT JOIN user_profiles up ON up.user_id = u.id
              WHERE f.follower_id = ?
                AND (u.status IS NULL OR u.status NOT IN ('blocked','suspended','banned','deleted'))
              ORDER BY u.first_name, u.last_name
              LIMIT 500",
            [$user_id]
        );
    } else {
        json_response(['success' => false, 'error' => 'Unknown list'], 400);
    }
    $users = [];
    foreach ($rows as $r) {
        $users[] = [
            'id'          => (int)$r['id'],
            'first_name'  => (string)$r['first_name'],
            'last_name'   => (string)($r['last_name'] ?? ''),
            'profile_pic' => avatar_url($r['profile_pic'] ?? null),
        ];
    }
    json_response(['success' => true, 'users' => $users]);
}

// ---------------------------------------------------------------- load current user (by id, not email)
$userData = db_one(
    "SELECT u.id, u.first_name, u.last_name, u.email, u.status,
            up.bio, up.profile_pic, up.user_id AS profile_row
       FROM users u
       LEFT JOIN user_profiles up ON u.id = up.user_id
      WHERE u.id = ?
      LIMIT 1",
    [$user_id]
);

if (!$userData) {
    logout_all();
    redirect('login.php');
}

$first_name  = (string)$userData['first_name'];
$last_name   = (string)($userData['last_name'] ?? '');
$status      = (string)$userData['status'];
$bio         = (string)($userData['bio'] ?? '');
$profile_pic = $userData['profile_pic'] ?? null;
$has_profile_row = $userData['profile_row'] !== null;

$suspended = ($status === 'suspended');

// ---------------------------------------------------------------- save profile
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['saveProfile'])) {

    if ($suspended) {
        flash('error', 'You cannot edit your profile while your account is suspended.');
        redirect('profile.php');
    }

    $fullName = post_str('editName', 100);
    $newBio   = post_str('editBio', 500);

    if ($fullName === '') {
        flash('error', 'Name cannot be empty.');
        redirect('profile.php');
    }

    $nameParts    = preg_split('/\s+/u', $fullName, 2);
    $newFirstName = mb_substr($nameParts[0], 0, 50);
    $newLastName  = isset($nameParts[1]) ? mb_substr($nameParts[1], 0, 50) : '';

    $newPic = $profile_pic;
    if (isset($_FILES['profilePic']) && is_array($_FILES['profilePic'])
        && ($_FILES['profilePic']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = save_upload($_FILES['profilePic'], 'profile', false);
        if (isset($up['error'])) {
            flash('error', 'Profile picture: ' . $up['error']);
            redirect('profile.php');
        }
        $newPic = $up['path'];
    }

    try {
        db_query("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?", [$newFirstName, $newLastName, $user_id]);

        if ($has_profile_row) {
            db_query("UPDATE user_profiles SET bio = ?, profile_pic = ? WHERE user_id = ?", [$newBio, $newPic, $user_id]);
        } else {
            db_query("INSERT INTO user_profiles (user_id, bio, profile_pic) VALUES (?, ?, ?)", [$user_id, $newBio, $newPic]);
        }
    } catch (Throwable $ex) {
        // Don't leave an orphaned upload behind if the DB write failed.
        if ($newPic !== $profile_pic) {
            delete_upload($newPic);
        }
        throw $ex;
    }

    // Remove the old picture file once the new one is saved.
    if ($newPic !== $profile_pic && $profile_pic) {
        delete_upload($profile_pic);
    }

    $_SESSION['username'] = trim($newFirstName . ' ' . $newLastName);
    flash('success', 'Profile updated.');
    redirect('profile.php');
}

// Any other POST is not a known action.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (is_ajax_request()) json_response(['success' => false, 'error' => 'Unknown action.'], 400);
    redirect('profile.php');
}

$followers_count = (int)(db_one("SELECT COUNT(*) AS cnt FROM followers WHERE following_id = ?", [$user_id])['cnt'] ?? 0);
$following_count = (int)(db_one("SELECT COUNT(*) AS cnt FROM followers WHERE follower_id = ?", [$user_id])['cnt'] ?? 0);

$flash_success = flash('success');
$flash_error   = flash('error');

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile</title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<?= csrf_meta() ?>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <script src="assets/js/jquery-3.7.1.min.js"></script>
    <script src="assets/js/bootstrap.bundle.min.js"></script>
<?= csrf_script() ?>
    <style>
        .list-user { display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid var(--sidebar-border); }
        .list-user img { width:40px; height:40px; border-radius:50%; object-fit:cover; }
        .list-user .name { flex:1; }
        body.dark-mode .modal-content { background:#111827; color:#f9fafb; }
        @font-face {
            font-family: "bootstrap-icons";
            src: url("assets/fonts/bootstrap-icons.woff2") format("woff2"),
                url("assets/fonts/bootstrap-icons.woff") format("woff");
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


    <div class="wrapper">

        <aside class="sidebar" id="sidebar">
            <div class="logo">
                <p>SocialFlow</p>
            </div>
            <nav class="menu">

                <a href="logout.php?token=<?= e(csrf_token()) ?>" style="color:red;">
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
            <?php if ($flash_success): ?>
                <div class="alert alert-success py-2 text-center"><?= e($flash_success) ?></div>
            <?php endif; ?>
            <?php if ($flash_error): ?>
                <div class="alert alert-danger py-2 text-center"><?= e($flash_error) ?></div>
            <?php endif; ?>
            <?php if ($suspended): ?>
                <div class="alert alert-warning py-2 text-center">Your account is currently suspended. You can only view content.</div>
            <?php endif; ?>
            <div class="profile-header">
                <img src="<?= e(avatar_url($profile_pic)) ?>" class="profile-pic" id="profileImg" alt="Profile picture">
                <h3><?= e(trim($first_name . ' ' . $last_name)) ?></h3>
                <p><?= e($bio !== '' ? $bio : 'Add your bio here') ?></p>
                <div class="d-flex justify-content-center gap-4 mt-2">
                    <div style="cursor:pointer" role="button" tabindex="0" onclick="showList('followers')">
                        <b><?= (int)$followers_count ?></b><br>Followers
                    </div>
                    <div style="cursor:pointer" role="button" tabindex="0" onclick="showList('following')">
                        <b><?= (int)$following_count ?></b><br>Following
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
                            <?= csrf_field() ?>
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Profile</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <label class="form-label" for="editName">Full name</label>
                                <input type="text" id="editName" name="editName" class="form-control mb-2" required maxlength="100"
                                       value="<?= e(trim($first_name . ' ' . $last_name)) ?>"
                                       <?= $suspended ? 'disabled' : '' ?>>
                                <label class="form-label" for="editBio">Bio</label>
                                <textarea id="editBio" name="editBio" class="form-control mb-2" maxlength="500" <?= $suspended ? 'disabled' : '' ?>><?= e($bio) ?></textarea>
                                <label class="form-label" for="profilePic">Profile picture (JPG, PNG, GIF or WEBP, max <?= (int)round(UPLOAD_MAX_BYTES / 1048576) ?> MB)</label>
                                <input type="file" id="profilePic" name="profilePic" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control mb-2" <?= $suspended ? 'disabled' : '' ?>>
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
    try {
        localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
    } catch (e) {}
}

// Load saved theme
window.onload = function() {
    try {
        if (localStorage.getItem('theme') === 'dark') {
            document.body.classList.add('dark-mode');
        }
    } catch (e) {}
}

// Followers / following list
function showList(type) {
    const modalEl = document.getElementById('listModal');
    const title = document.getElementById('listModalTitle');
    const body = document.getElementById('listModalBody');
    title.textContent = type === 'followers' ? 'Followers' : 'Following';
    body.textContent = 'Loading...';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch('profile.php?ajax=' + encodeURIComponent(type), { headers: { 'Accept': 'application/json' } })
        .then(res => {
            const ct = res.headers.get('content-type') || '';
            if (!res.ok || ct.indexOf('application/json') === -1) throw new Error('bad response');
            return res.json();
        })
        .then(data => {
            body.textContent = '';
            if (!data.success || !data.users.length) {
                const p = document.createElement('p');
                p.className = 'text-muted mb-0';
                p.textContent = type === 'followers' ? 'No followers yet.' : 'You are not following anyone yet.';
                body.appendChild(p);
                return;
            }
            data.users.forEach(u => {
                const row = document.createElement('div');
                row.className = 'list-user';
                const img = document.createElement('img');
                img.src = u.profile_pic;
                img.alt = '';
                const name = document.createElement('div');
                name.className = 'name';
                name.textContent = (u.first_name + ' ' + (u.last_name || '')).trim();
                const msg = document.createElement('a');
                msg.className = 'btn btn-sm btn-outline-primary';
                msg.href = 'messages.php?user=' + encodeURIComponent(u.id);
                msg.textContent = 'Message';
                row.append(img, name, msg);
                body.appendChild(row);
            });
        })
        .catch(() => { body.textContent = 'Could not load the list. Please try again.'; });
}
</script>

</body>
</html>
