<?php
require_once __DIR__ . '/includes/app.php';

$user_id = require_login();
csrf_protect_post();

const MSG_MAX_LEN = 2000;
const MSG_HISTORY_LIMIT = 100;
const MSG_INACTIVE_STATUS_SQL = "('blocked','suspended','banned','deleted')";

$user = db_one("SELECT id, first_name, last_name, email, status FROM users WHERE id = ? LIMIT 1", [$user_id]);
if (!$user) {
    logout_all();
    redirect('login.php');
}
$suspended = ($user['status'] === 'suspended');

// Only an explicitly chosen ?user= is ever selected (no auto-select, no silent mark-as-read).
$selected_user_id = get_int('user');
$header_user = null;

if ($selected_user_id > 0 && $selected_user_id !== $user_id) {
    $row_h = db_one(
        "SELECT u.id, u.first_name, u.last_name, u.status, up.profile_pic
           FROM users u
           LEFT JOIN user_profiles up ON u.id = up.user_id
          WHERE u.id = ?
          LIMIT 1",
        [$selected_user_id]
    );
    if ($row_h) {
        $header_user = [
            'id'       => (int)$row_h['id'],
            'name'     => trim($row_h['first_name'] . ' ' . ($row_h['last_name'] ?? '')),
            'pic'      => $row_h['profile_pic'],
            'can_send' => !in_array(strtolower((string)$row_h['status']), ['blocked', 'suspended', 'banned', 'deleted'], true),
        ];
    }
}
if (!$header_user) {
    $selected_user_id = 0;
}

// ---------------------------------------------------------------- send message (POST/Redirect/GET)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $back = $selected_user_id ? 'messages.php?user=' . $selected_user_id : 'messages.php';
    $raw  = isset($_POST['message']) && is_string($_POST['message']) ? trim($_POST['message']) : '';

    if ($suspended) {
        flash('msg_error', 'Your account is suspended. You cannot send messages.');
    } elseif (!$header_user) {
        flash('msg_error', 'Please choose a valid user to message.');
    } elseif (!$header_user['can_send']) {
        flash('msg_error', 'This user cannot receive messages right now.');
    } elseif ($raw === '') {
        flash('msg_error', 'Message cannot be empty.');
    } elseif (mb_strlen($raw) > MSG_MAX_LEN) {
        flash('msg_error', 'Message is too long (max ' . MSG_MAX_LEN . ' characters).');
    } elseif (!rate_limit('send_message', 30, 60)) {
        flash('msg_error', 'You are sending messages too fast. Please wait a moment.');
    } else {
        db_query(
            "INSERT INTO messages (sender_id, receiver_id, message, is_read) VALUES (?, ?, ?, 0)",
            [$user_id, $selected_user_id, $raw]
        );
        // Notify the receiver, but keep at most one unread "message" notification per sender.
        $hasUnread = db_one(
            "SELECT id FROM notifications WHERE receiver_id = ? AND sender_id = ? AND type = 'message' AND is_read = 0 LIMIT 1",
            [$selected_user_id, $user_id]
        );
        if (!$hasUnread) {
            require_once __DIR__ . '/includes/notify.php';
            addNotification($selected_user_id, $user_id, 'message', null, 'sent you a message');
        }
    }
    redirect($back);
}

// ---------------------------------------------------------------- mark as read + load chat
$chat_messages = [];
if ($selected_user_id) {
    db_query(
        "UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0",
        [$selected_user_id, $user_id]
    );

    $chat_messages = db_all(
        "SELECT sender_id, message, created_at FROM (
             SELECT id, sender_id, message, created_at
               FROM messages
              WHERE (sender_id = ? AND receiver_id = ?)
                 OR (sender_id = ? AND receiver_id = ?)
              ORDER BY created_at DESC, id DESC
              LIMIT " . MSG_HISTORY_LIMIT . "
         ) recent
         ORDER BY created_at ASC, id ASC",
        [$user_id, $selected_user_id, $selected_user_id, $user_id]
    );
}

// ---------------------------------------------------------------- conversation sidebar
// One query: people you've chatted with + people you follow, with last message and unread count.
$users = db_all(
    "SELECT u.id, u.first_name, up.profile_pic, t.last_time,
            (SELECT m.message FROM messages m
              WHERE (m.sender_id = ? AND m.receiver_id = u.id)
                 OR (m.sender_id = u.id AND m.receiver_id = ?)
              ORDER BY m.created_at DESC
              LIMIT 1) AS last_msg,
            (SELECT COUNT(*) FROM messages m
              WHERE m.sender_id = u.id AND m.receiver_id = ? AND m.is_read = 0) AS unread_count
       FROM (
             SELECT c.other_id, MAX(c.last_time) AS last_time
               FROM (
                     SELECT IF(sender_id = ?, receiver_id, sender_id) AS other_id, MAX(created_at) AS last_time
                       FROM messages
                      WHERE sender_id = ? OR receiver_id = ?
                      GROUP BY other_id
                     UNION ALL
                     SELECT following_id AS other_id, NULL AS last_time
                       FROM followers
                      WHERE follower_id = ?
                    ) c
              GROUP BY c.other_id
            ) t
       JOIN users u ON u.id = t.other_id
       LEFT JOIN user_profiles up ON up.user_id = u.id
      WHERE u.id <> ?
        AND (u.status IS NULL OR u.status NOT IN " . MSG_INACTIVE_STATUS_SQL . ")
      ORDER BY (t.last_time IS NULL), t.last_time DESC, u.first_name
      LIMIT 200",
    [$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]
);

$msg_error = flash('msg_error');

function formatChatDate($datetime)
{
    $timestamp = strtotime((string)$datetime);
    if ($timestamp === false) return '';
    $today = strtotime('today');
    $yesterday = strtotime('yesterday');

    if ($timestamp >= $today) {
        return "Today";
    } elseif ($timestamp >= $yesterday) {
        return "Yesterday";
    } elseif (date("Y", $timestamp) == date("Y")) {
        return date("d M", $timestamp);
    }
    return date("d M Y", $timestamp);
}

function sidebarTimeFormat($datetime)
{
    if (!$datetime) return "";
    $timestamp = strtotime((string)$datetime);
    if ($timestamp === false) return "";

    if ($timestamp >= strtotime("today")) {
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

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Messages</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <?= csrf_meta() ?>
  <link rel="stylesheet" href="assets/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
  <script src="assets/js/jquery-3.7.1.min.js"></script>
  <script src="assets/js/bootstrap.bundle.min.js"></script>
  <?= csrf_script() ?>
  <style>
    body.dark-mode {
      --chat-window-bg: #0f172a;
      --message-sent-bg: #5b21b6;
      --message-received-bg: #374151;
      --input-bg: #111827;
      --input-text: #f9fafb;
      --input-border: #374151;
      --btn-bg: #6d28d9;
      --btn-text: #fff;
    }

    .message { white-space: pre-wrap; }

    .empty-state {
      margin: auto;
      text-align: center;
      opacity: 0.7;
      padding: 20px;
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
          <input type="text" id="searchUser" placeholder="🔍 Search conversations...">
          <?php if (!$users): ?>
            <div class="p-3 small" style="opacity:0.8;">
              No conversations yet. Follow people or find them on the <a href="search.php">Search</a> page to start chatting.
            </div>
          <?php endif; ?>
          <?php foreach ($users as $u): ?>
            <a href="messages.php?user=<?= (int)$u['id'] ?>"
              class="conversation <?= ($selected_user_id === (int)$u['id']) ? 'active' : '' ?>">

              <img src="<?= e(avatar_url($u['profile_pic'] ?? null)) ?>" alt="">

              <div class="info">
                <div class="name d-flex justify-content-between align-items-center">
                  <span><?= e($u['first_name']) ?></span>

                  <?php if ((int)$u['unread_count'] > 0): ?>
                    <span class="unread-badge"><?= (int)$u['unread_count'] ?></span>
                  <?php else: ?>
                    <span class="time" style="font-size:12px; opacity:0.7;">
                      <?= e(sidebarTimeFormat($u['last_time'])) ?>
                    </span>
                  <?php endif; ?>
                </div>

                <div class="preview"><?= e($u['last_msg'] ?? '') ?></div>
              </div>
            </a>
          <?php endforeach; ?>

        </div>

        <div class="chat-window">
          <div class="chat-header">
            <?php if ($header_user): ?>
              <img src="<?= e(avatar_url($header_user['pic'])) ?>" alt="Profile">
              <div class="chat-header-info">
                <div class="chat-name"><?= e($header_user['name']) ?></div>
                <div class="chat-status"><?= $header_user['can_send'] ? '' : 'This account is unavailable' ?></div>
              </div>
            <?php else: ?>
              <div class="chat-name">Select a conversation to start chatting</div>
            <?php endif; ?>
          </div>

          <?php if ($msg_error): ?>
            <div class="alert alert-danger py-2 m-2 text-center"><?= e($msg_error) ?></div>
          <?php endif; ?>
          <?php if ($suspended): ?>
            <div class="alert alert-warning py-2 m-2 text-center">Your account is suspended. You can view messages but cannot send new ones.</div>
          <?php endif; ?>

          <div class="messages" id="messages">
            <?php if ($header_user && !$chat_messages): ?>
              <div class="empty-state">No messages yet. Say hi!</div>
            <?php elseif (!$header_user): ?>
              <div class="empty-state">Pick someone from the list on the left.</div>
            <?php endif; ?>
            <?php
            $lastDateShown = '';
            foreach ($chat_messages as $m):
              $msgDate = formatChatDate($m['created_at']);

              if ($msgDate !== $lastDateShown):
                $lastDateShown = $msgDate;
                ?>
                <div style="text-align:center; margin:10px 0; font-size:12px; opacity:0.7;">
                  <?= e($msgDate) ?>
                </div>
              <?php endif; ?>

              <div class="message <?= ((int)$m['sender_id'] === $user_id) ? 'sent' : 'received' ?>"><?= e($m['message']) ?><div class="timestamp"><?= e(date("H:i", strtotime((string)$m['created_at']) ?: time())) ?></div></div>

            <?php endforeach; ?>

          </div>

          <?php if ($header_user): ?>
            <?php $can_send = !$suspended && $header_user['can_send']; ?>
            <form method="POST" action="messages.php?user=<?= (int)$selected_user_id ?>" class="chat-input">
              <?= csrf_field() ?>
              <input type="text" name="message" placeholder="Type a message..." autocomplete="off" required maxlength="<?= MSG_MAX_LEN ?>" <?= $can_send ? 'autofocus' : 'disabled' ?>>
              <button type="submit" <?= $can_send ? '' : 'disabled' ?> title="Send"><i class="bi bi-send"></i></button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

    <script>
      function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('collapsed');
      }

      function toggleDarkMode() {
        document.body.classList.toggle('dark-mode');
        try {
          localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
        } catch (e) {}
      }

      window.onload = () => {
        try {
          if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode');
        } catch (e) {}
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