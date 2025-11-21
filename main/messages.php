<?php
session_start();
include 'db_connect.php';

// Check login
if (!isset($_SESSION['email'])) {
  header("Location: login.php");
  exit;
}

$logged_email = mysqli_real_escape_string($conn, $_SESSION['email']);


$sql = "SELECT id, first_name, last_name, email, status FROM users WHERE email='$logged_email'";
$res = mysqli_query($conn, $sql);
$user = mysqli_fetch_assoc($res);

if (!$user)
  die("User not found.");

$user_id = $user['id'];
$status = $user['status'];

if ($status === 'blocked') {
  session_destroy();
  echo "<script>alert('Your account has been blocked.'); window.location='login.php';</script>";
  exit;
}

$suspended = ($status === 'suspended');

$selected_user_id = isset($_GET['user']) ? (int) $_GET['user'] : 0;


$users = [];
$sql = "
    SELECT u.id, u.email, u.first_name, up.profile_pic 
    FROM users u 
    LEFT JOIN user_profiles up ON u.id = up.user_id
    WHERE u.id <> $user_id
";
$res = mysqli_query($conn, $sql);

while ($row = mysqli_fetch_assoc($res)) {

  $other_id = $row['id'];

  // Fetch last message between these two
  $sql_last = "
        SELECT message, created_at, sender_id 
        FROM messages 
        WHERE (sender_id=$user_id AND receiver_id=$other_id)
           OR (sender_id=$other_id AND receiver_id=$user_id)
        ORDER BY created_at DESC LIMIT 1
    ";

  $last = mysqli_fetch_assoc(mysqli_query($conn, $sql_last));

  $row['last_msg'] = $last['message'] ?? '';
  $row['last_time'] = $last['created_at'] ?? '';

  $sql_unread = "Select count(*) as cnt from messages where sender_id=$other_id and receiver_id=$user_id and is_read=0";
  $unreadRes = mysqli_query($conn, $sql_unread);
  $unreadRow = mysqli_fetch_assoc($unreadRes);
  $row['unread_count'] = (int) ($unreadRow['cnt'] ?? 0);

  $users[] = $row;

  if (!$selected_user_id) {
    $selected_user_id = $row['id']; // auto-select first user
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$suspended) {

  $message = mysqli_real_escape_string($conn, trim($_POST['message']));

  if ($message !== "") {
    mysqli_query($conn, "
            INSERT INTO messages (sender_id, receiver_id, message,is_read)
            VALUES ($user_id, $selected_user_id, '$message',0)
        ");

    header("Location: messages.php?user=" . $selected_user_id);
    exit;
  }
}


if ($selected_user_id) {

  mysqli_query($conn, "
      UPDATE messages
      SET is_read = 1
      WHERE sender_id = $selected_user_id
        AND receiver_id = $user_id
        AND is_read = 0");
}
$chat_messages = [];

if ($selected_user_id) {

  $sql_chat = "
        SELECT sender_id, message, created_at 
        FROM messages 
        WHERE (sender_id=$user_id AND receiver_id=$selected_user_id)
           OR (sender_id=$selected_user_id AND receiver_id=$user_id)
        ORDER BY created_at ASC
    ";

  $res_chat = mysqli_query($conn, $sql_chat);

  while ($row = mysqli_fetch_assoc($res_chat)) {
    $chat_messages[] = $row;
  }
}

$header_user = null;

if ($selected_user_id) {

  $sql_h = "
        SELECT u.first_name, up.profile_pic
        FROM users u
        LEFT JOIN user_profiles up ON u.id = up.user_id
        WHERE u.id=$selected_user_id
    ";

  $res_h = mysqli_query($conn, $sql_h);
  $row_h = mysqli_fetch_assoc($res_h);

  if ($row_h) {
    $header_user = [
      'name' => $row_h['first_name'],
      'pic' => $row_h['profile_pic']
    ];
  }
}


function formatChatDate($datetime)
{
  $timestamp = strtotime($datetime);
  $today = strtotime('today');
  $yesterday = strtotime('yesterday');

  if ($timestamp >= $today) {
    return "Today";
  } elseif ($timestamp >= $yesterday) {
    return "Yesterday";
  } else {

    if (date("Y", $timestamp) == date("Y")) {
      return date("d M", $timestamp);
    } else {
      return date("d M Y", $timestamp);
    }
  }
}
function sidebarTimeFormat($datetime)
{
  if (!$datetime)
    return "";

  $timestamp = strtotime($datetime);
  $today = strtotime("today");

  if ($timestamp >= $today) {
    return date("H:i", $timestamp);
  }

  if ($timestamp >= strtotime("yesterday")) {
    return "Yesterday";
  }

  if (date("Y", $timestamp) == date("Y")) {
    return date("d M", $timestamp);
  }

  return date("d M Y", $timestamp);
}

usort($users, function ($a, $b) {
  $timeA = strtotime($a['last_time'] ?? '1970-01-01');
  $timeB = strtotime($b['last_time'] ?? '1970-01-01');
  return $timeB - $timeA; // DESC
});


?>


<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Messages</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="bootstrap-icons.css">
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
      height: 100vh;
      overflow: hidden;
    }

    .sidebar {
      width: 240px;
      background-color: var(--sidebar-bg);
      border-right: 1px solid var(--sidebar-border);
      color: var(--sidebar-text);
      flex-shrink: 0;
      display: flex;
      flex-direction: column;
      padding-top: 10px;
      transition: width 0.3s;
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
      flex: 1;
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
      flex: 1;
      display: flex;
      flex-direction: column;
      transition: margin-left 0.3s;
      overflow: hidden;
    }

    .topbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 20px;
      background: var(--sidebar-bg);
      border-bottom: 1px solid var(--sidebar-border);
    }

    .toggle-btn,
    .dark-mode-btn {
      background: none;
      border: none;
      cursor: pointer;
      color: var(--text-color);
      font-size: 20px;
    }

    .chat-container {
      display: flex;
      flex: 1;
      overflow: hidden;
    }

    .chat-bar {
      width: 260px;
      background: var(--sidebar-bg);
      border-right: 1px solid var(--sidebar-border);
      overflow-y: auto;
      transition: all 0.3s;
    }

    .conversation {
      padding: 10px;
      display: flex;
      align-items: center;
      gap: 10px;
      border-bottom: 1px solid var(--sidebar-border);
      cursor: pointer;
      text-decoration: none;
      color: inherit;
    }

    .conversation:hover {
      background: var(--hover-bg);
    }

    .conversation.active {
      background: #6d28d9;
      color: white;
    }

    .conversation img {
      width: 45px;
      height: 45px;
      border-radius: 50%;
      object-fit: cover;
    }

    .info {
      flex: 1;
    }

    .info .name {
      font-weight: 600;
    }

    .info .preview {
      font-size: 0.85rem;
      color: gray;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .chat-window {
      flex: 1;
      display: flex;
      flex-direction: column;
      background: #e5ddd5;
      position: relative;
    }

    .messages {
      flex: 1;
      padding: 15px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    .message {
      max-width: 60%;
      padding: 10px 15px;
      border-radius: 15px;
      position: relative;
      word-wrap: break-word;
    }

    .message.sent {
      background: #dcf8c6;
      align-self: flex-end;
      border-bottom-right-radius: 0;
    }

    .message.received {
      background: #fff;
      align-self: flex-start;
      border-bottom-left-radius: 0;
    }

    .timestamp {
      font-size: 0.7rem;
      color: gray;
      margin-top: 3px;
      text-align: right;
    }

    .chat-input {
      display: flex;
      border-top: 1px solid #ccc;
      padding: 10px;
      background: #fff;
    }

    .chat-input input {
      flex: 1;
      border-radius: 20px;
      padding: 10px 15px;
      border: 1px solid #ccc;
    }

    .chat-input button {
      border-radius: 50%;
      width: 38px;
      height: 38px;
      background: #6d28d9;
      color: white;
      border: none;
      margin-left: 10px;
    }

    body.dark-mode .chat-window {
      background-color: var(--chat-window-bg);
      color: var(--text-color);
    }

    body.dark-mode .messages {
      background-color: var(--chat-window-bg);
    }

    body.dark-mode .message.sent {
      background-color: var(--message-sent-bg);
      color: #fff;
    }

    body.dark-mode .message.received {
      background-color: var(--message-received-bg);
      color: #fff;
    }

    body.dark-mode .timestamp {
      color: #d1d5db;
    }

    body.dark-mode .chat-input {
      background-color: var(--input-bg);
      border-top: 1px solid var(--input-border);
    }

    body.dark-mode .chat-input input {
      background-color: var(--input-bg);
      color: var(--input-text);
      border: 1px solid var(--input-border);
    }

    body.dark-mode .chat-input button {
      background-color: var(--btn-bg);
      color: var(--btn-text);
    }

    /* Search bar styling */
    #searchUser {
      width: 90%;
      margin: 10px auto;
      display: block;
      padding: 8px 12px;
      border: 1px solid var(--sidebar-border);
      border-radius: 8px;
      outline: none;
      background-color: var(--sidebar-bg);
      color: var(--sidebar-text);
      transition: all 0.2s ease;
    }

    #searchUser:focus {
      border-color: #6d28d9;
      box-shadow: 0 0 4px rgba(109, 40, 217, 0.3);
    }

    body.dark-mode #searchUser {
      background-color: #1f2937;
      color: #f9fafb;
      border: 1px solid #374151;
    }

    body.dark-mode #searchUser:focus {
      border-color: #8b5cf6;
      box-shadow: 0 0 4px rgba(139, 92, 246, 0.5);
    }

    .chat-header {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px 15px;
      background-color: var(--sidebar-bg);
      border-bottom: 1px solid var(--sidebar-border);
      position: sticky;
      top: 0;
      z-index: 10;
    }

    .chat-header img {
      width: 42px;
      height: 42px;
      border-radius: 50%;
      object-fit: cover;
    }

    .chat-header-info {
      display: flex;
      flex-direction: column;
    }

    .chat-name {
      font-weight: 600;
      color: var(--text-color);
    }

    .chat-status {
      font-size: 0.8rem;
      color: gray;
    }

    body.dark-mode .chat-header {
      background-color: #111827;
      border-bottom: 1px solid #374151;
    }

    body.dark-mode .chat-status {
      color: #9ca3af;
    }

    .unread-badge {
      display: inline-flex;
      min-width: 18px;
      height: 18px;
      padding: 0 6px;
      border-radius: 999px;
      background: #ef4444;
      color: #fff;
      font-size: 11px;
      align-items: center;
      justify-content: center;
    }
    .conversation .time {
  color: gray;
  margin-left: auto;
  white-space: nowrap;
}

  </style>
</head>

<body>

  <?php if ($suspended): ?>
    <script>
      alert('Your account is suspended. You can view messages but cannot send new ones.');
    </script>
  <?php endif; ?>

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
        <a href="messages.php" class="active"><i class="bi bi-chat" aria-hidden="true"></i><span
            class="text">Messages</span></a>
        <a href="search.php"><i class="bi bi-search" aria-hidden="true"></i><span class="text">Search</span> </a>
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
        <h1>Message</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>

      <div class="chat-container">
        <div class="chat-bar" id="chatBar">
          <input type="text" id="searchUser" placeholder="🔍 Search users...">
          <?php foreach ($users as $u): ?>
            <a href="messages.php?user=<?= $u['id'] ?>"
              class="conversation <?= ($selected_user_id == $u['id']) ? 'active' : '' ?>">

              <img src="<?= $u['profile_pic'] ?: 'https://via.placeholder.com/50' ?>">

              <div class="info">
                <div class="name d-flex justify-content-between align-items-center">
                  <span><?= htmlspecialchars($u['first_name']) ?></span>

                  <?php if (!empty($u['unread_count']) && $u['unread_count'] > 0): ?>
                    <span class="unread-badge"><?= $u['unread_count'] ?></span>
                  <?php else: ?>
                    <span class="time" style="font-size:12px; opacity:0.7;">
                      <?= sidebarTimeFormat($u['last_time']) ?>
                    </span>
                  <?php endif; ?>
                </div>

                <div class="preview"><?= htmlspecialchars($u['last_msg']) ?></div>
              </div>
            </a>
          <?php endforeach; ?>

        </div>

        <div class="chat-window">
          <div class="chat-header">
            <?php if ($header_user): ?>
              <img src="<?= $header_user['pic'] ?: 'https://via.placeholder.com/40' ?>" alt="Profile">
              <div class="chat-header-info">
                <div class="chat-name"><?= htmlspecialchars($header_user['name']) ?></div>
                <div class="chat-status"></div>
              </div>
            <?php else: ?>
              <div class="chat-name">Select a user to start chatting</div>
            <?php endif; ?>
          </div>

          <div class="messages" id="messages">
            <?php
            $lastDateShown = '';
            foreach ($chat_messages as $m):
              $msgDate = formatChatDate($m['created_at']);

              if ($msgDate !== $lastDateShown):
                $lastDateShown = $msgDate;
                ?>
                <div style="text-align:center; margin:10px 0; font-size:12px; opacity:0.7;">
                  <?= $msgDate ?>
                </div>
              <?php endif; ?>

              <div class="message <?= ($m['sender_id'] == $user_id) ? 'sent' : 'received' ?>">
                <?= htmlspecialchars($m['message']) ?>
                <div class="timestamp"><?= date("H:i", strtotime($m['created_at'])) ?></div>
              </div>

            <?php endforeach; ?>

          </div>

          <form method="POST" class="chat-input">
            <input type="text" name="message" placeholder="Type a message..." autocomplete="off" required <?= $suspended ? 'disabled' : '' ?>>
            <button type="submit" <?= $suspended ? 'disabled' : '' ?>><i class="bi bi-send"></i></button>
          </form>
        </div>
      </div>
      </main>
    </div>

    <script>
      function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('collapsed');
      }

      function toggleDarkMode() {
        document.body.classList.toggle('dark-mode');
        localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
      }

      window.onload = () => {
        if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode');
        const messagesDiv = document.getElementById('messages');
        if (messagesDiv) messagesDiv.scrollTop = messagesDiv.scrollHeight;
      };

      // Search filter
      document.getElementById('searchUser').addEventListener('keyup', function () {
        const filter = this.value.toLowerCase();
        document.querySelectorAll('.conversation').forEach(user => {
          const name = user.querySelector('.info .name').textContent.toLowerCase();
          const preview = user.querySelector('.info .preview').textContent.toLowerCase();
          user.style.display = (name.includes(filter) || preview.includes(filter)) ? 'flex' : 'none';
        });
      });
    </script>
</body>

</html>