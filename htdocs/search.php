<?php
require_once __DIR__ . '/includes/app.php';

$logged_user_id = require_login();
csrf_protect_post();

// Users whose account is not usable are never listed.
const SEARCH_HIDDEN_STATUS_SQL = "(u.status IS NULL OR u.status NOT IN ('blocked','suspended','banned','deleted'))";

// ---------------------------------------------------------------- AJAX: search / suggestions
// GET search.php?ajax=1&q=term  ->  [{id, first_name, last_name, profile_pic, is_following}]
if (isset($_GET['ajax'])) {
    $search = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 60) : '';

    $base = "SELECT u.id, u.first_name, u.last_name, up.profile_pic,
                    (f.follower_id IS NOT NULL) AS is_following
               FROM users u
               LEFT JOIN user_profiles up ON up.user_id = u.id
               LEFT JOIN followers f ON f.following_id = u.id AND f.follower_id = ?
              WHERE u.id <> ? AND " . SEARCH_HIDDEN_STATUS_SQL;

    if ($search !== '') {
        if (!rate_limit('user_search', 60, 60)) {
            json_response(['success' => false, 'error' => 'Too many searches. Please wait a moment.'], 429);
        }
        // Escape LIKE wildcards so "%" or "_" do not match everything.
        $like = '%' . addcslashes($search, '\\%_') . '%';
        $rows = db_all(
            $base . " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR CONCAT_WS(' ', u.first_name, u.last_name) LIKE ?)
                      ORDER BY u.first_name, u.last_name
                      LIMIT 20",
            [$logged_user_id, $logged_user_id, $like, $like, $like]
        );
    } else {
        // Suggestions: people you don't follow yet, skipping private accounts.
        $rows = db_all(
            $base . " AND f.follower_id IS NULL
                      AND NOT EXISTS (SELECT 1 FROM settings s WHERE s.user_id = u.id AND s.privacy_mode = 'private')
                      ORDER BY RAND()
                      LIMIT 5",
            [$logged_user_id, $logged_user_id]
        );
    }

    $users = [];
    foreach ($rows as $r) {
        $users[] = [
            'id'           => (int)$r['id'],
            'first_name'   => (string)$r['first_name'],
            'last_name'    => (string)($r['last_name'] ?? ''),
            'profile_pic'  => avatar_url($r['profile_pic'] ?? null),
            'is_following' => (bool)$r['is_following'],
        ];
    }
    json_response($users);
}

// ---------------------------------------------------------------- AJAX: follow / unfollow toggle
// POST follow_action=1&user_id=ID (+ CSRF) -> {success:true, status:'followed'|'unfollowed'}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['follow_action'])) {
    $target_id = post_int('user_id');

    if ($target_id <= 0 || $target_id === $logged_user_id) {
        json_response(['success' => false, 'error' => 'Invalid user.'], 400);
    }
    if (!rate_limit('follow_toggle', 60, 60)) {
        json_response(['success' => false, 'error' => 'Too many requests. Please slow down.'], 429);
    }

    $target = db_one("SELECT u.id FROM users u WHERE u.id = ? AND " . SEARCH_HIDDEN_STATUS_SQL, [$target_id]);
    if (!$target) {
        json_response(['success' => false, 'error' => 'User not found.'], 404);
    }

    $existing = db_one("SELECT 1 AS x FROM followers WHERE follower_id = ? AND following_id = ? LIMIT 1", [$logged_user_id, $target_id]);

    if ($existing) {
        db_query("DELETE FROM followers WHERE follower_id = ? AND following_id = ?", [$logged_user_id, $target_id]);
        include_once __DIR__ . '/includes/notify.php';
        if (function_exists('removeNotification')) {
            removeNotification($target_id, $logged_user_id, 'follow', null);
        }
        json_response(['success' => true, 'status' => 'unfollowed']);
    }

    // Insert only if not already present (guards against double clicks / races).
    $stmt = db_query(
        "INSERT INTO followers (follower_id, following_id)
         SELECT ?, ? FROM DUAL
          WHERE NOT EXISTS (SELECT 1 FROM followers WHERE follower_id = ? AND following_id = ?)",
        [$logged_user_id, $target_id, $logged_user_id, $target_id]
    );

    if ($stmt instanceof mysqli_stmt && $stmt->affected_rows > 0) {
        include_once __DIR__ . '/includes/notify.php';
        if (function_exists('addNotification')) {
            try {
                addNotification($target_id, $logged_user_id, 'follow', null, 'started following you');
            } catch (Throwable $ex) {
                error_log('[SocialFlow] follow notification failed: ' . $ex->getMessage());
            }
        }
    }
    json_response(['success' => true, 'status' => 'followed']);
}

// Any other POST is not a known action: answer with JSON instead of the HTML page.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    json_response(['success' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Search</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <?= csrf_meta() ?>
  <link rel="stylesheet" href="assets/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
  <script src="assets/js/jquery-3.7.1.min.js"></script>
  <script src="assets/js/bootstrap.bundle.min.js"></script>
  <?= csrf_script() ?>
  <style>
    .user-avatar {
      width: 44px;
      height: 44px;
      border-radius: 50%;
      object-fit: cover;
    }

    body.dark-mode {
      --card-bg: #111827;
      --input-bg: #111827;
      --input-border: #374151;
      --btn-primary-bg: #6d28d9;
      --btn-primary-text: #fff;
      --btn-secondary-bg: #4b5563;
      --btn-secondary-text: #fff;
    }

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

    .header {
      background: #007bff;
      color: white;
      text-align: center;
      padding: 10px;
    }

    .search-box {
      padding: 15px;
      border-bottom: 1px solid #ddd;
    }

    .search-box input {
      width: 100%;
      padding: 12px;
      border-radius: 10px;
      border: 1px solid #ccc;
    }

    .users .card {
      margin: 10px 0;
      border-radius: 12px;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
      transition: transform 0.2s, box-shadow 0.2s;
    }

    .users .card:hover {
      transform: translateY(-3px);
      box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
    }

    body.dark-mode .users .card {
      background-color: var(--card-bg);
      color: var(--text-color);
    }

    body.dark-mode .users .card:hover {
      background-color: var(--hover-bg);
    }

    body.dark-mode input::placeholder {
      color: #9ca3af;
    }

    body.dark-mode .search-box {
      background-color: var(--card-bg);
    }

    body.dark-mode .search-box input {
      background-color: var(--input-bg);
      border: 1px solid var(--input-border);
      color: var(--text-color);
    }

    body.dark-mode .btn-primary {
      background-color: var(--btn-primary-bg);
      color: var(--btn-primary-text);
      border: none;
    }

    body.dark-mode .btn-secondary {
      background-color: var(--btn-secondary-bg);
      color: var(--btn-secondary-text);
      border: none;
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
        <a href="logout.php?token=<?= e(csrf_token()) ?>" style="color:red;"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span
            class="text">Logout</span> </a>
        <a href="feed.php"><i class="bi bi-houses" aria-hidden="true"></i><span class="text">Feed</span></a>
        <a href="post.php"><i class="bi bi-plus-circle" aria-hidden="true"></i><span class="text">Posts</span></a>
        <a href="messages.php"><i class="bi bi-chat" aria-hidden="true"></i><span class="text">Messages</span></a>
        <a href="search.php" class="active"><i class="bi bi-search" aria-hidden="true"></i><span
            class="text">Search</span> </a>
        <a href="profile.php"> <i class="bi bi-person-circle" aria-hidden="true"></i><span
            class="text">Profile</span></a>
        <a href="setting.php"> <i class="bi bi-gear" aria-hidden="true"></i><span class="text">Settings</span></a>
        <a href="feedback.php" class="feedback-link"><i class="bi bi-chat-square-text" aria-hidden="true"></i>
          <span class="text">Feedback</span> </a>
      </nav>
    </aside>

    <!-- Main Content -->
    <div class="main" id="main">
      <div class="topbar">
        <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
        <h1>Search</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>
      <button class="btn position-relative" onclick="window.location.href='notifications.php'" title="Notifications">
        <i class="bi bi-bell" style="font-size: 22px; color: var(--text-color);"></i>
        <span id="notifCount" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
          style="display:none;">0</span>
      </button>
      <div class="search-box">
        <input type="search" id="searchUser" placeholder="Search users by name..." maxlength="60" autocomplete="off">
      </div>

      <div class="container mt-3 users" id="userList">
        <h5>Suggested Users</h5>
        <p>Loading...</p>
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
    window.onload = function () {
      try {
        if (localStorage.getItem('theme') === 'dark') {
          document.body.classList.add('dark-mode');
        }
      } catch (e) {}
    }

    // Parse JSON safely (InfinityFree's anti-bot page can return HTML instead of JSON).
    function readJson(res) {
      const ct = res.headers.get('content-type') || '';
      if (ct.indexOf('application/json') === -1) throw new Error('Unexpected response');
      return res.json();
    }

    const userList = document.getElementById("userList");
    const searchInput = document.getElementById("searchUser");
    let searchController = null;

    function setMessage(text) {
      const p = document.createElement('p');
      p.textContent = text;
      userList.appendChild(p);
    }

    function renderUsers(users, query) {
      userList.textContent = '';
      const h = document.createElement('h5');
      h.textContent = query ? 'Search Results' : 'Suggested Users';
      userList.appendChild(h);

      if (!Array.isArray(users) || users.length === 0) {
        setMessage(query ? 'No users found.' : 'No suggestions right now.');
        return;
      }

      users.forEach(u => {
        const card = document.createElement('div');
        card.className = 'card p-3';

        const row = document.createElement('div');
        row.className = 'd-flex justify-content-between align-items-center gap-2';

        const left = document.createElement('div');
        left.className = 'd-flex align-items-center gap-2';
        const img = document.createElement('img');
        img.className = 'user-avatar';
        img.src = u.profile_pic;
        img.alt = '';
        const name = document.createElement('b');
        name.textContent = '@' + (u.first_name + ' ' + (u.last_name || '')).trim();
        left.append(img, name);

        const actions = document.createElement('div');
        actions.className = 'd-flex gap-2';
        const msg = document.createElement('a');
        msg.className = 'btn btn-sm btn-outline-secondary';
        msg.href = 'messages.php?user=' + encodeURIComponent(u.id);
        msg.title = 'Send message';
        msg.innerHTML = '<i class="bi bi-chat"></i>';

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm follow-btn ' + (u.is_following ? 'btn-secondary' : 'btn-primary');
        btn.dataset.id = String(u.id);
        btn.textContent = u.is_following ? 'Following' : 'Follow';
        btn.addEventListener('click', () => toggleFollow(btn));

        actions.append(msg, btn);
        row.append(left, actions);
        card.appendChild(row);
        userList.appendChild(card);
      });
    }

    function loadUsers(query = "") {
      if (searchController) searchController.abort();
      searchController = new AbortController();
      fetch('search.php?ajax=1&q=' + encodeURIComponent(query), {
        headers: { 'Accept': 'application/json' },
        signal: searchController.signal
      })
        .then(readJson)
        .then(data => {
          if (data && data.success === false) {
            userList.textContent = '';
            setMessage(data.error || 'Search failed.');
            return;
          }
          renderUsers(data, query);
        })
        .catch(err => {
          if (err.name === 'AbortError') return;
          userList.textContent = '';
          setMessage('Could not load users. Please refresh the page.');
        });
    }

    function toggleFollow(btn) {
      btn.disabled = true;
      const body = new URLSearchParams({ follow_action: '1', user_id: btn.dataset.id });
      fetch('search.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
        body: body.toString()
      })
        .then(readJson)
        .then(resp => {
          if (!resp.success) {
            alert(resp.error || 'Action failed.');
            return;
          }
          const following = resp.status === 'followed';
          btn.classList.toggle('btn-secondary', following);
          btn.classList.toggle('btn-primary', !following);
          btn.textContent = following ? 'Following' : 'Follow';
        })
        .catch(() => alert('Network error. Please try again.'))
        .finally(() => { btn.disabled = false; });
    }

    loadUsers();

    // Debounce search so we don't hit the server on every keystroke.
    let searchTimer = null;
    searchInput.addEventListener('input', e => {
      clearTimeout(searchTimer);
      const q = e.target.value.trim();
      searchTimer = setTimeout(() => loadUsers(q), 300);
    });
  </script>
  <script>
    // Notification badge: poll every 60s, only while the tab is visible.
    function loadNotificationCount() {
      if (document.hidden) return;
      fetch('notifications.php?count=1', { headers: { 'Accept': 'application/json' } })
        .then(res => {
          const ct = res.headers.get('content-type') || '';
          if (ct.indexOf('application/json') === -1) throw new Error('bad response');
          return res.json();
        })
        .then(data => {
          const badge = document.getElementById('notifCount');
          const n = parseInt(data.unread, 10) || 0;
          if (n > 0) {
            badge.textContent = n > 99 ? '99+' : String(n);
            badge.style.display = 'inline';
          } else {
            badge.style.display = 'none';
          }
        })
        .catch(() => {});
    }

    setInterval(loadNotificationCount, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadNotificationCount(); });
    loadNotificationCount();
  </script>


</body>

</html>