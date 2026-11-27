<?php
require_once dirname(__DIR__) . '/includes/app.php';

const NOTIF_PAGE_SIZE = 50;

// --- Unread count (polled by sf.js for the badge) -> always JSON, 401 when logged out ---
if (isset($_GET['count'])) {
    $_GET['ajax'] = '1'; // make require_login() answer with JSON instead of a redirect
    $logged_user_id = require_login(false); // background poll: not user activity
    $row = db_one('SELECT COUNT(*) AS unread FROM notifications WHERE receiver_id = ? AND is_read = 0', [$logged_user_id]);
    header('Cache-Control: no-store');
    json_response(['success' => true, 'unread' => (int) ($row['unread'] ?? 0)]);
}

require_once dirname(__DIR__) . '/includes/layout_app.php';
require_once dirname(__DIR__) . '/includes/social_lib.php';

$logged_user_id = require_login();
csrf_protect_post();

// --- POST: mark all as read ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (isset($_POST['mark_all_read'])) {
        $st = db_query('UPDATE notifications SET is_read = 1 WHERE receiver_id = ? AND is_read = 0', [$logged_user_id]);
        $n = $st instanceof mysqli_stmt ? $st->affected_rows : 0;
        if (is_ajax_request()) {
            json_response(['success' => true, 'marked' => $n]);
        }
        flash('success', $n > 0 ? 'All notifications marked as read' : 'Everything was already read');
    } elseif (is_ajax_request()) {
        json_response(['success' => false, 'error' => 'Unknown action.'], 400);
    }
    redirect(route('notifications'));
}

/** Token for the ?open link of one notification (derived from the session CSRF token, which never appears in a URL). */
function notif_open_token(int $id): string
{
    return substr(hash_hmac('sha256', 'notif-open|' . $id, csrf_token()), 0, 32);
}

/** Where a notification leads. */
function notif_target(array $n): string
{
    $sender = (int) $n['sender_id'];
    $senderOk = $sender > 0 && $n['first_name'] !== null;
    switch ($n['type']) {
        case 'like':
        case 'comment':
            if ((int) $n['post_id'] > 0) return route('post', ['id' => (int) $n['post_id']]);
            break;
        case 'message':
            if ($senderOk) return route('messages', ['user' => $sender]);
            break;
        case 'follow':
            if ($senderOk) return route('profile', ['id' => $sender]);
            break;
    }
    return '';
}

// --- GET ?open=ID&t=TOKEN: mark one as read, then go to its target ---
if (isset($_GET['open'])) {
    $openId = get_int('open');
    $n = $openId > 0 ? db_one(
        'SELECT n.id, n.type, n.sender_id, n.post_id, u.first_name
           FROM notifications n LEFT JOIN users u ON u.id = n.sender_id
          WHERE n.id = ? AND n.receiver_id = ? LIMIT 1',
        [$openId, $logged_user_id]
    ) : null;
    if (!$n) {
        flash('error', 'That notification is gone. It may have been removed when someone undid a like or follow.');
        redirect(route('notifications'));
    }
    // The per-item token keeps other sites from marking things read through a link.
    $t = $_GET['t'] ?? '';
    if (is_string($t) && $t !== '' && hash_equals(notif_open_token($openId), $t)) {
        db_query('UPDATE notifications SET is_read = 1 WHERE id = ? AND receiver_id = ?', [$openId, $logged_user_id]);
    }
    $to = notif_target($n);
    redirect($to !== '' ? $to : route('notifications'));
}

// --- Full list (paginated). LEFT JOIN so notifications from deleted users still show. ---
$page = min(10000, max(1, get_int('page', 1))); // cap: huge ?page= would overflow OFFSET into a float
$offset = ($page - 1) * NOTIF_PAGE_SIZE;
$notifications = db_all(
    "SELECT n.id, n.type, n.sender_id, n.post_id, n.message, n.is_read, n.created_at,
            u.first_name, u.last_name, up.profile_pic
       FROM notifications n
       LEFT JOIN users u ON n.sender_id = u.id
       LEFT JOIN user_profiles up ON up.user_id = u.id
      WHERE n.receiver_id = ?
      ORDER BY n.created_at DESC, n.id DESC
      LIMIT ? OFFSET ?",
    [$logged_user_id, NOTIF_PAGE_SIZE + 1, $offset]
);
$has_more = count($notifications) > NOTIF_PAGE_SIZE;
$notifications = array_slice($notifications, 0, NOTIF_PAGE_SIZE);
$unread_total = (int) (db_one('SELECT COUNT(*) AS c FROM notifications WHERE receiver_id = ? AND is_read = 0', [$logged_user_id])['c'] ?? 0);

// Group by day: Today / Yesterday / "Monday 24 November" (this year) / "24 November 2025".
// Use the database clock: created_at is written with MySQL NOW(), whose time zone can differ from PHP's.
$now = strtotime((string) (db_one('SELECT NOW() AS t')['t'] ?? '')) ?: time();
$today = date('Y-m-d', $now);
$yesterday = date('Y-m-d', $now - 86400);
$groups = [];
foreach ($notifications as $n) {
    $ts = $n['created_at'] ? strtotime((string) $n['created_at']) : 0;
    $day = $ts ? date('Y-m-d', $ts) : '';
    if ($day === $today) $label = 'Today';
    elseif ($day === $yesterday) $label = 'Yesterday';
    elseif ($ts && date('Y', $ts) === date('Y', $now)) $label = date('l j F', $ts);
    elseif ($ts) $label = date('j F Y', $ts);
    else $label = 'Earlier';
    $n['_ts'] = $ts;
    $groups[$label][] = $n;
}

function notif_time(int $ts, int $now): string
{
    if ($ts <= 0) return '';
    $d = $now - $ts;
    if (date('Y-m-d', $ts) === date('Y-m-d', $now)) {
        if ($d < 60) return 'Just now';
        if ($d < 3600) return floor($d / 60) . 'm ago';
        return floor($d / 3600) . 'h ago';
    }
    return date('H:i', $ts);
}

const NOTIF_ICONS = [
    'like' => 'bi-heart-fill', 'comment' => 'bi-chat-fill', 'follow' => 'bi-person-plus-fill', 'message' => 'bi-envelope-fill',
];

app_header('Notifications', 'notifications', [
    'aside' => function () use ($logged_user_id) { social_suggestions_panel($logged_user_id); },
    'msg_count_url' => route('messages', ['count' => 1]),
]);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Notifications</h1>
        <p><?= $unread_total > 0 ? ($unread_total === 1 ? '1 unread' : (int) $unread_total . ' unread') : 'You are all caught up.' ?></p>
    </div>
    <?php if ($unread_total > 0): ?>
    <form class="sf-pagehead__actions" method="post" action="<?= e(route('notifications')) ?>">
        <?= csrf_field() ?>
        <button class="sf-btn sf-btn--secondary sf-btn--sm" type="submit" name="mark_all_read" value="1"><i class="bi bi-check2-all" aria-hidden="true"></i>Mark all as read</button>
    </form>
    <?php endif; ?>
</header>

<?php if (!$notifications): ?>
    <?php if ($page > 1): ?>
    <div class="sf-empty">
        <div class="sf-empty__icon"><i class="bi bi-clock-history" aria-hidden="true"></i></div>
        <div class="sf-empty__title">No older notifications</div>
        <p>You have reached the end of your notifications.</p>
        <a class="sf-btn sf-btn--secondary" href="<?= e(route('notifications')) ?>">Back to the newest</a>
    </div>
    <?php else: ?>
    <div class="sf-empty">
        <div class="sf-empty__icon"><i class="bi bi-bell" aria-hidden="true"></i></div>
        <div class="sf-empty__title">Nothing here yet</div>
        <p>When people follow you, like or comment on your posts, or message you, it shows up here. Follow a few people to get things moving.</p>
        <a class="sf-btn sf-btn--primary" href="<?= e(route('search')) ?>">Find people</a>
    </div>
    <?php endif; ?>
<?php else: ?>
<div class="sf-stream sf-notifs">
    <?php foreach ($groups as $label => $items): ?>
    <section class="sf-stream__day" aria-label="<?= e($label) ?>">
        <h2 class="sf-stream__dayname"><?= e($label) ?></h2>
        <ol class="sf-stream__list">
        <?php foreach ($items as $n):
            $unread = (int) $n['is_read'] === 0;
            $known = $n['first_name'] !== null;
            $sender = $known ? social_full_name($n) : 'A deleted account';
            $msg = trim((string) $n['message']);
            if ($msg === '') {
                $msg = ['like' => 'liked your post', 'comment' => 'commented on your post', 'follow' => 'started following you', 'message' => 'sent you a message'][$n['type']] ?? 'did something';
            }
            if (!preg_match('/[.!?]$/u', $msg)) $msg .= '.';
            $target = notif_target($n);
            $href = $target !== '' ? route('notifications', ['open' => (int) $n['id'], 't' => notif_open_token((int) $n['id'])]) : '';
            $icon = NOTIF_ICONS[$n['type']] ?? 'bi-bell-fill';
            ?>
            <li class="sf-stream__item sf-notif sf-notif--<?= e($n['type']) ?><?= $unread ? ' is-unread' : '' ?>">
                <span class="sf-stream__node">
                    <?php if ($known): ?>
                        <img class="sf-avatar" src="<?= e(avatar_url($n['profile_pic'] ?? null)) ?>" alt="" width="28" height="28" loading="lazy">
                        <i class="bi <?= e($icon) ?> sf-notif__badge" aria-hidden="true"></i>
                    <?php else: ?>
                        <i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
                    <?php endif; ?>
                </span>
                <p class="sf-stream__text">
                    <?php if ($href !== ''): ?>
                    <a class="sf-notif__link" href="<?= e($href) ?>"><strong><?= e($sender) ?></strong> <?= e($msg) ?></a>
                    <?php else: ?>
                    <strong><?= e($sender) ?></strong> <?= e($msg) ?>
                    <?php endif; ?>
                    <time class="sf-stream__time" datetime="<?= e($n['_ts'] ? gmdate('c', $n['_ts']) : '') ?>"><?= e(notif_time((int) $n['_ts'], $now)) ?></time>
                </p>
                <?php if ($unread): ?><span class="sf-dot" role="img" aria-label="Unread"></span><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ol>
    </section>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($page > 1 || $has_more): ?>
<nav class="sf-btnrow sf-notifs__pager" aria-label="Notification pages">
    <?php if ($page > 1): ?>
        <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('notifications', $page > 2 ? ['page' => $page - 1] : [])) ?>"><i class="bi bi-arrow-up" aria-hidden="true"></i>Newer</a>
    <?php endif; ?>
    <?php if ($has_more): ?>
        <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('notifications', ['page' => $page + 1])) ?>"><i class="bi bi-arrow-down" aria-hidden="true"></i>Older</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?= social_script() ?>
<?php app_footer();
