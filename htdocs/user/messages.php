<?php
/**
 * user/messages.php — one-to-one messages.
 *
 *   GET  messages.php                     conversation list (and, on desktop, an empty chat pane)
 *   GET  messages.php?user=N              open (or start) the conversation with member N; marks their messages read
 *   GET  messages.php?count=1             JSON {success, unread}: total unread messages (badge poller, read-only)
 *   GET  messages.php?user=N&after=ID&poll=1
 *                                         JSON {success, messages: [...]}: messages newer than ID (read-only)
 *   POST messages.php?user=N  message=…   send (PRG for forms; JSON {success, message} for fetch)
 *   POST messages.php?user=N  mark_read=1 JSON {success}: mark N's messages to me as read (used while polling)
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';

const MSG_MAX_LEN = 2000;
const MSG_HISTORY_LIMIT = 100;
const MSG_INACTIVE_STATUS = ['blocked', 'suspended', 'banned', 'deleted'];
const MSG_INACTIVE_STATUS_SQL = "('blocked','suspended','banned','deleted')";

// ---------------------------------------------------------------- JSON: unread badge (read-only, no activity touch)
if (isset($_GET['count']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $uidCount = require_login(false);
    $row = db_one('SELECT COUNT(*) AS c FROM messages WHERE receiver_id = ? AND is_read = 0', [$uidCount]);
    json_response(['success' => true, 'unread' => (int) ($row['c'] ?? 0)]);
}

$isPoll = isset($_GET['poll']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
$user_id = require_login(!$isPoll);
csrf_protect_post();

$user = db_one("SELECT id, first_name, last_name, email, status FROM users WHERE id = ? LIMIT 1", [$user_id]);
if (!$user) {
    logout_all();
    redirect(route('login'));
}
$suspended = ($user['status'] === 'suspended');

/** "Today", "Yesterday", "14 Mar" or "14 Mar 2024". */
function msg_day_label($datetime): string
{
    $ts = strtotime((string) $datetime);
    if ($ts === false) {
        return '';
    }
    if ($ts >= strtotime('today')) {
        return 'Today';
    }
    if ($ts >= strtotime('yesterday')) {
        return 'Yesterday';
    }
    return date('Y', $ts) === date('Y') ? date('j M', $ts) : date('j M Y', $ts);
}

/** Short time for the conversation list: "14:05", "Yesterday", "14 Mar". */
function msg_list_time($datetime): string
{
    $ts = $datetime ? strtotime((string) $datetime) : false;
    if ($ts === false) {
        return '';
    }
    return $ts >= strtotime('today') ? date('H:i', $ts) : msg_day_label($datetime);
}

/** One message as the JSON shape the page script renders (text is set with textContent). */
function msg_json(array $m, int $me): array
{
    $ts = strtotime((string) $m['created_at']) ?: time();
    return [
        'id'   => (int) $m['id'],
        'mine' => (int) $m['sender_id'] === $me,
        'text' => (string) $m['message'],
        'time' => date('H:i', $ts),
        'day'  => msg_day_label($m['created_at']),
        'iso'  => date('c', $ts),
    ];
}

// ---------------------------------------------------------------- the person on the other side (?user=N)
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
            'id'       => (int) $row_h['id'],
            'name'     => trim($row_h['first_name'] . ' ' . ($row_h['last_name'] ?? '')),
            'pic'      => $row_h['profile_pic'],
            'can_send' => !in_array(strtolower((string) $row_h['status']), MSG_INACTIVE_STATUS, true),
        ];
    }
}
if (!$header_user) {
    $selected_user_id = 0;
}

// ---------------------------------------------------------------- POST: send a message, or mark read
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $ajax = is_ajax_request();

    if (isset($_POST['mark_read'])) {
        if ($header_user) {
            db_query(
                "UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0",
                [$selected_user_id, $user_id]
            );
            db_query(
                "UPDATE notifications SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND type = 'message' AND is_read = 0",
                [$user_id, $selected_user_id]
            );
        }
        json_response(['success' => (bool) $header_user]);
    }

    $back = $selected_user_id ? route('messages', ['user' => $selected_user_id]) : route('messages');
    $raw  = isset($_POST['message']) && is_string($_POST['message']) ? trim($_POST['message']) : '';
    $error = null;

    if ($suspended) {
        $error = 'Your account is suspended, so you cannot send messages. Contact the site team if you think this is a mistake.';
    } elseif (!$header_user) {
        $error = 'That conversation does not exist. Choose someone from your messages or start a new one.';
    } elseif (!$header_user['can_send']) {
        $error = 'This account is unavailable, so it cannot receive messages.';
    } elseif ($raw === '') {
        $error = 'The message is empty. Type something, then send it.';
    } elseif (mb_strlen($raw) > MSG_MAX_LEN) {
        $error = 'The message is ' . mb_strlen($raw) . ' characters long. Shorten it to ' . MSG_MAX_LEN . ' or split it into two messages.';
    } elseif (!rate_limit('send_message', 30, 60)) {
        $error = 'You sent 30 messages in the last minute. Wait a moment, then send this one again.';
    }

    if ($error !== null) {
        if ($ajax) {
            json_response(['success' => false, 'error' => $error], 422);
        }
        flash('msg_error', $error);
        flash('msg_draft', mb_substr($raw, 0, MSG_MAX_LEN));
        redirect($back);
    }

    db_query(
        "INSERT INTO messages (sender_id, receiver_id, message, is_read) VALUES (?, ?, ?, 0)",
        [$user_id, $selected_user_id, $raw]
    );
    $newId = (int) db()->insert_id;
    // Notify the receiver, but keep at most one unread "message" notification per sender.
    $hasUnread = db_one(
        "SELECT id FROM notifications WHERE receiver_id = ? AND sender_id = ? AND type = 'message' AND is_read = 0 LIMIT 1",
        [$selected_user_id, $user_id]
    );
    if (!$hasUnread) {
        require_once dirname(__DIR__) . '/includes/notify.php';
        addNotification($selected_user_id, $user_id, 'message', null, 'sent you a message');
    }

    if ($ajax) {
        $m = db_one('SELECT id, sender_id, message, created_at FROM messages WHERE id = ?', [$newId]);
        json_response(['success' => true, 'message' => msg_json($m, $user_id)]);
    }
    redirect($back);
}

// ---------------------------------------------------------------- JSON: new messages in the open chat (read-only)
if ($isPoll) {
    if (!$header_user) {
        json_response(['success' => false, 'error' => 'Conversation not found'], 404);
    }
    $after = max(0, get_int('after'));
    $rows = db_all(
        "SELECT id, sender_id, message, created_at
           FROM messages
          WHERE id > ?
            AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
          ORDER BY id ASC
          LIMIT 50",
        [$after, $user_id, $selected_user_id, $selected_user_id, $user_id]
    );
    json_response(['success' => true, 'messages' => array_map(fn($m) => msg_json($m, $user_id), $rows)]);
}

// ---------------------------------------------------------------- open a chat: mark read, load history
$chat_messages = [];
if ($selected_user_id) {
    db_query(
        "UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0",
        [$selected_user_id, $user_id]
    );
    // Reading the chat also clears its "sent you a message" notification, so both badges agree.
    db_query(
        "UPDATE notifications SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND type = 'message' AND is_read = 0",
        [$user_id, $selected_user_id]
    );
    $chat_messages = db_all(
        "SELECT id, sender_id, message, created_at FROM (
             SELECT id, sender_id, message, created_at
               FROM messages
              WHERE (sender_id = ? AND receiver_id = ?)
                 OR (sender_id = ? AND receiver_id = ?)
              ORDER BY id DESC
              LIMIT " . MSG_HISTORY_LIMIT . "
         ) recent
         ORDER BY id ASC",
        [$user_id, $selected_user_id, $selected_user_id, $user_id]
    );
}

// ---------------------------------------------------------------- conversation list (people you've messaged)
$conversations = db_all(
    "SELECT u.id, u.first_name, u.last_name, up.profile_pic,
            m.id AS last_id, m.sender_id AS last_sender, m.message AS last_msg, m.created_at AS last_time
       FROM (
             SELECT IF(sender_id = ?, receiver_id, sender_id) AS other_id, MAX(id) AS last_id
               FROM messages
              WHERE sender_id = ? OR receiver_id = ?
              GROUP BY other_id
            ) t
       JOIN messages m ON m.id = t.last_id
       JOIN users u ON u.id = t.other_id
       LEFT JOIN user_profiles up ON up.user_id = u.id
      WHERE u.id <> ?
        AND (u.status IS NULL OR u.status NOT IN " . MSG_INACTIVE_STATUS_SQL . ")
      ORDER BY m.created_at DESC, m.id DESC
      LIMIT 200",
    [$user_id, $user_id, $user_id, $user_id]
);
$unreadBySender = [];
foreach (db_all('SELECT sender_id, COUNT(*) AS c FROM messages WHERE receiver_id = ? AND is_read = 0 GROUP BY sender_id', [$user_id]) as $r) {
    $unreadBySender[(int) $r['sender_id']] = (int) $r['c'];
}

// A brand-new conversation (no messages yet) still gets a row at the top of the list.
$selectedInList = false;
foreach ($conversations as $c) {
    if ((int) $c['id'] === $selected_user_id) {
        $selectedInList = true;
        break;
    }
}

// People you follow, for the "New message" picker.
$following = db_all(
    "SELECT u.id, u.first_name, u.last_name, up.profile_pic
       FROM followers f
       JOIN users u ON u.id = f.following_id
       LEFT JOIN user_profiles up ON up.user_id = u.id
      WHERE f.follower_id = ? AND u.id <> ?
        AND (u.status IS NULL OR u.status NOT IN " . MSG_INACTIVE_STATUS_SQL . ")
      GROUP BY u.id, u.first_name, u.last_name, up.profile_pic
      ORDER BY u.first_name, u.last_name
      LIMIT 500",
    [$user_id, $user_id]
);

$msg_error = flash('msg_error');
$msg_draft = (string) (flash('msg_draft') ?? '');
$can_send  = $header_user && !$suspended && $header_user['can_send'];
$lastId    = $chat_messages ? (int) end($chat_messages)['id'] : 0;

app_header($header_user ? $header_user['name'] . ' | Messages' : 'Messages', 'messages', [
    'wide' => true,
    'body_class' => 'sf-msgpage',
    'msg_count_url' => route('messages', ['count' => 1]),
]);
?>
<div class="sf-panel sf-panel--flush sf-chat sf-chatbox<?= $header_user ? ' is-open' : '' ?>" id="chat"
     data-user="<?= (int) $selected_user_id ?>"
     data-last-id="<?= (int) $lastId ?>"
     data-poll-url="<?= $header_user ? e(route('messages', ['user' => $selected_user_id, 'poll' => 1])) : '' ?>"
     data-send-url="<?= $header_user ? e(route('messages', ['user' => $selected_user_id])) : '' ?>">

    <section class="sf-chat__list" aria-labelledby="msg-title">
        <div class="sf-chatbox__head">
            <h1 id="msg-title">Messages</h1>
            <button type="button" class="sf-btn sf-btn--primary sf-btn--sm" data-bs-toggle="modal" data-bs-target="#newMessage">
                <i class="bi bi-pencil-square" aria-hidden="true"></i>New message
            </button>
        </div>
<?php if ($conversations || $header_user): ?>
        <div class="sf-chatbox__filter">
            <div class="sf-inputgroup">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="sf-input" id="convoFilter" placeholder="Filter conversations" aria-label="Filter conversations" autocomplete="off">
            </div>
        </div>
        <ul class="sf-chatbox__convos" id="convoList">
<?php if ($header_user && !$selectedInList): ?>
            <li>
                <a class="sf-convo" href="<?= e(route('messages', ['user' => $header_user['id']])) ?>" aria-current="page">
                    <img class="sf-avatar sf-avatar--md" src="<?= e(avatar_url($header_user['pic'])) ?>" alt="" width="44" height="44">
                    <span class="sf-convo__main">
                        <span class="sf-convo__top"><span class="sf-convo__name"><?= e($header_user['name']) ?></span></span>
                        <span class="sf-convo__preview" data-convo-preview>New conversation</span>
                    </span>
                </a>
            </li>
<?php endif; ?>
<?php foreach ($conversations as $c):
    $cid = (int) $c['id'];
    $unread = $cid === $selected_user_id ? 0 : ($unreadBySender[$cid] ?? 0);
    $name = trim($c['first_name'] . ' ' . ($c['last_name'] ?? ''));
    $preview = ((int) $c['last_sender'] === $user_id ? 'You: ' : '') . preg_replace('/\s+/u', ' ', (string) $c['last_msg']);
?>
            <li>
                <a class="sf-convo<?= $unread ? ' is-unread' : '' ?>" href="<?= e(route('messages', ['user' => $cid])) ?>"<?= $cid === $selected_user_id ? ' aria-current="page"' : '' ?>>
                    <img class="sf-avatar sf-avatar--md" src="<?= e(avatar_url($c['profile_pic'] ?? null)) ?>" alt="" width="44" height="44">
                    <span class="sf-convo__main">
                        <span class="sf-convo__top">
                            <span class="sf-convo__name"><?= e($name) ?></span>
                            <time class="sf-convo__time" datetime="<?= e(date('c', strtotime((string) $c['last_time']) ?: time())) ?>"><?= e(msg_list_time($c['last_time'])) ?></time>
                        </span>
                        <span class="sf-convo__bottom">
                            <span class="sf-convo__preview"<?= $cid === $selected_user_id ? ' data-convo-preview' : '' ?>><?= e(mb_substr($preview, 0, 140)) ?></span>
                            <?php if ($unread): ?><span class="sf-dot" aria-hidden="true"></span><span class="sf-visually-hidden"><?= (int) $unread ?> unread</span><?php endif; ?>
                        </span>
                    </span>
                </a>
            </li>
<?php endforeach; ?>
        </ul>
        <p class="sf-chatbox__nomatch sf-muted sf-small" id="convoNoMatch" hidden>No conversation matches that name. Clear the filter or start a new message.</p>
<?php else: ?>
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-chat" aria-hidden="true"></i></div>
            <p class="sf-empty__title">No conversations yet</p>
            <p>Start one with someone you follow, or open a profile and choose Message.</p>
            <button type="button" class="sf-btn sf-btn--primary" data-bs-toggle="modal" data-bs-target="#newMessage">New message</button>
        </div>
<?php endif; ?>
    </section>

    <section class="sf-chat__pane" aria-label="<?= $header_user ? e('Conversation with ' . $header_user['name']) : 'Conversation' ?>">
<?php if ($header_user): ?>
        <header class="sf-chatbox__bar">
            <a class="sf-btn sf-btn--quiet sf-btn--icon sf-chatbox__back" href="<?= e(route('messages')) ?>" aria-label="Back to conversations">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
            </a>
            <a class="sf-row sf-chatbox__who" href="<?= e(route('profile', ['id' => $header_user['id']])) ?>">
                <img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($header_user['pic'])) ?>" alt="" width="32" height="32">
                <span class="sf-name sf-truncate"><?= e($header_user['name']) ?></span>
            </a>
        </header>

<?php if ($suspended): ?>
        <div class="sf-alert sf-alert--info sf-chatbox__notice" role="note"><i class="bi bi-info-circle" aria-hidden="true"></i><div>Your account is suspended. You can read messages but cannot send new ones.</div></div>
<?php elseif (!$header_user['can_send']): ?>
        <div class="sf-alert sf-alert--info sf-chatbox__notice" role="note"><i class="bi bi-info-circle" aria-hidden="true"></i><div>This account is unavailable, so it cannot receive messages.</div></div>
<?php endif; ?>

        <div class="sf-chat__log" id="chatLog" tabindex="0" aria-label="Messages" aria-live="polite">
<?php if (!$chat_messages): ?>
            <div class="sf-empty sf-chatbox__start" id="chatEmpty">
                <div class="sf-empty__icon"><i class="bi bi-emoji-smile" aria-hidden="true"></i></div>
                <p class="sf-empty__title">Start the conversation</p>
                <p>Messages between you and <?= e($header_user['name']) ?> will appear here. Write the first one below.</p>
            </div>
<?php endif; ?>
            <div class="sf-bubbles" id="bubbles">
<?php
$lastDay = '';
foreach ($chat_messages as $m):
    $mj = msg_json($m, $user_id);
    if ($mj['day'] !== $lastDay):
        $lastDay = $mj['day']; ?>
                <span class="sf-bubble__day" data-day="<?= e($mj['day']) ?>"><?= e($mj['day']) ?></span>
<?php endif; ?>
                <div class="sf-bubble sf-bubble--<?= $mj['mine'] ? 'me' : 'them' ?>" data-id="<?= (int) $mj['id'] ?>"><?= e($mj['text']) ?></div>
                <time class="sf-bubble__meta" datetime="<?= e($mj['iso']) ?>"><?= e($mj['time']) ?></time>
<?php endforeach; ?>
            </div>
        </div>

        <form class="sf-chat__form" id="chatForm" method="post" action="<?= e(route('messages', ['user' => $header_user['id']])) ?>">
            <?= csrf_field() ?>
            <label class="sf-visually-hidden" for="chatInput">Message to <?= e($header_user['name']) ?></label>
            <div class="sf-grow">
                <textarea class="sf-textarea" id="chatInput" name="message" rows="1" data-autogrow
                          maxlength="<?= MSG_MAX_LEN ?>" placeholder="Write a message" required
                          aria-describedby="chatHint<?= $msg_error ? ' chatError' : '' ?>"<?= $msg_error ? ' aria-invalid="true"' : '' ?>
                          <?= $can_send ? '' : 'disabled' ?>><?= e($msg_draft) ?></textarea>
                <p class="sf-chatbox__hint sf-xs sf-muted" id="chatHint">Enter sends, Shift+Enter adds a new line.</p>
<?php if ($msg_error): ?>
                <p class="sf-error" id="chatError" role="alert"><?= e($msg_error) ?></p>
<?php endif; ?>
            </div>
            <button type="submit" class="sf-btn sf-btn--primary" id="chatSend"<?= $can_send ? '' : ' disabled' ?>>
                <i class="bi bi-send" aria-hidden="true"></i><span>Send</span>
            </button>
        </form>
<?php else: ?>
        <div class="sf-empty sf-chatbox__start">
            <div class="sf-empty__icon"><i class="bi bi-chat-dots" aria-hidden="true"></i></div>
            <p class="sf-empty__title">Choose a conversation</p>
            <p>Pick someone from the list, or start a new message with someone you follow.</p>
            <button type="button" class="sf-btn sf-btn--secondary" data-bs-toggle="modal" data-bs-target="#newMessage">New message</button>
        </div>
<?php endif; ?>
    </section>
</div>

<div class="modal fade" id="newMessage" tabindex="-1" aria-labelledby="newMessageTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sf-picker">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="newMessageTitle">New message</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
<?php if ($following): ?>
            <div class="sf-picker__search">
                <label class="sf-label" for="pickerFilter">Search people you follow</label>
                <div class="sf-inputgroup">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" class="sf-input" id="pickerFilter" placeholder="Name" autocomplete="off">
                </div>
            </div>
            <div class="modal-body">
                <ul class="sf-picker__list" id="pickerList">
<?php foreach ($following as $f):
    $fname = trim($f['first_name'] . ' ' . ($f['last_name'] ?? '')); ?>
                    <li>
                        <a class="sf-convo" href="<?= e(route('messages', ['user' => (int) $f['id']])) ?>">
                            <img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($f['profile_pic'] ?? null)) ?>" alt="" width="32" height="32">
                            <span class="sf-convo__name"><?= e($fname) ?></span>
                        </a>
                    </li>
<?php endforeach; ?>
                </ul>
                <p class="sf-muted sf-small" id="pickerNoMatch" hidden>Nobody you follow matches that name. To message someone else, open their profile and choose Message.</p>
            </div>
<?php else: ?>
            <div class="modal-body">
                <div class="sf-empty sf-picker__empty">
                    <div class="sf-empty__icon"><i class="bi bi-people" aria-hidden="true"></i></div>
                    <p class="sf-empty__title">You don't follow anyone yet</p>
                    <p>Follow people to message them from here. You can also open any profile and choose Message.</p>
                    <a class="sf-btn sf-btn--primary" href="<?= e(route('search')) ?>">Find people</a>
                </div>
            </div>
<?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    function filterList(input, items, noMatch) {
        if (!input) return;
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase(), shown = 0;
            items.forEach(function (li) {
                var hit = q === '' || li.textContent.toLowerCase().indexOf(q) !== -1;
                li.hidden = !hit;
                if (hit) shown++;
            });
            if (noMatch) noMatch.hidden = shown !== 0;
        });
    }
    filterList(document.getElementById('convoFilter'),
        Array.prototype.slice.call(document.querySelectorAll('#convoList > li')),
        document.getElementById('convoNoMatch'));
    filterList(document.getElementById('pickerFilter'),
        Array.prototype.slice.call(document.querySelectorAll('#pickerList > li')),
        document.getElementById('pickerNoMatch'));
    var picker = document.getElementById('newMessage');
    if (picker) document.body.appendChild(picker); // modals must sit outside the app grid to stack above it
    if (picker) picker.addEventListener('shown.bs.modal', function () {
        var f = document.getElementById('pickerFilter');
        if (f) f.focus();
    });

    var chat = document.getElementById('chat');
    var log = document.getElementById('chatLog');
    var bubbles = document.getElementById('bubbles');
    var form = document.getElementById('chatForm');
    var input = document.getElementById('chatInput');
    var sendBtn = document.getElementById('chatSend');
    if (!chat || !log || !bubbles) return;

    function scrollDown() { log.scrollTop = log.scrollHeight; }
    scrollDown();

    var lastId = parseInt(chat.getAttribute('data-last-id'), 10) || 0;
    var seen = {};
    bubbles.querySelectorAll('[data-id]').forEach(function (b) { seen[b.getAttribute('data-id')] = true; });
    function lastDay() {
        var days = bubbles.querySelectorAll('[data-day]');
        return days.length ? days[days.length - 1].getAttribute('data-day') : '';
    }

    /** Append one message ({id, mine, text, time, day, iso}); returns false when it was already shown. */
    function addMessage(m) {
        if (seen[m.id]) return false;
        seen[m.id] = true;
        lastId = Math.max(lastId, m.id);
        var empty = document.getElementById('chatEmpty');
        if (empty) empty.remove();
        if (m.day && m.day !== lastDay()) {
            var d = document.createElement('span');
            d.className = 'sf-bubble__day';
            d.setAttribute('data-day', m.day);
            d.textContent = m.day;
            bubbles.appendChild(d);
        }
        var b = document.createElement('div');
        b.className = 'sf-bubble sf-bubble--' + (m.mine ? 'me' : 'them');
        b.setAttribute('data-id', String(m.id));
        b.textContent = m.text;
        var t = document.createElement('time');
        t.className = 'sf-bubble__meta';
        t.setAttribute('datetime', m.iso || '');
        t.textContent = m.time;
        bubbles.appendChild(b);
        bubbles.appendChild(t);
        var preview = document.querySelector('[data-convo-preview]');
        if (preview) preview.textContent = (m.mine ? 'You: ' : '') + m.text.replace(/\s+/g, ' ').slice(0, 140);
        return true;
    }

    var sendUrl = chat.getAttribute('data-send-url');
    var pollUrl = chat.getAttribute('data-poll-url');

    if (form && input && sendUrl && window.fetch && window.FormData) {
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) {
                ev.preventDefault();
                if (form.requestSubmit) form.requestSubmit(); else form.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
        var sending = false;
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (sending || input.disabled) return;
            if (input.value.trim() === '') {
                SF.toast('The message is empty. Type something, then send it.', 'error');
                input.focus();
                return;
            }
            sending = true;
            sendBtn.disabled = true;
            fetch(sendUrl, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
                .then(function (d) {
                    if (d && d.success && d.message) {
                        addMessage(d.message);
                        input.value = '';
                        SF.autogrow(form);
                        input.removeAttribute('aria-invalid');
                        var err = document.getElementById('chatError');
                        if (err) err.remove();
                        scrollDown();
                    } else {
                        SF.toast((d && d.error) || 'The message was not sent. Check your connection, then send it again.', 'error');
                    }
                })
                .catch(function () { SF.toast('The message was not sent. Check your connection, then send it again.', 'error'); })
                .then(function () { sending = false; sendBtn.disabled = false; input.focus(); });
        });
    }

    // Light polling for new messages in the open chat (read-only GET, every 10s while the tab is visible).
    if (pollUrl && window.fetch) {
        var busy = false, stopped = false;
        var markUrl = sendUrl;
        var tick = function () {
            if (busy || stopped || document.hidden) return;
            busy = true;
            fetch(pollUrl + '&after=' + encodeURIComponent(lastId), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store'
            })
                .then(function (r) {
                    if (r.status === 401 || r.status === 403 || r.status === 404) { stopped = true; return null; }
                    return r.ok ? r.json() : null;
                })
                .then(function (d) {
                    if (!d || !d.success || !d.messages) return;
                    var nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 80;
                    var fromThem = false;
                    d.messages.forEach(function (m) { if (addMessage(m) && !m.mine) fromThem = true; });
                    if (fromThem) {
                        if (nearBottom) scrollDown();
                        var body = new FormData();
                        body.append('mark_read', '1');
                        fetch(markUrl, { method: 'POST', body: body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                            .catch(function () { /* stays unread; marked on next open */ });
                    }
                })
                .catch(function () { /* offline: try again next tick */ })
                .then(function () { busy = false; });
        };
        setInterval(tick, 10000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
    }

    if (input && !input.disabled && window.matchMedia('(min-width: 768px)').matches) input.focus();
})();
</script>
<?php app_footer();
