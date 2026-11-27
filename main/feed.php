<?php
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/inc_feed_lib.php';

$user_id = require_login();
$user = db_one('SELECT id, first_name, last_name FROM users WHERE id = ?', [$user_id]);
$display_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: 'You';

// ---------------------------------------------------------------- AJAX actions (POST to feed.php)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle_like') feed_action_toggle_like($user_id);
    if ($action === 'add_comment') feed_action_add_comment($user_id, $user['first_name'] ?? 'You');
    if ($action === 'delete_post') feed_action_delete_post($user_id);
    feed_fail('Unknown action.');
}

// ---------------------------------------------------------------- page data (paginated)
$page = min(10000, max(1, get_int('page', 1))); // cap: huge ?page= would overflow OFFSET into a float
$offset = ($page - 1) * FEED_PAGE_SIZE;
$posts = db_all(
    "SELECT p.id, p.user_id, p.content, p.created_at, u.first_name, u.last_name,
            (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count
       FROM posts p
       JOIN users u ON u.id = p.user_id
      WHERE p.status = 'published' AND " . feed_privacy_sql('p') . "
      ORDER BY p.created_at DESC, p.id DESC
      LIMIT ? OFFSET ?",
    array_merge(feed_privacy_params($user_id), [FEED_PAGE_SIZE + 1, $offset])
);
$has_more = count($posts) > FEED_PAGE_SIZE;
$posts = feed_attach_extras(array_slice($posts, 0, FEED_PAGE_SIZE), $user_id);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?= csrf_meta() ?>
  <title>Feed</title>
  <link rel="stylesheet" href="bootstrap.min.css">
  <link rel="stylesheet" href="bootstrap-icons.css">
  <style>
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

    .card.post-card {
      border-radius: 15px;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
      margin-bottom: 20px;
      background: #fff;
      padding: 15px;
      margin: 20px auto;
   
      max-width: 700px;
    
      width: 95%;
    }

    .post-media {
      width: 100%;
      max-height: 450px;
      object-fit: cover;
      border-radius: 10px;
      margin-top: 10px;
    }

    .like-heart.red {
      color: #e0245e;
    }

    .comment-box {
      background: #f1f1f1;
      border-radius: 10px;
      padding: 10px;
      margin-top: 10px;
      color: black;
    }

    .comment-input {
      border-radius: 20px;
      padding-left: 15px;
      min-height: 40px;
    }

    body.dark-mode .post-card {
      background-color: #111827;
     
      color: #f9fafb;
     
    }

    body.dark-mode .comment-box {
      background-color: #1f2937;
      
      color: #f9fafb;
    }

    body.dark-mode .comment-input {
      background-color: #374151;
     
      color: #f9fafb;
      border: 1px solid #4b5563;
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

    @media (max-width: 992px) {
      .sidebar {
        position: fixed;
        height: 100%;
        left: -240px;
        top: 0;
      }

      .sidebar.active {
        left: 0;
        z-index: 2000;
      }

      .main {
        margin-left: 0;
        padding: 15px;
      }

      .topbar {
        flex-direction: row;
        justify-content: space-between;
      }

      .toggle-btn {
        font-size: 22px;
      }

      .post-card {
        width: 100%;
        padding: 12px;
        margin: 10px 0;
      }

      .post-media {
        max-height: 300px;
      }

      .comment-input {
        font-size: 14px;
      }
    }

    @media (max-width: 576px) {
      .topbar h1 {
        font-size: 20px;
      }

      .sidebar {
        width: 200px;
      }

      .sidebar .menu a {
        padding: 10px 15px;
        font-size: 14px;
      }

      #searchUser {
        font-size: 14px;
      }

      .comment-input {
        font-size: 13px;
      }
    }

    .post-card .card-body { position: relative; }
    .like-heart { cursor: pointer; font-size: 1.2rem; }
    .empty-feed { text-align: center; color: #6b7280; margin: 40px auto; max-width: 500px; }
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
        <a href="logout.php?token=<?= e(csrf_token()) ?>" style="color:red;"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span
            class="text">Logout</span> </a>
        <a href="feed.php" class="active"><i class="bi bi-houses" aria-hidden="true"></i><span
            class="text">Feed</span></a>
        <a href="post.php"><i class="bi bi-plus-circle" aria-hidden="true"></i><span class="text">Posts</span></a>
        <a href="messages.php"><i class="bi bi-chat" aria-hidden="true"></i><span class="text">Messages</span></a>
        <a href="search.php"><i class="bi bi-search" aria-hidden="true"></i><span class="text">Search</span> </a>
        <a href="profile.php"> <i class="bi bi-person-circle" aria-hidden="true"></i><span
            class="text">Profile</span></a>
        <a href="setting.php"> <i class="bi bi-gear" aria-hidden="true"></i><span class="text">Settings</span></a>
        <a href="feedback.php" class="feedback-link"><i class="bi bi-chat-square-text" aria-hidden="true"></i>
          <span class="text">Feedback</span> </a>
      </nav>
    </aside>

    <div class="main" id="main">
      <div class="topbar">
        <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
        <h1>Feed</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>
      <div class="search-bar mb-3">
        <input type="text" id="searchUser" placeholder=" Search by user name...">
      </div>

      <div id="feedSection">
        <?php if (!$posts): ?>
          <div class="empty-feed">
            <?php if ($page > 1): ?>
              <p>No more posts.</p>
              <a href="feed.php" class="btn btn-outline-primary btn-sm">Back to latest</a>
            <?php else: ?>
              <p>No posts yet. Be the first to share something!</p>
              <a href="post.php" class="btn btn-primary btn-sm">Create a post</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <?php foreach ($posts as $post): ?>
          <?= feed_render_post_card($post, $user_id, true) ?>
        <?php endforeach; ?>
      </div>

      <?php if ($page > 1 || $has_more): ?>
        <nav class="d-flex justify-content-center gap-2 my-4" aria-label="Feed pages">
          <?php if ($page > 1): ?>
            <a class="btn btn-outline-secondary btn-sm" href="feed.php?page=<?= $page - 1 ?>">&larr; Newer posts</a>
          <?php endif; ?>
          <?php if ($has_more): ?>
            <a class="btn btn-outline-primary btn-sm" href="feed.php?page=<?= $page + 1 ?>">Older posts &rarr;</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    </div>
  </div>

  <script src="bootstrap.bundle.min.js"></script>
  <?= csrf_script() ?>
  <?= feed_client_script() ?>
  <script>
    // Sidebar toggle
    function toggleSidebar() {
      const sidebar = document.getElementById('sidebar');
      const main = document.getElementById('main');
      sidebar.classList.toggle('collapsed');
      main.classList.toggle('collapsed');
      sidebar.classList.toggle('active');
    }

    // Dark mode toggle
    function toggleDarkMode() {
      document.body.classList.toggle('dark-mode');
      localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
    }

    // --- Live filter of loaded posts by author name ---
    document.getElementById('searchUser').addEventListener('input', function () {
      const searchValue = this.value.toLowerCase();
      const posts = document.querySelectorAll('.post-card');

      posts.forEach(post => {
        const username = post.querySelector('.post-author')?.innerText.toLowerCase() || '';
        post.style.display = username.includes(searchValue) ? '' : 'none';
      });
    });

  </script>
</body>

</html>