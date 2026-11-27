<?php
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

// --- Restrict access to logged-in admins (any role can view) ---
$loggedRole = require_admin(['superadmin', 'editor', 'viewer']); // superadmin / editor / viewer
$canManage = in_array($loggedRole, ['superadmin', 'editor'], true); // viewer is read-only

const ADMIN_USER_STATUSES = ['active', 'suspended', 'blocked'];
const ADMIN_USER_PAGE_SIZE = 50;

/** Run an optional cleanup statement; missing tables/columns on older installs are logged, not fatal. */
function admin_user_try(string $sql, array $params): void
{
    try {
        db_query($sql, $params);
    } catch (mysqli_sql_exception $e) {
        error_log('[SocialFlow] admin_user cleanup skipped (' . $sql . '): ' . $e->getMessage());
    }
}

/** Media path from legacy "text||MEDIA||uploads/x" content, or '' */
function admin_user_media(?string $content): string
{
    $parts = explode('||MEDIA||', (string) $content, 2);
    $m = trim($parts[1] ?? '');
    return admin_user_is_media_file($m) ? $m : '';
}

/** Only real uploaded media files may be deleted (never uploads/index.html etc.). */
function admin_user_is_media_file(string $p): bool
{
    return (bool) preg_match('~^uploads/[A-Za-z0-9_-]+\.(jpe?g|png|gif|webp|mp4|webm|ogg|ogv|mp3|wav|m4a|oga)$~i', $p);
}

/** "27 Nov 2026" (and ", 14:05" with $time). */
function admin_user_date(?string $dt, bool $time = false): string
{
    $ts = $dt ? strtotime($dt) : false;
    return $ts ? date($time ? 'j M Y, H:i' : 'j M Y', $ts) : '';
}

/** Count a single number; 0 when the table is missing on an older install. */
function admin_user_count(string $sql, array $params): int
{
    try {
        $row = db_one($sql, $params);
        return $row ? (int) array_values($row)[0] : 0;
    } catch (mysqli_sql_exception $e) {
        return 0;
    }
}

/**
 * Users matching an optional search and status, newest first.
 * Returns [rows, total]. Each row: id, first_name, last_name, email, status, created_at, profile_pic, post_count.
 */
function admin_user_list(string $search, string $status, int $limit, int $offset): array
{
    $where = [];
    $params = [];
    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ?)";
        array_push($params, $like, $like, $like, $like);
    }
    if (in_array($status, ADMIN_USER_STATUSES, true)) {
        $where[] = 'u.status = ?';
        $params[] = $status;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int) (db_one("SELECT COUNT(*) AS c FROM users u $whereSql", $params)['c'] ?? 0);
    $rows = db_all(
        "SELECT u.id, u.first_name, u.last_name, u.email, u.status, u.created_at, p.profile_pic,
                (SELECT COUNT(*) FROM posts WHERE posts.user_id = u.id) AS post_count
           FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
           $whereSql
          ORDER BY u.id DESC LIMIT ? OFFSET ?",
        array_merge($params, [$limit, $offset])
    );
    return [$rows, $total];
}

/** Shape a DB row for JSON (only what the table needs; avatar is a safe absolute URL). */
function admin_user_json_row(array $u): array
{
    return [
        'id' => (int) $u['id'],
        'first_name' => (string) $u['first_name'],
        'last_name' => (string) $u['last_name'],
        'email' => (string) $u['email'],
        'status' => (string) $u['status'],
        'created_at' => (string) $u['created_at'],
        'joined' => admin_user_date($u['created_at']),
        'posts' => (int) $u['post_count'],
        'avatar' => avatar_url($u['profile_pic'] ?? null),
    ];
}

// --- Handle AJAX actions (POST + CSRF; JSON responses) ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $action = post_str('action', 30);
    $user_id = post_int('user_id');

    if ($user_id <= 0) {
        json_response(['success' => false, 'error' => 'That user id is not valid. Reload the page and try again.'], 400);
    }

    if ($action === 'get_user') {
        $row = db_one(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.status, u.login_type, u.last_login_at, u.created_at,
                    p.bio, p.profile_pic
               FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
              WHERE u.id = ?',
            [$user_id]
        );
        if (!$row) {
            json_response(['success' => false, 'error' => 'This user no longer exists. Reload the list to refresh it.'], 404);
        }
        $recent = [];
        foreach (db_all('SELECT id, content, status, created_at FROM posts WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 5', [$user_id]) as $p) {
            $parts = explode('||MEDIA||', (string) $p['content'], 2);
            $text = trim(preg_replace('/\s+/u', ' ', $parts[0]) ?? '');
            $recent[] = [
                'id' => (int) $p['id'],
                'text' => mb_substr($text, 0, 160),
                'has_media' => trim($parts[1] ?? '') !== '',
                'status' => (string) $p['status'],
                'date' => admin_user_date($p['created_at']),
            ];
        }
        json_response(['success' => true, 'user' => [
            'id' => (int) $row['id'],
            'first_name' => (string) $row['first_name'],
            'last_name' => (string) $row['last_name'],
            'email' => (string) $row['email'],
            'status' => (string) $row['status'],
            'created_at' => (string) $row['created_at'],
            'joined' => admin_user_date($row['created_at'], true),
            'last_login' => admin_user_date($row['last_login_at'], true),
            'login_type' => $row['login_type'] === 'google' ? 'Google' : 'Email and password',
            'bio' => (string) ($row['bio'] ?? ''),
            'avatar' => avatar_url($row['profile_pic'] ?? null),
            'profile_url' => route('profile', ['id' => (int) $row['id']]),
            'counts' => [
                'posts' => admin_user_count('SELECT COUNT(*) FROM posts WHERE user_id = ?', [$user_id]),
                'comments' => admin_user_count('SELECT COUNT(*) FROM post_comments WHERE user_id = ?', [$user_id]),
                'followers' => admin_user_count('SELECT COUNT(*) FROM followers WHERE following_id = ?', [$user_id]),
                'following' => admin_user_count('SELECT COUNT(*) FROM followers WHERE follower_id = ?', [$user_id]),
            ],
            'recent_posts' => $recent,
        ]]);
    }

    if ($action === 'update_status') {
        if (!$canManage) {
            json_response(['success' => false, 'error' => 'Your viewer role can only look at members. Ask a superadmin to change your role.'], 403);
        }
        $new_status = post_str('status', 20);
        if (!in_array($new_status, ADMIN_USER_STATUSES, true)) {
            json_response(['success' => false, 'error' => 'Choose active, suspended or blocked.'], 400);
        }
        if (!db_one('SELECT id FROM users WHERE id = ?', [$user_id])) {
            json_response(['success' => false, 'error' => 'This user no longer exists. Reload the list to refresh it.'], 404);
        }
        db_query('UPDATE users SET status = ? WHERE id = ?', [$new_status, $user_id]);
        json_response(['success' => true, 'status' => $new_status]);
    }

    if ($action === 'delete_user') {
        if (!$canManage) {
            json_response(['success' => false, 'error' => 'Your viewer role can only look at members. Ask a superadmin to change your role.'], 403);
        }
        if (!db_one('SELECT id FROM users WHERE id = ?', [$user_id])) {
            json_response(['success' => false, 'error' => 'This user no longer exists. Reload the list to refresh it.'], 404);
        }

        // Collect files to remove after a successful commit.
        $files = [];
        $postIds = [];
        foreach (db_all('SELECT id, content FROM posts WHERE user_id = ?', [$user_id]) as $p) {
            $postIds[] = (int) $p['id'];
            $m = admin_user_media($p['content']);
            if ($m !== '')
                $files[] = $m;
        }
        try {
            $pp = db_one('SELECT profile_pic FROM user_profiles WHERE user_id = ?', [$user_id]);
            if ($pp && admin_user_is_media_file((string) ($pp['profile_pic'] ?? '')))
                $files[] = (string) $pp['profile_pic'];
        } catch (mysqli_sql_exception $e) {
            // user_profiles may not exist
        }

        try {
            $conn->begin_transaction();
            // Data attached to this user's posts
            foreach ($postIds as $pid) {
                admin_user_try('DELETE FROM post_likes WHERE post_id = ?', [$pid]);
                admin_user_try('DELETE FROM post_comments WHERE post_id = ?', [$pid]);
                admin_user_try('DELETE FROM notifications WHERE post_id = ?', [$pid]);
            }
            // The user's own activity elsewhere
            admin_user_try('DELETE FROM post_likes WHERE user_id = ?', [$user_id]);
            admin_user_try('DELETE FROM post_comments WHERE user_id = ?', [$user_id]);
            admin_user_try('DELETE FROM notifications WHERE receiver_id = ? OR sender_id = ?', [$user_id, $user_id]);
            admin_user_try('DELETE FROM messages WHERE sender_id = ? OR receiver_id = ?', [$user_id, $user_id]);
            admin_user_try('DELETE FROM followers WHERE follower_id = ? OR following_id = ?', [$user_id, $user_id]);
            admin_user_try('DELETE FROM settings WHERE user_id = ?', [$user_id]);
            // Keep feedback text but unlink it from the deleted person.
            admin_user_try("UPDATE feedback SET user_id = NULL, email = '' WHERE user_id = ?", [$user_id]);
            admin_user_try('DELETE FROM user_profiles WHERE user_id = ?', [$user_id]);
            db_query('DELETE FROM posts WHERE user_id = ?', [$user_id]);
            $stmt = db_query('DELETE FROM users WHERE id = ?', [$user_id]);
            $deleted = $stmt instanceof mysqli_stmt ? $stmt->affected_rows : 0;
            if ($deleted < 1) {
                $conn->rollback();
                json_response(['success' => false, 'error' => 'The user was not deleted. Reload the page and try again.'], 500);
            }
            $conn->commit();
        } catch (mysqli_sql_exception $e) {
            try {
                $conn->rollback();
            } catch (Throwable $ignored) {
            }
            error_log('[SocialFlow] admin_user delete failed: ' . $e->getMessage());
            json_response(['success' => false, 'error' => 'The user was not deleted because the database refused the change. Try again; if it keeps failing, check the server error log.'], 500);
        }

        foreach (array_unique($files) as $f) {
            delete_upload($f); // only touches files inside uploads/
        }
        json_response(['success' => true]);
    }

    json_response(['success' => false, 'error' => 'Unknown action.'], 400);
}

// --- Filters (shared by the page and the AJAX search) ---
$search = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], ADMIN_USER_STATUSES, true) ? $_GET['status'] : 'all';

// --- AJAX search (GET ?ajax=1&q=...&status=...) -> JSON array of users ---
if (isset($_GET['ajax'])) {
    [$rows] = admin_user_list($search, $statusFilter, ADMIN_USER_PAGE_SIZE, 0);
    json_response(array_map('admin_user_json_row', $rows));
}

// --- Page load ---
$counts = ['all' => 0, 'active' => 0, 'suspended' => 0, 'blocked' => 0];
foreach (db_all('SELECT status, COUNT(*) AS c FROM users GROUP BY status') as $r) {
    $k = strtolower((string) $r['status']);
    if (isset($counts[$k])) {
        $counts[$k] = (int) $r['c'];
    }
    $counts['all'] += (int) $r['c'];
}
[, $matching] = admin_user_list($search, $statusFilter, 1, 0);
$totalPages = max(1, (int) ceil($matching / ADMIN_USER_PAGE_SIZE));
$page = min(max(1, get_int('page', 1)), $totalPages);
[$users] = admin_user_list($search, $statusFilter, ADMIN_USER_PAGE_SIZE, ($page - 1) * ADMIN_USER_PAGE_SIZE);

$tabs = ['all' => 'All', 'active' => 'Active', 'suspended' => 'Suspended', 'blocked' => 'Blocked'];
$badgeClass = ['active' => 'sf-badge--ok', 'suspended' => '', 'blocked' => 'sf-badge--danger'];
$pageUrl = fn(array $extra = []) => route('admin_users', array_filter(
    ['status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search !== '' ? $search : null] + $extra,
    fn($v) => $v !== null && $v !== ''
));

admin_header('Users', 'users');
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Users</h1>
        <p><?= e(number_format($counts['all'])) ?> <?= $counts['all'] === 1 ? 'member' : 'members' ?>. Open a row's menu to see details or change their access.</p>
    </div>
</header>

<?php if (!$canManage): ?>
    <div class="sf-alert sf-alert--info" role="note">
        <i class="bi bi-eye" aria-hidden="true"></i>
        <div><strong>You have view-only access</strong>Your viewer role can look at members but not suspend, block or delete them. Ask a superadmin if you need that.</div>
    </div>
<?php endif; ?>

<div class="sf-adm-toolbar">
    <form class="sf-inputgroup sf-adm-search" role="search" method="get" action="<?= e(route('admin_users')) ?>" id="userSearchForm">
        <label class="sf-visually-hidden" for="searchInput">Search users by name or email</label>
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" class="sf-input" id="searchInput" name="q" value="<?= e($search) ?>" placeholder="Search by name or email" autocomplete="off">
        <?php if ($statusFilter !== 'all'): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
    </form>
    <nav aria-label="Filter by status">
        <ul class="sf-tabs sf-adm-tabs">
            <?php foreach ($tabs as $key => $label): ?>
                <li><a href="<?= e(route('admin_users', array_filter(['status' => $key !== 'all' ? $key : null, 'q' => $search !== '' ? $search : null]))) ?>"<?= $key === $statusFilter ? ' aria-current="page"' : '' ?> data-tab="<?= e($key) ?>"><?= e($label) ?> <span class="sf-badge" data-count="<?= e($key) ?>"><?= e(number_format($counts[$key])) ?></span></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
</div>

<div class="sf-table-wrap sf-adm-table">
    <table class="sf-table sf-adm-stack">
        <thead>
            <tr>
                <th scope="col">Member</th>
                <th scope="col">Email</th>
                <th scope="col">Status</th>
                <th scope="col">Joined</th>
                <th scope="col" class="sf-num">Posts</th>
                <th scope="col" class="sf-actions"><span class="sf-visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody id="userRows">
            <?php foreach ($users as $row):
                $uid = (int) $row['id'];
                $status = strtolower((string) ($row['status'] ?? ''));
                $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                if ($name === '') {
                    $name = (string) $row['email'];
                } ?>
                <tr data-id="<?= $uid ?>" data-status="<?= e($status) ?>" data-name="<?= e($name) ?>">
                    <td class="sf-adm-cell-person"><span class="sf-table__person"><img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($row['profile_pic'] ?? null)) ?>" alt="" loading="lazy"><button type="button" class="sf-adm-namebtn" data-act="view"><?= e($name) ?></button></span></td>
                    <td class="sf-adm-cell-email"><?= e($row['email']) ?></td>
                    <td class="sf-adm-cell-status"><span class="sf-badge <?= e($badgeClass[$status] ?? '') ?>"><?= e(ucfirst($status !== '' ? $status : 'unknown')) ?></span></td>
                    <td class="sf-adm-cell-meta" data-label="Joined"><time datetime="<?= e($row['created_at']) ?>"><?= e(admin_user_date($row['created_at'])) ?></time></td>
                    <td class="sf-num sf-adm-cell-meta" data-label="Posts"><?= (int) $row['post_count'] ?></td>
                    <td class="sf-actions">
                        <div class="sf-menuwrap">
                            <button type="button" class="sf-btn sf-btn--quiet sf-btn--icon sf-btn--sm" data-sf-menu aria-controls="um-<?= $uid ?>" aria-label="Actions for <?= e($name) ?>"><i class="bi bi-three-dots" aria-hidden="true"></i></button>
                            <div class="sf-menu" id="um-<?= $uid ?>" hidden>
                                <button type="button" class="sf-menu__item" data-act="view"><i class="bi bi-person-vcard" aria-hidden="true"></i>View details</button>
                                <?php if ($canManage): ?>
                                    <hr class="sf-menu__sep">
                                    <button type="button" class="sf-menu__item" data-act="status" data-status="active"<?= $status === 'active' ? ' hidden' : '' ?>><i class="bi bi-check-circle" aria-hidden="true"></i>Activate user</button>
                                    <button type="button" class="sf-menu__item" data-act="status" data-status="suspended"<?= $status === 'suspended' ? ' hidden' : '' ?>><i class="bi bi-pause-circle" aria-hidden="true"></i>Suspend user</button>
                                    <button type="button" class="sf-menu__item" data-act="status" data-status="blocked"<?= $status === 'blocked' ? ' hidden' : '' ?>><i class="bi bi-slash-circle" aria-hidden="true"></i>Block user</button>
                                    <hr class="sf-menu__sep">
                                    <button type="button" class="sf-menu__item sf-menu__item--danger" data-act="delete"><i class="bi bi-trash3" aria-hidden="true"></i>Delete user</button>
                                <?php else: ?>
                                    <p class="sf-menu__label">Your viewer role can't change members.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="sf-empty" id="userEmpty"<?= $users ? ' hidden' : '' ?>>
        <div class="sf-empty__icon"><i class="bi bi-people" aria-hidden="true"></i></div>
        <p class="sf-empty__title" id="userEmptyTitle"><?= $search !== '' ? 'No users match your search' : ($statusFilter !== 'all' ? 'No ' . e($statusFilter) . ' users' : 'No members yet') ?></p>
        <p id="userEmptyText"><?= $search !== '' ? 'Check the spelling, or search all members instead.' : ($statusFilter !== 'all' ? 'Nobody has this status right now. Members you change will show up here.' : 'People show up here once they create an account.') ?></p>
        <a class="sf-btn sf-btn--secondary" id="userEmptyBtn" href="<?= e(route('admin_users')) ?>"<?= $search === '' && $statusFilter === 'all' ? ' hidden' : '' ?>>Show all users</a>
    </div>
</div>

<div class="sf-adm-foot">
    <p class="sf-muted sf-small" id="listNote" aria-live="polite">
        <?php if ($matching > 0): ?>
            Showing <?= e(number_format(($page - 1) * ADMIN_USER_PAGE_SIZE + 1)) ?> to <?= e(number_format(($page - 1) * ADMIN_USER_PAGE_SIZE + count($users))) ?> of <?= e(number_format($matching)) ?>.
        <?php endif; ?>
    </p>
    <?php if ($totalPages > 1): ?>
        <nav class="sf-btnrow" aria-label="User pages" id="userPager">
            <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e($pageUrl(['page' => $page - 1])) ?>"<?= $page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '' ?>><i class="bi bi-chevron-left" aria-hidden="true"></i>Newer</a>
            <span class="sf-small sf-muted">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>
            <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e($pageUrl(['page' => $page + 1])) ?>"<?= $page >= $totalPages ? ' aria-disabled="true" tabindex="-1"' : '' ?>>Older<i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        </nav>
    <?php endif; ?>
</div>

<!-- User details drawer -->
<div class="offcanvas offcanvas-end sf-adm-drawer" tabindex="-1" id="userDrawer" aria-labelledby="userDrawerTitle">
    <div class="offcanvas-header">
        <h2 class="offcanvas-title sf-h3" id="userDrawerTitle">User details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close details"></button>
    </div>
    <div class="offcanvas-body" id="userDetails"></div>
</div>

<script>
(function () {
    'use strict';
    var CAN_MANAGE = <?= js($canManage) ?>;
    var ENDPOINT = <?= js(route('admin_users')) ?>;
    var PAGE_SIZE = <?= (int) ADMIN_USER_PAGE_SIZE ?>;
    var FILTER = <?= js($statusFilter) ?>;
    var STATUSES = ['active', 'suspended', 'blocked'];
    var BADGE = { active: 'sf-badge--ok', suspended: '', blocked: 'sf-badge--danger' };
    var VERB = { active: ['Activate user', 'User activated'], suspended: ['Suspend user', 'User suspended'], blocked: ['Block user', 'User blocked'] };
    var ICON = { active: 'bi-check-circle', suspended: 'bi-pause-circle', blocked: 'bi-slash-circle' };

    var tbody = document.getElementById('userRows');
    var empty = document.getElementById('userEmpty');
    var note = document.getElementById('listNote');
    var pager = document.getElementById('userPager');
    var input = document.getElementById('searchInput');

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = String(text);
        return n;
    }
    function icon(name) { var i = el('i', 'bi ' + name); i.setAttribute('aria-hidden', 'true'); return i; }
    function cap(s) { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1); }
    function fullName(u) { var n = ((u.first_name || '') + ' ' + (u.last_name || '')).trim(); return n || u.email || ''; }
    function errorOf(xhr, fallback) { return (xhr && xhr.responseJSON && xhr.responseJSON.error) || fallback; }

    function badge(status) {
        return el('span', 'sf-badge ' + (BADGE[status] || ''), cap(status || 'unknown'));
    }
    function menuItem(text, iconName, act, extraCls) {
        var b = el('button', 'sf-menu__item' + (extraCls ? ' ' + extraCls : ''));
        b.type = 'button';
        b.setAttribute('data-act', act);
        b.appendChild(icon(iconName));
        b.appendChild(document.createTextNode(text));
        return b;
    }

    // Build one table row with DOM methods only (no HTML strings from data).
    function renderRow(u) {
        var id = parseInt(u.id, 10) || 0;
        var status = String(u.status || '').toLowerCase();
        var name = fullName(u);
        var tr = el('tr');
        tr.setAttribute('data-id', id);
        tr.setAttribute('data-status', status);
        tr.setAttribute('data-name', name);

        var td = el('td', 'sf-adm-cell-person');
        var person = el('span', 'sf-table__person');
        var img = el('img', 'sf-avatar sf-avatar--sm'); img.alt = ''; img.loading = 'lazy'; img.src = u.avatar || '';
        var nb = el('button', 'sf-adm-namebtn', name); nb.type = 'button'; nb.setAttribute('data-act', 'view');
        person.appendChild(img); person.appendChild(nb); td.appendChild(person); tr.appendChild(td);

        tr.appendChild(el('td', 'sf-adm-cell-email', u.email || ''));
        td = el('td', 'sf-adm-cell-status'); td.appendChild(badge(status)); tr.appendChild(td);
        td = el('td', 'sf-adm-cell-meta'); td.setAttribute('data-label', 'Joined');
        var t = el('time', null, u.joined || ''); t.dateTime = u.created_at || ''; td.appendChild(t); tr.appendChild(td);
        td = el('td', 'sf-num sf-adm-cell-meta', parseInt(u.posts, 10) || 0); td.setAttribute('data-label', 'Posts'); tr.appendChild(td);

        td = el('td', 'sf-actions');
        var wrap = el('div', 'sf-menuwrap');
        var btn = el('button', 'sf-btn sf-btn--quiet sf-btn--icon sf-btn--sm');
        btn.type = 'button';
        btn.setAttribute('data-sf-menu', '');
        btn.setAttribute('aria-controls', 'um-' + id);
        btn.setAttribute('aria-label', 'Actions for ' + name);
        btn.appendChild(icon('bi-three-dots'));
        var menu = el('div', 'sf-menu'); menu.id = 'um-' + id; menu.hidden = true;
        menu.appendChild(menuItem('View details', 'bi-person-vcard', 'view'));
        if (CAN_MANAGE) {
            menu.appendChild(el('hr', 'sf-menu__sep'));
            STATUSES.forEach(function (s) {
                var it = menuItem(VERB[s][0], ICON[s], 'status');
                it.setAttribute('data-status', s);
                it.hidden = s === status;
                menu.appendChild(it);
            });
            menu.appendChild(el('hr', 'sf-menu__sep'));
            menu.appendChild(menuItem('Delete user', 'bi-trash3', 'delete', 'sf-menu__item--danger'));
        } else {
            menu.appendChild(el('p', 'sf-menu__label', "Your viewer role can't change members."));
        }
        wrap.appendChild(btn); wrap.appendChild(menu); td.appendChild(wrap); tr.appendChild(td);
        return tr;
    }

    function setEmpty(show, searching) {
        empty.hidden = !show;
        if (!show) return;
        document.getElementById('userEmptyTitle').textContent = searching ? 'No users match your search' : 'No users here';
        document.getElementById('userEmptyText').textContent = searching ? 'Check the spelling, or search all members instead.' : 'Nobody has this status right now. Members you change will show up here.';
        document.getElementById('userEmptyBtn').hidden = false;
    }

    function bumpCount(status, delta) {
        [status, 'all'].forEach(function (k) {
            var b = document.querySelector('[data-count="' + k + '"]');
            if (!b) return;
            var n = (parseInt(b.textContent.replace(/[^0-9]/g, ''), 10) || 0) + delta;
            b.textContent = String(Math.max(0, n));
        });
    }

    // ---- live search (debounced; newest request wins)
    var timer = null, seq = 0;
    function search(q) {
        var my = ++seq;
        var url = ENDPOINT + '?ajax=1&q=' + encodeURIComponent(q) + (FILTER !== 'all' ? '&status=' + encodeURIComponent(FILTER) : '');
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then(function (list) {
                if (my !== seq) return;
                list = Array.isArray(list) ? list : [];
                tbody.textContent = '';
                list.forEach(function (u) { tbody.appendChild(renderRow(u)); });
                SF.initMenus(tbody);
                setEmpty(list.length === 0, q !== '');
                if (pager) pager.hidden = true;
                note.textContent = list.length >= PAGE_SIZE
                    ? 'Showing the first ' + PAGE_SIZE + ' matches. Add more of the name or email to narrow them down.'
                    : (list.length ? 'Showing ' + list.length + (list.length === 1 ? ' match.' : ' matches.') : '');
                try {
                    var u = new URL(window.location.href);
                    if (q) u.searchParams.set('q', q); else u.searchParams.delete('q');
                    u.searchParams.delete('page');
                    history.replaceState(null, '', u.toString());
                } catch (err) { /* old browser: URL stays as it was */ }
            })
            .catch(function () { if (my === seq) SF.toast('Search did not finish. Check your connection and type again.', 'error'); });
    }
    input.addEventListener('input', function () {
        var q = input.value.trim();
        clearTimeout(timer);
        timer = setTimeout(function () { search(q); }, 300);
    });
    document.getElementById('userSearchForm').addEventListener('submit', function (ev) {
        ev.preventDefault();
        clearTimeout(timer);
        search(input.value.trim());
    });

    // ---- details drawer
    var drawerEl = document.getElementById('userDrawer');
    var details = document.getElementById('userDetails');
    function fact(dl, label, value) {
        dl.appendChild(el('dt', null, label));
        dl.appendChild(el('dd', null, value));
    }
    function showDetails(u) {
        details.textContent = '';
        var head = el('div', 'sf-adm-profile');
        var img = el('img', 'sf-avatar sf-avatar--lg'); img.alt = ''; img.src = u.avatar || '';
        var names = el('div', 'sf-grow');
        names.appendChild(el('p', 'sf-name sf-adm-profile__name', fullName(u)));
        names.appendChild(el('p', 'sf-muted sf-small sf-adm-profile__email', u.email || ''));
        names.appendChild(badge(String(u.status || '').toLowerCase()));
        head.appendChild(img); head.appendChild(names);
        details.appendChild(head);

        if (u.bio) details.appendChild(el('p', 'sf-usertext sf-adm-profile__bio', u.bio));

        var c = u.counts || {};
        var stats = el('ul', 'sf-adm-minis');
        [['posts', 'Posts'], ['comments', 'Comments'], ['followers', 'Followers'], ['following', 'Following']].forEach(function (p) {
            var li = el('li');
            li.appendChild(el('span', 'sf-adm-minis__n', parseInt(c[p[0]], 10) || 0));
            li.appendChild(el('span', 'sf-muted sf-xs', p[1]));
            stats.appendChild(li);
        });
        details.appendChild(stats);

        var dl = el('dl', 'sf-adm-facts');
        fact(dl, 'Joined', u.joined || 'Unknown');
        fact(dl, 'Last login', u.last_login || 'Never');
        fact(dl, 'Signs in with', u.login_type || 'Unknown');
        details.appendChild(dl);

        details.appendChild(el('h3', 'sf-adm-drawer__title', 'Recent posts'));
        var posts = Array.isArray(u.recent_posts) ? u.recent_posts : [];
        if (!posts.length) {
            details.appendChild(el('p', 'sf-muted sf-small', 'No posts yet.'));
        } else {
            var ul = el('ul', 'sf-list sf-adm-drawer__posts');
            posts.forEach(function (p) {
                var li = el('li');
                var main = el('div', 'sf-list__main');
                var text = p.text || (p.has_media ? 'Photo or video without text' : 'Empty post');
                main.appendChild(el('p', 'sf-adm-drawer__text', text));
                var meta = el('span', 'sf-list__sub', p.date || '');
                main.appendChild(meta);
                li.appendChild(main);
                if (p.status === 'draft') li.appendChild(el('span', 'sf-badge', 'Draft'));
                ul.appendChild(li);
            });
            details.appendChild(ul);
        }
        var more = el('div', 'sf-btnrow sf-adm-drawer__actions');
        var a = el('a', 'sf-btn sf-btn--secondary sf-btn--sm');
        a.href = u.profile_url || '#';
        a.target = '_blank';
        a.rel = 'noopener';
        a.appendChild(icon('bi-box-arrow-up-right'));
        a.appendChild(document.createTextNode('Open profile page'));
        more.appendChild(a);
        var pa = el('a', 'sf-btn sf-btn--quiet sf-btn--sm', 'See their posts');
        pa.href = <?= js(route('admin_posts')) ?> + '?q=' + encodeURIComponent(u.email || '');
        more.appendChild(pa);
        details.appendChild(more);
    }
    function openDetails(id) {
        details.textContent = '';
        details.appendChild(el('span', 'sf-skel sf-skel--circle'));
        details.appendChild(el('span', 'sf-skel'));
        details.appendChild(el('span', 'sf-skel'));
        bootstrap.Offcanvas.getOrCreateInstance(drawerEl).show();
        $.ajax({ url: ENDPOINT, method: 'POST', dataType: 'json', data: { action: 'get_user', user_id: id } })
            .done(function (res) {
                if (res && res.success && res.user) { showDetails(res.user); return; }
                details.textContent = (res && res.error) || 'This user could not be loaded. Reload the page and try again.';
            })
            .fail(function (xhr) {
                details.textContent = errorOf(xhr, 'The details did not load. Check your connection and try again.');
            });
    }

    // ---- status and delete
    function applyStatus(tr, status) {
        var old = tr.getAttribute('data-status');
        tr.setAttribute('data-status', status);
        var cell = tr.querySelector('.sf-adm-cell-status');
        cell.textContent = '';
        cell.appendChild(badge(status));
        tr.querySelectorAll('[data-act="status"]').forEach(function (b) { b.hidden = b.getAttribute('data-status') === status; });
        bumpCount(old, -1);
        bumpCount(status, 1);
        if (FILTER !== 'all' && FILTER !== status) tr.remove();
        if (!tbody.children.length) setEmpty(true, input.value.trim() !== '');
    }
    function changeStatus(tr, status) {
        var id = parseInt(tr.getAttribute('data-id'), 10);
        var name = tr.getAttribute('data-name') || 'this user';
        var ask = Promise.resolve(true);
        if (status === 'suspended') {
            ask = SF.confirm(name + ' is signed out now and cannot log in until you activate them again. Their posts stay visible.', 'Suspend user', { title: 'Suspend ' + name + '?', danger: false });
        } else if (status === 'blocked') {
            ask = SF.confirm(name + ' is signed out now and cannot log in until you activate them again.', 'Block user', { title: 'Block ' + name + '?' });
        }
        ask.then(function (yes) {
            if (!yes) return;
            $.ajax({ url: ENDPOINT, method: 'POST', dataType: 'json', data: { action: 'update_status', user_id: id, status: status } })
                .done(function (res) {
                    if (res && res.success) { applyStatus(tr, status); SF.toast(VERB[status][1]); }
                    else SF.toast((res && res.error) || 'The status did not change. Reload the page and try again.', 'error');
                })
                .fail(function (xhr) { SF.toast(errorOf(xhr, 'The status did not change. Check your connection and try again.'), 'error'); });
        });
    }
    function deleteUser(tr) {
        var id = parseInt(tr.getAttribute('data-id'), 10);
        var name = tr.getAttribute('data-name') || 'this user';
        SF.confirm('Their posts, comments, likes, messages and follows are removed too. This cannot be undone.', 'Delete user', { title: 'Delete ' + name + '?' })
            .then(function (yes) {
                if (!yes) return;
                $.ajax({ url: ENDPOINT, method: 'POST', dataType: 'json', data: { action: 'delete_user', user_id: id } })
                    .done(function (res) {
                        if (res && res.success) {
                            bumpCount(tr.getAttribute('data-status'), -1);
                            tr.remove();
                            if (!tbody.children.length) setEmpty(true, input.value.trim() !== '');
                            SF.toast('User deleted');
                        } else {
                            SF.toast((res && res.error) || 'The user was not deleted. Reload the page and try again.', 'error');
                        }
                    })
                    .fail(function (xhr) { SF.toast(errorOf(xhr, 'The user was not deleted. Check your connection and try again.'), 'error'); });
            });
    }

    tbody.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-act]');
        if (!b) return;
        var tr = b.closest('tr');
        if (!tr) return;
        var act = b.getAttribute('data-act');
        if (act === 'view') openDetails(parseInt(tr.getAttribute('data-id'), 10));
        else if (act === 'status' && CAN_MANAGE) changeStatus(tr, b.getAttribute('data-status'));
        else if (act === 'delete' && CAN_MANAGE) deleteUser(tr);
    });
})();
</script>
<?php admin_footer();
