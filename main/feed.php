<?php
session_start();
include 'db_connect.php';
include 'notify.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$logged_user_id = $_SESSION['user_id'];



$logged_email = mysqli_real_escape_string($conn, $_SESSION['email']);

$userQuery = mysqli_query($conn, "SELECT id, first_name, last_name FROM users WHERE email='$logged_email'");
$user = mysqli_fetch_assoc($userQuery);
$user_id = $user['id'] ?? 0;

if (isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action == 'toggle_like') {

        $post_id = (int) $_POST['post_id'];

        $postOwnerRes = mysqli_query($conn, "SELECT user_id FROM posts WHERE id=$post_id");
        $postOwner = mysqli_fetch_assoc($postOwnerRes);
        $receiver_id = $postOwner['user_id'] ?? 0;

        $check = mysqli_query($conn, "SELECT * FROM post_likes WHERE post_id=$post_id AND user_id=$user_id");

        if (mysqli_num_rows($check) == 0) {
            mysqli_query($conn, "INSERT INTO post_likes (post_id,user_id) VALUES ($post_id,$user_id)");
            $liked = true;

            addNotification($receiver_id, $user_id, 'like', $post_id, 'liked your post');
        } else {
            mysqli_query($conn, "DELETE FROM post_likes WHERE post_id=$post_id AND user_id=$user_id");
            $liked = false;
        }

        // Like count
        $likeCount = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) as cnt FROM post_likes WHERE post_id=$post_id"
        ))['cnt'];

        echo json_encode(['liked' => $liked, 'like_count' => $likeCount]);
        exit;
    }

    if ($action == 'add_comment') {

        $post_id = (int) $_POST['post_id'];
        $comment = mysqli_real_escape_string($conn, $_POST['comment']);

        mysqli_query(
            $conn,
            "INSERT INTO post_comments (post_id,user_id,comment) VALUES ($post_id,$user_id,'$comment')"
        );

        // Notification
        $postOwnerRes = mysqli_query($conn, "SELECT user_id FROM posts WHERE id=$post_id");
        $postOwner = mysqli_fetch_assoc($postOwnerRes);
        $receiver_id = $postOwner['user_id'] ?? 0;

        addNotification($receiver_id, $user_id, 'comment', $post_id, 'commented on your post');

        // Comment count
        $commentsCount = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) as cnt FROM post_comments WHERE post_id=$post_id"
        ))['cnt'];

        echo json_encode(['success' => true, 'comment_count' => $commentsCount]);
        exit;
    }

    if ($action == 'delete_post') {

        $post_id = (int) $_POST['post_id'];

        $check = mysqli_query($conn, "SELECT * FROM posts WHERE id=$post_id AND user_id=$user_id");

        if (mysqli_num_rows($check) > 0) {
            mysqli_query($conn, "DELETE FROM posts WHERE id=$post_id");
            echo json_encode(['success' => true]);
            exit;
        }

        echo json_encode(['success' => false]);
        exit;
    }
}

$postsResult = mysqli_query($conn, "
    SELECT p.*, u.first_name, u.last_name,
           (SELECT COUNT(*) FROM post_likes WHERE post_id=p.id) AS like_count,
           (SELECT COUNT(*) FROM post_comments WHERE post_id=p.id) AS comment_count
    FROM posts p
    JOIN users u ON u.id=p.user_id
    WHERE p.status='published'
    ORDER BY p.created_at DESC
");

?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Feed</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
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
  </style>

  </style>
</head>

<body>
  <div class="wrapper">
    <aside class="sidebar" id="sidebar">
      <div class="logo">
        <p>SocialFlow</p>
      </div>
      <nav class="menu">
        <a href="login.php" style="color:red;"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span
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
            <div class="card-body">
              <?php if ($post['user_id'] == $user_id): ?>
                <div class="dropdown position-absolute" style="top:10px; right:10px;">
                  <button class="btn btn-sm btn-link p-0" data-bs-toggle="dropdown"><i
                      class="bi bi-three-dots-vertical"></i></button>
                  <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item delete-post" href="#" data-postid="<?= $post['id'] ?>">Delete</a></li>
                  </ul>
                </div>
              <?php endif; ?>
              <strong><?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name']) ?></strong>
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
                <i class="bi <?= $heartIcon ?> like-heart <?= $likedClass ?>" data-postid="<?= $post['id'] ?>"></i>
                <span class="ms-2 like-count" data-postid="<?= $post['id'] ?>"><?= $post['like_count'] ?></span> Likes
                <span class="ms-3">💬 Comments (<?= $post['comment_count'] ?>)</span>
              </div>
              <div class="comment-section">
                <?php while ($c = $commentsRes->fetch_assoc()): ?>
                  <div class="comment-box"><strong><?= htmlspecialchars($c['first_name']) ?>:</strong>
                    <span><?= htmlspecialchars($c['comment']) ?></span>
                  </div>
                <?php endwhile; ?>
                <div class="d-flex mt-2">
                  <input type="text" class="form-control me-2 comment-input" placeholder="Write a comment...">
                  <button class="btn btn-primary btn-sm add-comment">Comment</button>
                </div>
              </div>
            </div>
          </div>
        <?php endwhile; ?>
      </div>
      </main>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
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

    // Load saved theme
    window.onload = function () {
      if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode');
    }

    // Event delegation
    document.addEventListener('click', function (e) {
      // Like toggle
      if (e.target.closest('.like-heart')) {
        const heart = e.target.closest('.like-heart');
        const postId = heart.dataset.postid;
        fetch('', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=toggle_like&post_id=' + postId })
          .then(r => r.json()).then(data => {
            const cnt = document.querySelector('.like-count[data-postid="' + postId + '"]');
            if (cnt) cnt.innerText = data.like_count;
            if (data.liked) { heart.classList.add('red'); heart.classList.remove('bi-heart'); heart.classList.add('bi-heart-fill'); }
            else { heart.classList.remove('red'); heart.classList.remove('bi-heart-fill'); heart.classList.add('bi-heart'); }
          });
        return;
      }

      // Delete post
      if (e.target.closest('.delete-post')) {
        e.preventDefault();
        if (!confirm('Are you sure?')) return;
        const postId = e.target.closest('.delete-post').dataset.postid;
        const fd = new FormData(); fd.append('action', 'delete_post'); fd.append('post_id', postId);
        fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
          if (data.success) {
            const card = document.querySelector('.post-card[data-postid="' + postId + '"]');
            if (card) card.remove();
          } else alert('Delete failed');
        });
        return;
      }

      // Add comment
      if (e.target.closest('.add-comment')) {
        e.preventDefault();
        const card = e.target.closest('.post-card');
        const postId = card.dataset.postid;
        const input = card.querySelector('.comment-input');
        const comment = input.value.trim();
        if (!comment) return;
        const fd = new FormData(); fd.append('action', 'add_comment'); fd.append('post_id', postId); fd.append('comment', comment);
        fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
          if (data.success) location.reload();
        });
        return;
      }
    });

    // --- Live User Search ---
    document.getElementById('searchUser').addEventListener('keyup', function () {
      const searchValue = this.value.toLowerCase();
      const posts = document.querySelectorAll('.post-card');

      posts.forEach(post => {
        const username = post.querySelector('strong')?.innerText.toLowerCase() || '';
        post.style.display = username.includes(searchValue) ? '' : 'none';
      });
    });

  </script>
</body>

</html>