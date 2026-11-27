<?php
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/feed_lib.php';

// require_login() also logs out blocked/suspended accounts, so every action below
// is only reachable by active users.
$user_id = require_login();
$user = db_one('SELECT id, first_name, last_name FROM users WHERE id = ?', [$user_id]) ?? ['first_name' => ''];

// Handle AJAX actions (POST to post.php)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // Body larger than post_max_size: PHP drops $_POST/$_FILES entirely.
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        feed_fail('The file is too large to upload.', 413);
    }
    csrf_verify();
    $action = $_POST['action'] ?? '';

    // Create Post
    if ($action === 'create_post') {
        if (!rate_limit('create_post', 10, 300)) feed_fail('You are posting too fast. Please wait a few minutes.', 429);

        $rawContent = $_POST['post_content'] ?? '';
        $content = is_string($rawContent) ? feed_clean_text($rawContent, FEED_POST_MAX + 1) : '';
        if (mb_strlen($content) > FEED_POST_MAX) feed_fail('Post is too long (max ' . FEED_POST_MAX . ' characters).');
        $status = (($_POST['post_status'] ?? '') === 'draft') ? 'draft' : 'published';

        $upload = feed_handle_media_upload($_FILES['post_media'] ?? null);
        if (isset($upload['error'])) feed_fail($upload['error']);
        $mediaPath = $upload['path'];

        if ($content === '' && !$mediaPath) feed_fail('Write something or attach a photo, video or audio file.');

        $stored = $mediaPath ? $content . FEED_MEDIA_DELIM . $mediaPath : $content;
        try {
            db_query('INSERT INTO posts (user_id, content, status) VALUES (?, ?, ?)', [$user_id, $stored, $status]);
        } catch (Throwable $ex) {
            if ($mediaPath) delete_upload($mediaPath);
            throw $ex;
        }
        json_response(['success' => true, 'post_id' => (int)db()->insert_id]);
    }

    if ($action === 'toggle_like') feed_action_toggle_like($user_id);
    if ($action === 'add_comment') feed_action_add_comment($user_id, $user['first_name'] ?: 'You');
    if ($action === 'delete_post') feed_action_delete_post($user_id);

    // Publish Draft
    if ($action === 'publish_draft') {
        $post_id = post_int('post_id');
        $res = db_query(
            "UPDATE posts SET status = 'published', created_at = NOW() WHERE id = ? AND user_id = ? AND status = 'draft'",
            [$post_id, $user_id]
        );
        if ($res->affected_rows > 0) json_response(['success' => true]);
        feed_fail('Draft not found.', 404);
    }

    feed_fail('Unknown action.');
}

// ---------------------------------------------------------------- page data
// Shared link: post.php?post=ID shows that (published) post at the top.
$shared_post = null;
$shared_id = get_int('post');
if ($shared_id > 0) {
    $rows = db_all(
        "SELECT p.id, p.user_id, p.content, p.created_at, u.first_name, u.last_name,
                (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count
           FROM posts p LEFT JOIN users u ON u.id = p.user_id
          WHERE p.id = ? AND p.status = 'published' AND " . feed_privacy_sql('p'),
        array_merge([$shared_id], feed_privacy_params($user_id))
    );
    $rows = feed_attach_extras($rows, $user_id);
    $shared_post = $rows[0] ?? null;
}

// Drafts
$drafts = db_all("SELECT id, content, created_at FROM posts WHERE user_id = ? AND status = 'draft' ORDER BY created_at DESC, id DESC", [$user_id]);

// Own published posts
$posts = db_all(
    "SELECT p.id, p.user_id, p.content, p.created_at, u.first_name, u.last_name,
            (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count
       FROM posts p
       JOIN users u ON u.id = p.user_id
      WHERE p.user_id = ? AND p.status = 'published'
      ORDER BY p.created_at DESC, p.id DESC",
    [$user_id]
);
$posts = feed_attach_extras($posts, $user_id);
$max_mb = round(UPLOAD_MAX_BYTES / 1048576);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?= csrf_meta() ?>
    <title>Posts</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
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
            color: var(--input-text);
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
    <script>try { if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode'); } catch (e) {}</script>
    <div class="wrapper">
        <aside class="sidebar" id="sidebar">
            <div class="logo">
                <p>SocialFlow</p>
            </div>
            <nav class="menu">
                <a href="logout.php?token=<?= e(csrf_token()) ?>" style="color:red;"><i class="bi bi-box-arrow-right"></i><span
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
                <button class="toggle-btn" onclick="toggleSidebar()" aria-label="Toggle menu">☰</button>
                <h1 class="h4 m-0">Posts</h1>
                <button class="dark-mode-btn" onclick="toggleDarkMode()" aria-label="Toggle dark mode">🌙</button>
            </div>

            <div class="container my-4">

                <?php if ($shared_id > 0): ?>
                    <h4>Shared post</h4>
                    <?php if ($shared_post): ?>
                        <?= feed_render_post_card($shared_post, $user_id, true) ?>
                    <?php else: ?>
                        <div class="alert alert-warning">This post is not available. It may have been deleted or is not published.</div>
                    <?php endif; ?>
                    <hr>
                <?php endif; ?>

                <h2>Create a Post</h2>
                <div class="card mb-4">
                    <div class="card-body">
                        <form id="postForm" method="post" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <textarea name="post_content" class="form-control mb-2" placeholder="What's on your mind?"
                                maxlength="<?= FEED_POST_MAX ?>" style="min-height:80px"></textarea>
                            <input type="file" name="post_media" class="form-control mb-1"
                                accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg,audio/mpeg,audio/wav,audio/mp4,audio/x-m4a,audio/ogg">
                            <div class="form-text mb-2">Optional: image, video or audio, up to <?= e($max_mb) ?> MB.</div>
                            <select name="post_status" class="form-select mb-2">
                                <option value="published" selected>Publish</option>
                                <option value="draft">Save as Draft</option>
                            </select>
                            <div class="text-end">
                                <button type="submit" class="btn btn-primary" id="postSubmit">Post</button>
                            </div>
                        </form>
                    </div>
                </div>

                <h4>My Drafts</h4>
                <div id="draftsSection">
                    <?php if (!$drafts): ?>
                        <p class="text-muted">No drafts.</p>
                    <?php endif; ?>
                    <?php foreach ($drafts as $draft):
                        [$textContent, $mediaPath] = feed_split_content($draft['content']); ?>
                        <div class="card post-card border-warning" data-postid="<?= (int)$draft['id'] ?>">
                            <div class="card-body position-relative">
                                <div class="dropdown position-absolute" style="top:10px; right:10px;">
                                    <button class="btn btn-sm btn-link p-0" type="button" data-bs-toggle="dropdown" aria-label="Draft options"><i
                                            class="bi bi-three-dots-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item delete-post" href="#"
                                                data-postid="<?= (int)$draft['id'] ?>">🗑️ Delete</a></li>
                                        <li><a class="dropdown-item publish-draft" href="#"
                                                data-postid="<?= (int)$draft['id'] ?>">🚀 Publish</a></li>
                                    </ul>
                                </div>
                                <strong class="post-content"><?= e($textContent) ?></strong>
                                <?= feed_render_media($mediaPath) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <hr>
                <h4>My Posts</h4>
                <div id="feedSection">
                    <?php if (!$posts): ?>
                        <p class="text-muted">You have not published anything yet.</p>
                    <?php endif; ?>
                    <?php foreach ($posts as $post): ?>
                        <?= feed_render_post_card($post, $user_id, true) ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
    <?= feed_client_script() ?>
    <script>
        // Publish draft
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.publish-draft');
            if (!btn) return;
            e.preventDefault();
            const fd = new FormData(); fd.append('action', 'publish_draft'); fd.append('post_id', btn.dataset.postid);
            fetch(window.location.pathname, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json().catch(() => ({ success: false, message: 'Unexpected server response.' })))
                .then(data => {
                    if (data.success) location.reload();
                    else alert(data.message || data.error || 'Publish failed');
                })
                .catch(() => alert('Network error. Please try again.'));
        });

        // Handle post form submission
        document.getElementById('postForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            const form = this;
            const text = form.post_content.value.trim();
            const file = form.post_media.files[0];
            if (!text && !file) { alert('Write something or attach a file.'); return; }
            if (file && file.size > <?= (int)UPLOAD_MAX_BYTES ?>) { alert('File must be under <?= e($max_mb) ?> MB.'); return; }
            const fd = new FormData(form);
            fd.append('action', 'create_post');
            const submit = document.getElementById('postSubmit');
            submit.disabled = true;
            fetch(window.location.pathname, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json().catch(() => ({
                    success: false,
                    message: r.status === 413 ? 'The file is too large to upload.' : 'Upload failed (server error ' + r.status + ').'
                })))
                .then(data => {
                    if (data.success) { location.href = 'post.php'; return; }
                    submit.disabled = false;
                    alert(data.message || data.error || 'Post failed');
                })
                .catch(() => { submit.disabled = false; alert('Network error. Please try again.'); });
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
            try { localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light'); } catch (e) {}
        }
    </script>
</body>

</html>
