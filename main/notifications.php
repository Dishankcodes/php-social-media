<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$logged_user_email = $_SESSION['email'];
$logged_user_id = $_SESSION['user_id'];

// --- Case 1: Only want count ---
if (isset($_GET['count'])) {
    $stmt = $conn->prepare("SELECT COUNT(*) AS unread FROM notifications WHERE receiver_id=? AND is_read=0");
    $stmt->bind_param("i", $logged_user_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    echo json_encode(['unread' => (int) $res['unread']]);
    exit;
}

// --- Case 2: Full list ---
$query = $conn->prepare("
    SELECT n.*, u.first_name, u.last_name 
    FROM notifications n
    JOIN users u ON n.sender_id = u.id
    WHERE n.receiver_id = ?
    ORDER BY n.created_at DESC
");
$query->bind_param("i", $logged_user_id);
$query->execute();
$res = $query->get_result();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications</title>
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
            --border-color: #e5e7eb;
            --unread-bg: #f3f4f6;
            --subtext-light: #6b7280;
        }

        body.dark-mode {
            --bg-color: #1f2937;
            --text-color: #f9fafb;
            --card-bg: #111827;
            --border-color: #374151;
            --unread-bg: #2d3748;
            --subtext-dark: #9ca3af;
            /* 💡 FIX: readable gray for timestamp */
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-color);
            font-family: 'Segoe UI', sans-serif;
            transition: background-color 0.3s, color 0.3s;
            min-height: 100vh;
            padding: 20px;
        }

        .notif-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
            transition: background-color 0.3s;
        }

        .notif-card.unread {
            background-color: var(--unread-bg);
            border-left: 4px solid #6d28d9;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 25px;
        }

        .btn-back {
            background-color: transparent;
            border: none;
            color: var(--text-color);
            font-size: 1.5rem;
            cursor: pointer;
        }

        .btn-back:hover {
            color: #6d28d9;
        }

        .dark-mode-btn {
            background: none;
            border: none;
            font-size: 1.3rem;
            cursor: pointer;
            color: var(--text-color);
        }

        .no-notifs {
            text-align: center;
            color: #6b7280;
            margin-top: 40px;
            font-size: 1.1rem;
        }

        h2 {
            font-weight: 600;
        }

        .timestamp {
            font-size: 0.85em;
            color: #9ca3af;
            /* light gray for light mode */
            display: flex;
            align-items: center;
            gap: 4px;
        }

        body.dark-mode .timestamp {
            color: #cbd5e1;
            /* ✅ brighter gray for dark mode */
            font-weight: 400;
        }
    </style>

</head>

<body>
    <div class="topbar">
        <button class="btn-back" onclick="goBack()">
            <i class="bi bi-arrow-left-circle"></i>
        </button>
        <h2 class="m-0">Notifications</h2>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
    </div>

    <div id="notif-list">
        <?php
        if ($res->num_rows == 0) {
            echo "<p class='no-notifs'>No notifications yet 💤</p>";
        } else {
            while ($n = $res->fetch_assoc()) {
                $sender = htmlspecialchars($n['first_name'] . " " . $n['last_name']);
                $msg = htmlspecialchars($n['message']);
                $created = date('M j, Y g:i A', strtotime($n['created_at']));
                $unreadClass = ($n['is_read'] == 0) ? 'unread' : '';
                echo "
            <div class='notif-card {$unreadClass}'>
                <b>{$sender}</b> {$msg}
              <div class='timestamp mt-1'><i class='bi bi-clock'></i> {$created}</div>
</div>";
            }

            // Mark all as read
            $mark = $conn->prepare("UPDATE notifications SET is_read=1 WHERE receiver_id=?");
            $mark->bind_param("i", $logged_user_id);
            $mark->execute();
        }
        ?>
    </div>

    <script>
        // Back button logic
        function goBack() {
            if (document.referrer) {
                window.history.back();
            } else {
                window.location.href = 'feed.php';
            }
        }

        // Dark mode toggle + sync
        function toggleDarkMode() {
            document.body.classList.toggle('dark-mode');
            localStorage.setItem('theme',
                document.body.classList.contains('dark-mode') ? 'dark' : 'light');
        }

        // Apply saved theme
        window.onload = function () {
            if (localStorage.getItem('theme') === 'dark') {
                document.body.classList.add('dark-mode');
            }
        }
    </script>
</body>

</html>