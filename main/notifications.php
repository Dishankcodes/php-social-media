<?php
require_once __DIR__ . '/app.php';

const NOTIF_PAGE_SIZE = 50;

// --- Case 1: unread count (polled by search.php) -> always JSON, 401 when logged out ---
if (isset($_GET['count'])) {
    $_GET['ajax'] = '1'; // make require_login() answer with JSON instead of a redirect
    $logged_user_id = require_login(false); // background poll: not user activity
    $row = db_one('SELECT COUNT(*) AS unread FROM notifications WHERE receiver_id = ? AND is_read = 0', [$logged_user_id]);
    header('Cache-Control: no-store');
    json_response(['success' => true, 'unread' => (int)($row['unread'] ?? 0)]);
}

$logged_user_id = require_login();

// --- Case 2: Full list (paginated). LEFT JOIN so notifications from deleted users still show. ---
$page = min(10000, max(1, get_int('page', 1))); // cap: huge ?page= would overflow OFFSET into a float
$offset = ($page - 1) * NOTIF_PAGE_SIZE;
$notifications = db_all(
    "SELECT n.id, n.type, n.sender_id, n.post_id, n.message, n.is_read, n.created_at, u.first_name, u.last_name
       FROM notifications n
       LEFT JOIN users u ON n.sender_id = u.id
      WHERE n.receiver_id = ?
      ORDER BY n.created_at DESC, n.id DESC
      LIMIT ? OFFSET ?",
    [$logged_user_id, NOTIF_PAGE_SIZE + 1, $offset]
);
$has_more = count($notifications) > NOTIF_PAGE_SIZE;
$notifications = array_slice($notifications, 0, NOTIF_PAGE_SIZE);

// Mark as read only what is shown on this page (not ones that arrive afterwards).
if ($notifications) {
    $unreadIds = array_values(array_map(fn($n) => (int)$n['id'], array_filter($notifications, fn($n) => (int)$n['is_read'] === 0)));
    if ($unreadIds) {
        $in = implode(',', array_fill(0, count($unreadIds), '?'));
        db_query("UPDATE notifications SET is_read = 1 WHERE receiver_id = ? AND id IN ($in)", array_merge([$logged_user_id], $unreadIds));
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title>Notifications</title>
    <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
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
    <script>try { if (localStorage.getItem('theme') === 'dark') document.body.classList.add('dark-mode'); } catch (e) {}</script>
    <div class="topbar">
        <button class="btn-back" onclick="goBack()" aria-label="Back">
            <i class="bi bi-arrow-left-circle"></i>
        </button>
        <h2 class="m-0">Notifications</h2>
        <button class="dark-mode-btn" onclick="toggleDarkMode()" aria-label="Toggle dark mode">🌙</button>
    </div>

    <div id="notif-list">
        <?php if (!$notifications): ?>
            <p class="no-notifs"><?= $page > 1 ? 'No more notifications.' : 'No notifications yet 💤' ?></p>
        <?php else: ?>
            <?php foreach ($notifications as $n):
                $sender = trim(($n['first_name'] ?? '') . ' ' . ($n['last_name'] ?? ''));
                if ($sender === '') $sender = 'Deleted user';
                $created = $n['created_at'] ? date('M j, Y g:i A', strtotime($n['created_at'])) : '';
                $link = ((int)$n['post_id'] > 0 && in_array($n['type'], ['like', 'comment'], true))
                    ? 'post.php?post=' . (int)$n['post_id'] : null;
                $linkText = 'View post';
                if ($n['type'] === 'message' && (int)$n['sender_id'] > 0 && $n['first_name'] !== null) {
                    $link = 'messages.php?user=' . (int)$n['sender_id'];
                    $linkText = 'Open chat';
                }
                ?>
                <div class="notif-card <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>">
                    <b><?= e($sender) ?></b> <?= e($n['message']) ?>
                    <?php if ($link): ?>
                        <a href="<?= e($link) ?>" class="ms-1 small"><?= e($linkText) ?></a>
                    <?php endif; ?>
                    <div class="timestamp mt-1"><i class="bi bi-clock"></i> <?= e($created) ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($page > 1 || $has_more): ?>
        <nav class="d-flex justify-content-center gap-2 my-3" aria-label="Notification pages">
            <?php if ($page > 1): ?>
                <a class="btn btn-outline-secondary btn-sm" href="notifications.php?page=<?= $page - 1 ?>">&larr; Newer</a>
            <?php endif; ?>
            <?php if ($has_more): ?>
                <a class="btn btn-outline-primary btn-sm" href="notifications.php?page=<?= $page + 1 ?>">Older &rarr;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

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
            try {
                localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
            } catch (e) {}
        }
    </script>
</body>

</html>