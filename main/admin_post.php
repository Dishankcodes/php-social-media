<?php
require_once __DIR__ . '/app.php';

// --- Restrict page to logged-in admins only (any role can view) ---
$loggedRole  = require_admin(['superadmin', 'editor', 'viewer']);
$loggedAdmin = $_SESSION['adminname'];
$canModerate = in_array($loggedRole, ['editor', 'superadmin'], true);

/** Split legacy "text||MEDIA||uploads/file" content; media only accepted when it is a local upload. */
function admin_post_split(?string $content): array
{
    $parts = explode('||MEDIA||', (string)$content, 2);
    $media = trim($parts[1] ?? '');
    // Only real uploaded media files (never uploads/index.html or other non-media files).
    if (!preg_match('~^uploads/[A-Za-z0-9_-]+\.(jpe?g|png|gif|webp|mp4|webm|ogg|ogv|mp3|wav|m4a|oga)$~i', $media)) {
        $media = '';
    }
    return [$parts[0], $media];
}

// --- Handle post status or delete actions (POST + CSRF, editor/superadmin only) ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    if (!$canModerate) {
        flash('admin_post', 'Your role is read-only: you cannot change or delete posts.');
        redirect('admin_post.php?page=' . max(1, post_int('page', 1)));
    }

    $post_id = post_int('id');
    $action  = post_str('action', 20);
    $page    = max(1, post_int('page', 1));

    if ($post_id <= 0 || !in_array($action, ['delete', 'publish', 'draft'], true)) {
        flash('admin_post', 'Invalid request.');
        redirect('admin_post.php?page=' . $page);
    }

    $post = db_one('SELECT id, content FROM posts WHERE id = ?', [$post_id]);
    if (!$post) {
        flash('admin_post', 'Post not found (it may already have been deleted).');
        redirect('admin_post.php?page=' . $page);
    }

    try {
        if ($action === 'delete') {
            [, $mediaPath] = admin_post_split($post['content']);
            $conn->begin_transaction();
            db_query('DELETE FROM post_likes WHERE post_id = ?', [$post_id]);
            db_query('DELETE FROM post_comments WHERE post_id = ?', [$post_id]);
            try {
                db_query('DELETE FROM notifications WHERE post_id = ?', [$post_id]);
            } catch (mysqli_sql_exception $e) {
                // notifications table/column may not exist on older installs; not fatal.
                error_log('[SocialFlow] admin_post notifications cleanup skipped: ' . $e->getMessage());
            }
            $stmt = db_query('DELETE FROM posts WHERE id = ?', [$post_id]);
            $deleted = $stmt instanceof mysqli_stmt ? $stmt->affected_rows : 0;
            $conn->commit();
            if ($deleted > 0) {
                if ($mediaPath !== '') {
                    delete_upload($mediaPath);
                }
                flash('admin_post', 'Post deleted successfully.');
            } else {
                flash('admin_post', 'Post could not be deleted.');
            }
        } else {
            $newStatus = $action === 'publish' ? 'published' : 'draft';
            db_query('UPDATE posts SET status = ? WHERE id = ?', [$newStatus, $post_id]);
            flash('admin_post', $action === 'publish' ? 'Post published.' : 'Post moved to draft.');
        }
    } catch (mysqli_sql_exception $e) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
        error_log('[SocialFlow] admin_post action failed: ' . $e->getMessage());
        flash('admin_post', 'Action failed. Please try again.');
    }
    redirect('admin_post.php?page=' . $page);
}

$msg = flash('admin_post');

// --- Fetch posts with user info (paginated; LEFT JOIN so posts of deleted users still appear) ---
$perPage    = 30;
$totalPosts = (int)(db_one('SELECT COUNT(*) AS c FROM posts')['c'] ?? 0);
$totalPages = max(1, (int)ceil($totalPosts / $perPage));
$page       = min(max(1, get_int('page', 1)), $totalPages);
$offset     = ($page - 1) * $perPage;

$posts = db_all("
SELECT p.id, p.content, p.status, p.created_at, u.first_name, u.last_name,
       (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) AS like_count,
       (SELECT COUNT(*) FROM post_comments WHERE post_id = p.id) AS comment_count
FROM posts p
LEFT JOIN users u ON p.user_id = u.id
ORDER BY p.created_at DESC, p.id DESC
LIMIT ? OFFSET ?
", [$perPage, $offset]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Posts</title>
    <?= csrf_meta() ?>
    <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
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
            --card-bg: #ffffff;
            --input-bg: #ffffff;
            --input-border: #d1d5db;

        }

        /* Dark mode variables */
        body.dark-mode {
            --bg-color: #1f2937;
            --text-color: #f9fafb;
            --sidebar-bg: #111827;
            --sidebar-text: #e5e7eb;
            --sidebar-border: #374151;
            --hover-bg: #374151;
            --card-bg: #1e293b;
            --input-bg: #273449;
            --input-border: #475569;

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

        /* ---------- Search Bar ---------- */
        .search-bar {
            max-width: 400px;
            margin: 0 auto 20px;
        }

        #searchUser {
            background-color: var(--input-bg);
            color: var(--text-color);
            border: 1px solid var(--input-border);
            border-radius: 20px;
            padding: 10px 15px;
            transition: border 0.2s, box-shadow 0.2s;
        }

        #searchUser:focus {
            border-color: #7c3aed;
            box-shadow: 0 0 5px rgba(124, 58, 237, 0.4);
            outline: none;
        }

        /* ---------- Post Card Styling ---------- */
        .post-card {
            background-color: var(--card-bg);
            border-radius: 12px;
            box-shadow: 0 3px 6px rgba(0, 0, 0, 0.1);
            padding: 20px;
            margin: 20px auto;
            max-width: 720px;
            transition: background-color 0.3s, color 0.3s;
        }

        body.dark-mode .post-card {
            box-shadow: 0 2px 8px rgba(255, 255, 255, 0.05);
        }

        .post-media {
            width: 100%;
            border-radius: 10px;
            margin-top: 10px;
            max-height: 400px;
            object-fit: cover;
        }

        .admin-badge {
            background-color: #6d28d9;
            color: white;
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 13px;
        }

        .action-btns a {
            margin-right: 6px;
            font-weight: 500;
        }

        .post-card h5 {
            font-weight: 600;
        }

        .post-card p {
            font-size: 15px;
            line-height: 1.6;
        }

        .search-bar {
            max-width: 400px;
            margin: 0 auto 25px;
            position: relative;
        }

        .search-bar::before {
            content: "\F52A";
            /* Bootstrap icon: bi-search */
            font-family: "bootstrap-icons";
            position: absolute;
            top: 50%;
            left: 15px;
            transform: translateY(-50%);
            color: var(--sidebar-text);
            font-size: 1.1rem;
            pointer-events: none;
        }

        #searchUser {
            width: 100%;
            border-radius: 30px;
            padding: 10px 15px 10px 40px;
            /* extra left padding for icon */
            border: 1px solid var(--sidebar-border);
            background-color: var(--sidebar-bg);
            color: var(--text-color);
            font-size: 15px;
            transition: all 0.25s ease;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        #searchUser:focus {
            border-color: #6d28d9;
            box-shadow: 0 0 6px rgba(109, 40, 217, 0.4);
            outline: none;
        }

        /* --- Dark Mode Fix --- */
        body.dark-mode #searchUser {
            background-color: #1f2937;
            border: 1px solid #4b5563;
            color: #f9fafb;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.4);
        }

        body.dark-mode .search-bar::before {
            color: #d1d5db;
        }

        body.dark-mode #searchUser:focus {
            border-color: #8b5cf6;
            box-shadow: 0 0 6px rgba(139, 92, 246, 0.5);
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
                <a href="logout.php?token=<?= e(csrf_token()) ?>" class="logout"><i class="bi bi-box-arrow-right"></i> <span
                        class="text">Logout</span></a>
                <a href="admin_dashboard.php"><i class="bi bi-house-door"></i> <span class="text">Dashboard</span></a>
                <a href="admin_user.php"><i class="bi bi-people"></i> <span class="text">Users</span></a>
                <a href="admin_post.php" class="active"><i class="bi bi-chat-dots"></i><span
                        class="text">Posts</span></a>
                <a href="admin_profiles.php"><i class="bi bi-person-badge"></i>
                    <span class="text">Profile</span></a>
                <a href="control.php"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
                <a href="review.php"><i class="bi bi-chat-square-text"></i> <span class="text">Review</span></a>
                <a href="admin_setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>
            </nav>
        </aside>

        <!-- Main Content -->
        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
                <h2 class="text-center mb-4"> Manage User Posts</h2>
                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>
            <div class="search-bar mb-3">
                <input type="text" id="searchUser" placeholder=" Search by user name...">
            </div>
            <div class="container py-4">

                <?php if ($msg): ?>
                    <div class="alert alert-info alert-dismissible fade show mx-auto" style="max-width:720px" role="alert">
                        <?= e($msg) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (!$canModerate): ?>
                    <p class="text-center text-muted small">You have read-only (viewer) access.</p>
                <?php endif; ?>

                <?php if (!$posts): ?>
                    <p class="text-center text-muted">No posts yet.</p>
                <?php endif; ?>

                <?php foreach ($posts as $post):
                    [$postText, $mediaPath] = admin_post_split($post['content']);
                    $authorName = trim(($post['first_name'] ?? '') . ' ' . ($post['last_name'] ?? ''));
                    if ($authorName === '') {
                        $authorName = '(deleted user)';
                    }
                    $isPublished = ($post['status'] ?? '') === 'published';
                ?>
                    <div class="post-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5><?= e($authorName) ?></h5>
                            <?php if (!empty($post['created_at'])): ?>
                                <small class="text-muted"><?php $postTs = strtotime((string)$post['created_at']); ?>
                                <?= $postTs ? e(date('M d, Y h:i A', $postTs)) : '-' ?></small>
                            <?php endif; ?>
                        </div>
                        <p class="mt-2"><?= nl2br(e($postText)) ?></p>

                        <?php
                        if ($mediaPath !== ''):
                            $ext = strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)): ?>
                                <img src="<?= e($mediaPath) ?>" class="post-media" alt="Post media" loading="lazy">
                            <?php elseif (in_array($ext, ['mp4', 'webm', 'ogg', 'ogv'], true)): ?>
                                <video class="post-media" controls preload="metadata">
                                    <source src="<?= e($mediaPath) ?>" type="video/<?= e($ext === 'ogv' ? 'ogg' : $ext) ?>">
                                </video>
                            <?php elseif (in_array($ext, ['mp3', 'wav', 'm4a', 'oga'], true)): ?>
                                <audio controls class="w-100" preload="none">
                                    <source src="<?= e($mediaPath) ?>" type="audio/<?= e(['mp3' => 'mpeg', 'm4a' => 'mp4', 'oga' => 'ogg'][$ext] ?? $ext) ?>">
                                </audio>
                            <?php endif;
                        endif; ?>

                        <div class="mt-3">
                            <span> Likes: <?= (int)$post['like_count'] ?></span> |
                            <span> Comments: <?= (int)$post['comment_count'] ?></span> |
                            <span>Status:
                                <?php if ($isPublished): ?>
                                    <span class="badge bg-primary">Published</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Draft</span>
                                <?php endif; ?>
                            </span>
                        </div>

                        <?php if ($canModerate): ?>
                            <div class="mt-3 action-btns d-flex flex-wrap gap-2">
                                <form method="post" action="admin_post.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
                                    <input type="hidden" name="page" value="<?= (int)$page ?>">
                                    <?php if (!$isPublished): ?>
                                        <input type="hidden" name="action" value="publish">
                                        <button type="submit" class="btn btn-success btn-sm">Publish</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="draft">
                                        <button type="submit" class="btn btn-warning btn-sm">Unpublish</button>
                                    <?php endif; ?>
                                </form>
                                <form method="post" action="admin_post.php" class="d-inline"
                                    onsubmit="return confirm('Delete this post? This cannot be undone.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
                                    <input type="hidden" name="page" value="<?= (int)$page ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Post pages" class="mt-4">
                        <ul class="pagination justify-content-center flex-wrap">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="admin_post.php?page=<?= max(1, $page - 1) ?>">Previous</a>
                            </li>
                            <li class="page-item disabled"><span class="page-link">Page <?= (int)$page ?> of <?= (int)$totalPages ?></span></li>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="admin_post.php?page=<?= min($totalPages, $page + 1) ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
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
            try {
                localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
            } catch (e) { }
        }

        // Load saved theme
        window.onload = function () {
            try {
                if (localStorage.getItem('theme') === 'dark') {
                    document.body.classList.add('dark-mode');
                }
            } catch (e) { }
        }
        document.getElementById('searchUser').addEventListener('keyup', function () {
            const searchValue = this.value.toLowerCase().trim();
            const posts = document.querySelectorAll('.post-card');

            posts.forEach(post => {
                const nameElement = post.querySelector('h5');
                const fullName = nameElement ? nameElement.innerText.toLowerCase() : '';

                // Show post if it includes either first or last name
                if (fullName.includes(searchValue)) {
                    post.style.display = '';
                } else {
                    post.style.display = 'none';
                }
            });
        });


    </script>

</body>

</html>