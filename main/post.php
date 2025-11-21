<?php
session_start();
include 'db_connect.php';

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$logged_user_id = $_SESSION['user_id'];


$logged_email = $_SESSION['email'];

// Fetch logged-in user info including status
$userQuery = $conn->prepare("SELECT id, first_name, last_name, status FROM users WHERE email=?");
$userQuery->bind_param("s", $logged_email);
$userQuery->execute();
$userResult = $userQuery->get_result();
$user = $userResult->fetch_assoc();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

$user_id = $user['id'];
$user_status = $user['status'];

// Blocked users redirected with alert
if ($user_status === 'blocked') {
    session_destroy();
    echo "<script>alert('Your account is blocked.'); window.location='login.php';</script>";
    exit;
}

// Flag for suspended users
$is_suspended = ($user_status === 'suspended');

// Handle AJAX actions
if (isset($_POST['action'])) {
    $action = $_POST['action'];

    // Suspended users cannot create, delete, or publish posts
    $restrictedActions = ['create_post', 'delete_post', 'publish_draft'];
    if ($is_suspended && in_array($action, $restrictedActions)) {
        echo json_encode([
            'success' => false,
            'message' => 'Your account is suspended. You cannot perform this action.'
        ]);
        exit;
    }

    // Create Post
    if ($action == 'create_post') {
        $content = $conn->real_escape_string($_POST['post_content']);
        $status = in_array($_POST['post_status'], ['published', 'draft']) ? $_POST['post_status'] : 'published';
        $mediaPath = null;

        if (!empty($_FILES['post_media']['name'])) {
            $targetDir = "uploads/";
            if (!is_dir($targetDir))
                mkdir($targetDir, 0777, true);
            $filename = time() . '_' . basename($_FILES['post_media']['name']);
            $targetFile = $targetDir . $filename;
            $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'webm', 'ogg', 'mp3', 'wav', 'm4a'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (in_array($ext, $allowedExt)) {
                if (move_uploaded_file($_FILES['post_media']['tmp_name'], $targetFile)) {
                    $mediaPath = $targetFile;
                }
            } else {
                echo json_encode(['error' => 'Invalid file type']);
                exit;
            }
        }

        $stmt = $conn->prepare("INSERT INTO posts (user_id, content, status) VALUES (?,?,?)");
        $stmt->bind_param("iss", $user_id, $content, $status);
        $stmt->execute();
        $post_id = $stmt->insert_id;

        if ($mediaPath) {
            $stmt2 = $conn->prepare("UPDATE posts SET content=CONCAT(content,'||MEDIA||',?) WHERE id=?");
            $stmt2->bind_param("si", $mediaPath, $post_id);
            $stmt2->execute();
        }

        echo json_encode(['success' => true]);
        exit;
    }

    // Toggle Like
    if ($action == 'toggle_like') {
        $post_id = (int) $_POST['post_id'];
        $check = $conn->query("SELECT * FROM post_likes WHERE post_id=$post_id AND user_id=$user_id");
        if ($check->num_rows == 0) {
            $conn->query("INSERT INTO post_likes (post_id,user_id) VALUES ($post_id,$user_id)");
            $liked = true;
        } else {
            $conn->query("DELETE FROM post_likes WHERE post_id=$post_id AND user_id=$user_id");
            $liked = false;
        }
        $likeCount = $conn->query("SELECT COUNT(*) as cnt FROM post_likes WHERE post_id=$post_id")->fetch_assoc()['cnt'];
        echo json_encode(['liked' => $liked, 'like_count' => $likeCount]);
        exit;
    }

    // Add Comment
    if ($action == 'add_comment') {
        $post_id = (int) $_POST['post_id'];
        $comment = $conn->real_escape_string($_POST['comment']);
        $stmt = $conn->prepare("INSERT INTO post_comments (post_id,user_id,comment) VALUES (?,?,?)");
        $stmt->bind_param("iis", $post_id, $user_id, $comment);
        $stmt->execute();
        $commentsCount = $conn->query("SELECT COUNT(*) as cnt FROM post_comments WHERE post_id=$post_id")->fetch_assoc()['cnt'];
        echo json_encode(['success' => true, 'comment_count' => $commentsCount]);
        exit;
    }

    // Delete Post
    if ($action == 'delete_post') {
        $post_id = (int) $_POST['post_id'];
        $check = $conn->query("SELECT * FROM posts WHERE id=$post_id AND user_id=$user_id");
        if ($check->num_rows > 0) {
            $conn->query("DELETE FROM posts WHERE id=$post_id");
            echo json_encode(['success' => true]);
            exit;
        }
        echo json_encode(['success' => false]);
        exit;
    }

    // Publish Draft
    if ($action == 'publish_draft') {
        $post_id = (int) $_POST['post_id'];
        $check = $conn->query("SELECT * FROM posts WHERE id=$post_id AND user_id=$user_id AND status='draft'");
        if ($check->num_rows > 0) {
            $conn->query("UPDATE posts SET status='published' WHERE id=$post_id");
            echo json_encode(['success' => true]);
            exit;
        }
        echo json_encode(['success' => false]);
        exit;
    }
}

// Fetch drafts
$draftsResult = $conn->query("SELECT * FROM posts WHERE user_id=$user_id AND status='draft' ORDER BY created_at DESC");

// Fetch published posts for feed
$postsResult = $conn->query("
    SELECT p.*, u.first_name, u.last_name,
    (SELECT COUNT(*) FROM post_likes WHERE post_id=p.id) as like_count
    FROM posts p
    JOIN users u ON u.id=p.user_id
    WHERE p.user_id=$user_id AND p.status='published'
    ORDER BY p.created_at DESC
");
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Posts</title>
    <title>Posts</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
     <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
    <style>

        :root {
            --bg-color: #f9fafb;
            --text-color: #111827;
            --card-bg: #ffffff;
            --border-color: #d1d5db;
            --sidebar-bg: #ffffff;
            --sidebar-text: #374151;
            --sidebar-border: #e5e7eb;
            --hover-bg: #f3f4f6;
            --input-bg: #ffffff;
            --input-text: #111827;
            --dropdown-bg: #ffffff;
            --dropdown-hover: #f8f9fa;
            --icon-color: #111827;
            --font-family: 'Poppins', 'Segoe UI', sans-serif;
        }

        body.dark-mode {
            --bg-color: #0f172a;
            --text-color: #f9fafb;
            --card-bg: #1f2937;
            --border-color: #374151;
            --sidebar-bg: #111827;
            --sidebar-text: #e5e7eb;
            --sidebar-border: #374151;
            --hover-bg: #374151;
            --input-bg: #1e293b;
            --input-text: #f9fafb;
            --dropdown-bg: #1f2937;
            --dropdown-hover: #374151;
            --icon-color: #f9fafb;
        }

        body {
            margin: 0;
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            transition: background-color 0.3s, color 0.3s;
        }

        .wrapper {
            display: flex;
            min-height: 100vh;
        }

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

        .card,
        .card.mb-4,
        .card.post-card {
            background: var(--card-bg);
            color: var(--text-color);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.03);
            transition: all 0.3s ease;
        }

        .card:hover {
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }

        .post-card {
            margin-bottom: 25px;
            max-width: 600px;
            width: 100%;
            border-radius: 14px;
            background: var(--sidebar-bg);
            border: 1px solid var(--sidebar-border);
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
            transition: all 0.25s;
            overflow: hidden;
        }

        .post-card:hover {
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
        }

        .post-card .card-body {
            padding: 14px 18px;
        }

        .post-content {
            font-size: 15px;
            white-space: pre-wrap;
            line-height: 1.5;
            max-height: none;
            overflow: visible;
        }

        .post-media {
            width: 100%;
            max-height: 450px;
            object-fit: cover;
            border-radius: 10px;
            margin-top: 10px;
        }

        .comment-box {
            background: var(--bg-color);
            border-radius: 10px;
            padding: 10px;
            margin: 6px 0;
            color: var(--text-color);
            font-size: 14px;
        }

        .comment-text {
            font-size: 14px;
            color: var(--text-color);
        }

        input[type="text"],
        textarea,
        select,
        input[type="file"],
        .comment-input {
            background: #fff;
            color: #111;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 10px 12px;
            width: 100%;
            transition: all 0.2s;
            font-size: 15px;
        }

        input[type="text"]:focus,
        textarea:focus,
        select:focus,
        .comment-input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
        }

        body.dark-mode input[type="text"],
        body.dark-mode textarea,
        body.dark-mode select,
        body.dark-mode input[type="file"],
        body.dark-mode .comment-input {
            background: #1f2937;
            color: black;
            border: 1px solid #374151;
        }

        body.dark-mode input[type="text"]::placeholder,
        body.dark-mode textarea::placeholder,
        body.dark-mode .comment-input::placeholder {
            color: #9ca3af;
        }

        .comment-input {
            resize: none;
            min-height: 40px;
            border-radius: 20px;
            padding-left: 15px;
        }

        /* Dropdown */
        .dropdown-menu {
            background: var(--dropdown-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
        }

        .dropdown-item {
            color: var(--text-color);
            transition: background-color 0.2s;
        }

        .dropdown-item:hover {
            background-color: var(--dropdown-hover);
        }

        .btn-link i,
        .like-heart {
            color: var(--icon-color);
            transition: color 0.2s ease;
        }

        .like-heart.red {
            color: #e0245e;
        }

        .like-heart:hover {
            transform: scale(1.1);
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
        }

        .toggle-btn,
        .dark-mode-btn {
            background: none;
            border: none;
            font-size: 20px;
            color: var(--text-color);
            cursor: pointer;
            transition: color 0.2s;
        }

        * {
            transition: background-color 0.3s ease, color 0.3s ease, box-shadow 0.3s ease;
        }
    </style>
</head>

<body>
    <div class="wrapper">
        <aside class="sidebar" id="sidebar">
            <!-- Sidebar content remains unchanged -->
            <div class="logo">
                <p>SocialFlow</p>
            </div>
            <nav class="menu">
                <a href="login.php" style="color:red;"><i class="bi bi-box-arrow-right"></i><span
                        class="text">Logout</span></a>
                <a href="feed.php"><i class="bi bi-houses"></i><span class="text">Feed</span></a>
                <a href="post.php" class="active"><i class="bi bi-plus-circle"></i><span class="text">Posts</span></a>
                <a href="messages.php"><i class="bi bi-chat"></i><span class="text">Messages</span></a>
                <a href="search.php"><i class="bi bi-search"></i><span class="text">Search</span></a>
                <a href="profile.php"><i class="bi bi-person-circle"></i><span class="text">Profile</span></a>
                <a href="setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>
                <a href="feedback.php" class="feedback-link"><i class="bi bi-chat-square-text"></i><span
                        class="text">Feedback</span></a>
            </nav>
        </aside>

        <div class="main" id="main">
            <div class="topbar">
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
                <h1></h1>
                <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
            </div>

            <div class="container my-4">

                <h2>Create a Post</h2>
                <?php $disabledClass = $is_suspended ? 'suspended-btn' : ''; ?>
                <div class="card mb-4">
                    <div class="card-body">
                        <form id="postForm" enctype="multipart/form-data">
                            <textarea name="post_content" class="form-control mb-2" placeholder="What's on your mind?"
                                required style="min-height:80px" <?= $is_suspended ? 'disabled' : '' ?>></textarea>
                            <input type="file" name="post_media" class="form-control mb-2" <?= $is_suspended ? 'disabled' : '' ?>>
                            <select name="post_status" class="form-select mb-2" <?= $is_suspended ? 'disabled' : '' ?>>
                                <option value="published" selected>Publish</option>
                                <option value="draft">Save as Draft</option>
                            </select>
                            <div class="text-end">
                                <button type="submit" class="btn btn-primary <?= $disabledClass ?>">Post</button>
                            </div>
                        </form>
                    </div>
                </div>

                <h4>My Drafts</h4>
                <div id="draftsSection">
                    <?php while ($draft = $draftsResult->fetch_assoc()):
                        $parts = explode('||MEDIA||', $draft['content']);
                        $textContent = $parts[0];
                        $mediaPath = $parts[1] ?? null; ?>
                        <div class="card post-card border-warning" data-postid="<?= $draft['id'] ?>">
                            <div class="card-body position-relative">
                                <div class="dropdown position-absolute" style="top:10px; right:10px;">
                                    <button class="btn btn-sm btn-link p-0" data-bs-toggle="dropdown"><i
                                            class="bi bi-three-dots-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item delete-post <?= $disabledClass ?>" href="#"
                                                data-postid="<?= $draft['id'] ?>">🗑️ Delete</a></li>
                                        <li><a class="dropdown-item publish-draft <?= $disabledClass ?>" href="#"
                                                data-postid="<?= $draft['id'] ?>">🚀 Publish</a></li>
                                    </ul>
                                </div>
                                <strong><?= htmlspecialchars($textContent) ?></strong>
                                <?php if ($mediaPath):
                                    $ext = strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION));
                                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                        <img src="<?= htmlspecialchars($mediaPath) ?>" class="post-media" alt="">
                                    <?php elseif (in_array($ext, ['mp4', 'webm', 'ogg'])): ?>
                                        <video class="post-media" controls>
                                            <source src="<?= htmlspecialchars($mediaPath) ?>" type="video/<?= $ext ?>">
                                        </video>
                                    <?php elseif (in_array($ext, ['mp3', 'wav', 'm4a'])): ?>
                                        <audio class="post-media" controls>
                                            <source src="<?= htmlspecialchars($mediaPath) ?>" type="audio/<?= $ext ?>">
                                        </audio>
                                    <?php endif; endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>

                <hr>
                <h4>Feed</h4>
                <div id="feedSection">
                    <?php while ($post = $postsResult->fetch_assoc()):
                        $parts = explode('||MEDIA||', $post['content']);
                        $textContent = $parts[0];
                        $mediaPath = $parts[1] ?? null;
                        $likedRes = $conn->query("SELECT * FROM post_likes WHERE post_id={$post['id']} AND user_id=$user_id");
                        $likedClass = ($likedRes->num_rows > 0) ? 'red' : '';
                        $heartIcon = ($likedRes->num_rows > 0) ? 'bi-heart-fill' : 'bi-heart';
                        $commentsRes = $conn->query("SELECT c.*, u.first_name FROM post_comments c JOIN users u ON u.id=c.user_id WHERE c.post_id={$post['id']} ORDER BY c.created_at ASC");
                        ?>
                        <div class="card post-card" data-postid="<?= $post['id'] ?>">
                            <div class="card-body position-relative">
                                <div class="dropdown position-absolute" style="top:10px; right:10px;">
                                    <button class="btn btn-sm btn-link p-0" data-bs-toggle="dropdown"><i
                                            class="bi bi-three-dots-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item delete-post <?= $disabledClass ?>" href="#"
                                                data-postid="<?= $post['id'] ?>">🗑️ Delete</a></li>
                                        <li><a class="dropdown-item share-post" href="#" data-postid="<?= $post['id'] ?>">🔗
                                                Share</a></li>
                                    </ul>
                                </div>
                                <strong><?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name']); ?></strong>
                                <p><?= htmlspecialchars($textContent) ?></p>
                                <?php if ($mediaPath):
                                    $ext = strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION));
                                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                        <img src="<?= htmlspecialchars($mediaPath) ?>" class="post-media" alt="">
                                    <?php elseif (in_array($ext, ['mp4', 'webm', 'ogg'])): ?>
                                        <video class="post-media" controls>
                                            <source src="<?= htmlspecialchars($mediaPath) ?>" type="video/<?= $ext ?>">
                                        </video>
                                    <?php elseif (in_array($ext, ['mp3', 'wav', 'm4a'])): ?>
                                        <audio class="post-media" controls>
                                            <source src="<?= htmlspecialchars($mediaPath) ?>" type="audio/<?= $ext ?>">
                                        </audio>
                                    <?php endif; endif; ?>

                                <div class="d-flex align-items-center mt-2 mb-2">
                                    <i class="bi <?= $heartIcon ?> like-heart <?= $likedClass ?>"
                                        data-postid="<?= $post['id'] ?>"></i>
                                    <span class="ms-2 like-count"
                                        data-postid="<?= $post['id'] ?>"><?= $post['like_count'] ?></span>
                                    Likes
                                    <span class="ms-3">💬 Comments (<?= $commentsRes->num_rows ?>)</span>
                                </div>

                                <div class="comment-section">
                                    <?php while ($c = $commentsRes->fetch_assoc()): ?>
                                        <div class="comment-box"><strong><?= htmlspecialchars($c['first_name']) ?>:</strong>
                                            <?= htmlspecialchars($c['comment']) ?></div>
                                    <?php endwhile; ?>
                                    <div class="d-flex mt-2">
                                        <input type="text" class="form-control me-2 comment-input"
                                            placeholder="Write a comment..." <?= $is_suspended ? 'disabled' : '' ?>>
                                        <button
                                            class="btn btn-primary btn-sm add-comment <?= $disabledClass ?>">Comment</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('click', function (e) {
            if (e.target.closest('.like-heart')) {
                const heart = e.target.closest('.like-heart');
                const postId = heart.dataset.postid;
                fetch('', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=toggle_like&post_id=' + postId })
                    .then(r => r.json()).then(data => {
                        const cnt = document.querySelector('.like-count[data-postid="' + postId + '"]');
                        if (cnt) cnt.innerText = data.like_count;
                        if (data.liked) {
                            heart.classList.add('red'); heart.classList.remove('bi-heart'); heart.classList.add('bi-heart-fill');
                        } else {
                            heart.classList.remove('red'); heart.classList.remove('bi-heart-fill'); heart.classList.add('bi-heart');
                        }
                    });
                return;
            }
            if (e.target.closest('.delete-post')) {
                e.preventDefault();
                const btn = e.target.closest('.delete-post');
                if (!confirm('Are you sure you want to delete this post?')) return;
                const postId = btn.dataset.postid;
                const fd = new FormData(); fd.append('action', 'delete_post'); fd.append('post_id', postId);
                fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                    if (data.success) { document.querySelector('.post-card[data-postid="' + postId + '"]').remove(); }
                    else if (data.message) { alert(data.message); }
                    else alert('Delete failed');
                });
                return;
            }
            if (e.target.closest('.share-post')) {
                e.preventDefault();
                const btn = e.target.closest('.share-post');
                const postId = btn.dataset.postid;
                const postUrl = window.location.origin + window.location.pathname + '?post=' + postId;
                if (navigator.share) { navigator.share({ title: 'Check this post', text: 'Check this post', url: postUrl }).catch(() => { }); }
                else { navigator.clipboard.writeText(postUrl).then(() => alert('Link copied to clipboard')); }
                return;
            }
            if (e.target.closest('.add-comment')) {
                e.preventDefault();
                const btn = e.target.closest('.add-comment');
                const card = btn.closest('.post-card');
                const postId = card.dataset.postid;
                const input = card.querySelector('.comment-input');
                const comment = input.value.trim();
                if (!comment) return;
                const fd = new FormData(); fd.append('action', 'add_comment'); fd.append('post_id', postId); fd.append('comment', comment);
                fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                    if (data.success) {
                        const box = document.createElement('div'); box.className = 'comment-box';
                        box.innerHTML = '<strong>You:</strong> ' + comment;
                        card.querySelector('.comment-section').prepend(box);
                        input.value = '';
                    } else if (data.message) { alert(data.message); }
                    else alert('Comment failed');
                });
                return;
            }
            if (e.target.closest('.publish-draft')) {
                e.preventDefault();
                const btn = e.target.closest('.publish-draft');
                const postId = btn.dataset.postid;
                const fd = new FormData(); fd.append('action', 'publish_draft'); fd.append('post_id', postId);
                fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                    if (data.success) location.reload();
                    else if (data.message) alert(data.message);
                    else alert('Publish failed');
                });
            }
        });

        // Handle post form submission
        document.getElementById('postForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(this);
            fd.append('action', 'create_post');
            fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                if (data.success) location.reload();
                else if (data.message) alert(data.message);
                else alert('Post failed');
            });
        });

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