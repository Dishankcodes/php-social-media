<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$logged_user_id = $_SESSION['user_id'];
$logged_user_email = $_SESSION['email'];


// AJAX handling (search + follow/unfollow)
if (isset($_GET['ajax'])) {
  $search = isset($_GET['q']) ? trim($_GET['q']) : '';

  $query = "SELECT id, first_name, last_name, email FROM users WHERE id != ?";
  if ($search !== '') {
    $query .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
    $stmt = $conn->prepare($query);
    $like = "%" . $search . "%";
    $stmt->bind_param("isss", $logged_user_id, $like, $like, $like);
  } else {
    $query .= " ORDER BY RAND() LIMIT 5";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $logged_user_id);
  }

  $stmt->execute();
  $result = $stmt->get_result();
  $users = [];

  while ($row = $result->fetch_assoc()) {
    // check follow status
    $check = $conn->prepare("SELECT 1 FROM followers WHERE follower_id=? AND following_id=?");
    $check->bind_param("ii", $logged_user_id, $row['id']);
    $check->execute();
    $check->store_result();
    $row['is_following'] = $check->num_rows > 0;
    $check->close();
    $users[] = $row;
  }

  header('Content-Type: application/json');
  echo json_encode($users);
  exit;
}

// Follow/unfollow request
if (isset($_POST['follow_action'])) {
  include 'notify.php';
  $target_id = intval($_POST['user_id']);

  $stmt = $conn->prepare("SELECT * FROM followers WHERE follower_id=? AND following_id=?");
  $stmt->bind_param("ii", $logged_user_id, $target_id);
  $stmt->execute();
  $res = $stmt->get_result();

  if ($res->num_rows > 0) {
    // Unfollow
    $conn->query("DELETE FROM followers WHERE follower_id=$logged_user_id AND following_id=$target_id");
    echo "unfollowed";
  } else {
    // Follow
    $conn->query("INSERT INTO followers (follower_id, following_id) VALUES ($logged_user_id, $target_id)");

    // Add notification for that user
    addNotification($target_id, $logged_user_id, 'follow', NULL, 'started following you');

    echo "followed";
  }
  exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title> Search </title>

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
        <a href="login.php" style="color:red;"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span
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
        <input type="text" id="searchUser" placeholder="Search users...">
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

    const userList = document.getElementById("userList");
    const searchInput = document.getElementById("searchUser");

    function loadUsers(query = "") {
      fetch(`search.php?ajax=1&q=${encodeURIComponent(query)}`)
        .then(res => res.json())
        .then(users => {
          userList.innerHTML = `<h5>${query ? "Search Results" : "Suggested Users"}</h5>`;
          if (users.length === 0) {
            userList.innerHTML += `<p>No users found.</p>`;
            return;
          }
          users.forEach(u => {
            userList.innerHTML += `
          <div class="card p-3">
            <div class="d-flex justify-content-between align-items-center">
              <div><b>@${u.first_name} ${u.last_name ?? ""}</b><br><small>${u.email}</small></div>
              <button class="btn btn-sm ${u.is_following ? 'btn-secondary' : 'btn-primary'} follow-btn" data-id="${u.id}">
                ${u.is_following ? 'Following' : 'Follow'}
              </button>
            </div>
          </div>
        `;
          });
          attachFollowButtons();
        });
    }

    function attachFollowButtons() {
      document.querySelectorAll(".follow-btn").forEach(btn => {
        btn.addEventListener("click", function () {
          const id = this.dataset.id;
          fetch("search.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `follow_action=1&user_id=${id}`
          })
            .then(res => res.text())
            .then(resp => {
              if (resp === "followed") {
                this.classList.remove("btn-primary");
                this.classList.add("btn-secondary");
                this.textContent = "Following";
              } else {
                this.classList.remove("btn-secondary");
                this.classList.add("btn-primary");
                this.textContent = "Follow";
              }
            });
        });
      });
    }

    loadUsers();
    searchInput.addEventListener("keyup", e => loadUsers(e.target.value.trim()));
  </script>
  <script>
    // 🔔 Fetch notification count every 5s
    function loadNotificationCount() {
      fetch('notifications.php?count=1')
        .then(res => res.json())
        .then(data => {
          const badge = document.getElementById('notifCount');
          if (data.unread > 0) {
            badge.textContent = data.unread;
            badge.style.display = 'inline';
          } else {
            badge.style.display = 'none';
          }
        });
    }

    // Auto-refresh count
    setInterval(loadNotificationCount, 5000);
    loadNotificationCount();
  </script>


</body>

</html>