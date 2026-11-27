<?php
/**
 * notify.php — notification helpers (library, not a page; web access is blocked by .htaccess).
 *
 *   require_once __DIR__ . '/notify.php';
 *   addNotification($receiverId, $senderId, 'like'|'comment'|'follow', $postId|null, 'message');
 *
 * Reuses the page's existing DB connection (app.php's db() or the global $conn).
 */

if (!function_exists('notify_conn')) {
    function notify_conn(): ?mysqli
    {
        if (function_exists('db')) return db();
        $c = $GLOBALS['conn'] ?? null;
        return $c instanceof mysqli ? $c : null;
    }
}

if (!function_exists('addNotification')) {
    /** Insert a notification. Returns true when a row was inserted. Never throws. */
    function addNotification($receiver_id, $sender_id, $type, $post_id = null, $message = ''): bool
    {
        $receiver_id = (int)$receiver_id;
        $sender_id   = (int)$sender_id;
        $type        = (string)$type;
        $post_id     = ($post_id === null || (int)$post_id <= 0) ? null : (int)$post_id;
        $message     = mb_substr(trim((string)$message), 0, 255);

        if ($receiver_id <= 0 || $sender_id <= 0 || $receiver_id === $sender_id) return false;
        if (!in_array($type, ['like', 'comment', 'follow', 'message'], true)) return false;

        $conn = notify_conn();
        if (!$conn) return false;

        try {
            // Respect the receiver's "notifications" setting (user/settings.php). No row = enabled.
            try {
                $st = $conn->prepare('SELECT notifications_enabled FROM settings WHERE user_id = ? LIMIT 1');
                $st->bind_param('i', $receiver_id);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                if ($row && (int)$row['notifications_enabled'] === 0) return false;
            } catch (Throwable $ignored) {
                // settings table missing -> treat as enabled
            }

            $st = $conn->prepare(
                'INSERT INTO notifications (receiver_id, sender_id, type, post_id, message, is_read) VALUES (?, ?, ?, ?, ?, 0)'
            );
            $st->bind_param('iisis', $receiver_id, $sender_id, $type, $post_id, $message);
            $st->execute();
            return $st->affected_rows > 0;
        } catch (Throwable $e) {
            error_log('[SocialFlow] addNotification failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('removeNotification')) {
    /** Remove notifications matching receiver/sender/type/post (e.g. on unlike or unfollow). */
    function removeNotification($receiver_id, $sender_id, $type, $post_id = null): void
    {
        $conn = notify_conn();
        if (!$conn) return;
        $receiver_id = (int)$receiver_id;
        $sender_id   = (int)$sender_id;
        $type        = (string)$type;
        try {
            if ($post_id === null) {
                $st = $conn->prepare('DELETE FROM notifications WHERE receiver_id = ? AND sender_id = ? AND type = ? AND post_id IS NULL');
                $st->bind_param('iis', $receiver_id, $sender_id, $type);
            } else {
                $post_id = (int)$post_id;
                $st = $conn->prepare('DELETE FROM notifications WHERE receiver_id = ? AND sender_id = ? AND type = ? AND post_id = ?');
                $st->bind_param('iisi', $receiver_id, $sender_id, $type, $post_id);
            }
            $st->execute();
        } catch (Throwable $e) {
            error_log('[SocialFlow] removeNotification failed: ' . $e->getMessage());
        }
    }
}
