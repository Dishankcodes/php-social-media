<?php
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

// Any admin role may view the dashboard (read-only page).
$adminRole = require_admin(['superadmin', 'editor', 'viewer']);

/** Run a COUNT-style query safely; returns 0 on failure (missing table etc.). */
function dash_count(string $sql, array $params = []): int
{
    try {
        $row = db_one($sql, $params);
        return $row ? (int) array_values($row)[0] : 0;
    } catch (Throwable $e) {
        error_log('[SocialFlow] dashboard count failed: ' . $e->getMessage());
        return 0;
    }
}

/** Run a GROUP BY query returning [key => count]; empty array on failure. */
function dash_group(string $sql): array
{
    $out = [];
    try {
        foreach (db_all($sql) as $r) {
            $out[strtolower((string) $r['k'])] = (int) $r['c'];
        }
    } catch (Throwable $e) {
        error_log('[SocialFlow] dashboard group failed: ' . $e->getMessage());
    }
    return $out;
}

/** Rows from a query, or [] when it fails (older installs). */
function dash_rows(string $sql, array $params = []): ?array
{
    try {
        return db_all($sql, $params);
    } catch (Throwable $e) {
        error_log('[SocialFlow] dashboard list failed: ' . $e->getMessage());
        return null;
    }
}

/** "27 Nov 2026", or "Today, 14:05" / "Yesterday, 09:12" for recent dates. */
function dash_when(?string $dt): string
{
    $ts = $dt ? strtotime($dt) : false;
    if (!$ts) {
        return '';
    }
    // Compare with the database clock: timestamps are written by MySQL, which may not run in UTC.
    static $now = null;
    if ($now === null) {
        try {
            $now = strtotime((string) (db_one('SELECT NOW() AS n')['n'] ?? '')) ?: time();
        } catch (Throwable $e) {
            $now = time();
        }
    }
    $day = date('Y-m-d', $ts);
    if ($day === date('Y-m-d', $now)) {
        return 'Today, ' . date('H:i', $ts);
    }
    if ($day === date('Y-m-d', $now - 86400)) {
        return 'Yesterday, ' . date('H:i', $ts);
    }
    return date('j M Y', $ts);
}

$fmt = fn(int $n): string => number_format($n);

// ---------------------------------------------------------------- numbers
$statusCounts = dash_group('SELECT status AS k, COUNT(*) AS c FROM users GROUP BY status');
$totalUsers = array_sum($statusCounts);
$todaySignups = dash_count('SELECT COUNT(*) FROM users WHERE created_at >= CURDATE()');

$postCounts = dash_group('SELECT status AS k, COUNT(*) AS c FROM posts GROUP BY status');
$published = $postCounts['published'] ?? 0;
$drafts = $postCounts['draft'] ?? 0;
$totalComments = dash_count('SELECT COUNT(*) FROM post_comments');
$totalFeedback = dash_count('SELECT COUNT(*) FROM feedback');

// Contact messages: count unread ones when the table tracks that, otherwise all of them.
$contact = null; // null = table missing
try {
    $cols = [];
    foreach (db_all('SHOW COLUMNS FROM contact_messages') as $c) {
        $cols[] = strtolower((string) $c['Field']);
    }
    if (in_array('is_read', $cols, true)) {
        $contact = ['n' => dash_count('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0'), 'label' => 'Unread contact messages'];
    } elseif (in_array('read_at', $cols, true)) {
        $contact = ['n' => dash_count('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL'), 'label' => 'Unread contact messages'];
    } else {
        $contact = ['n' => dash_count('SELECT COUNT(*) FROM contact_messages'), 'label' => 'Contact messages'];
    }
} catch (Throwable $e) {
    $contact = null; // contact_messages not installed: the tile is left out
}

// ---------------------------------------------------------------- lists
$recentUsers = dash_rows(
    'SELECT u.id, u.first_name, u.last_name, u.email, u.status, u.created_at, p.profile_pic
       FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
      ORDER BY u.created_at DESC, u.id DESC LIMIT 6'
);
$recentPosts = dash_rows(
    'SELECT p.id, p.content, p.status, p.created_at, u.first_name, u.last_name, pr.profile_pic
       FROM posts p
       LEFT JOIN users u ON u.id = p.user_id
       LEFT JOIN user_profiles pr ON pr.user_id = p.user_id
      ORDER BY p.created_at DESC, p.id DESC LIMIT 6'
);

/** Post text without the legacy "||MEDIA||path" suffix, plus whether it has media. */
function dash_post_text(?string $content): array
{
    $parts = explode('||MEDIA||', (string) $content, 2);
    $text = trim(preg_replace('/\s+/u', ' ', $parts[0]) ?? '');
    return [$text, trim($parts[1] ?? '') !== ''];
}

$statusBadge = ['active' => 'sf-badge--ok', 'suspended' => '', 'blocked' => 'sf-badge--danger'];
$isSuper = $adminRole === 'superadmin';

admin_header('Dashboard', 'dashboard');
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Dashboard</h1>
        <p>How members, posts and messages on <?= e(sf_site_name()) ?> stand right now.</p>
    </div>
</header>

<div class="sf-dash">
    <section class="sf-panel sf-dash__group" aria-labelledby="dash-members">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title" id="dash-members">Members</h2>
            <a class="sf-small" href="<?= e(route('admin_users')) ?>">Manage users</a>
        </div>
        <p class="sf-stat"><span class="sf-stat__num"><?= e($fmt($totalUsers)) ?></span><span class="sf-stat__label"><?= $todaySignups === 1 ? '1 joined today' : e($fmt($todaySignups)) . ' joined today' ?></span></p>
        <ul class="sf-dash__split">
            <li><a href="<?= e(route('admin_users', ['status' => 'active'])) ?>"><span class="sf-dash__n"><?= e($fmt($statusCounts['active'] ?? 0)) ?></span>Active</a></li>
            <li><a href="<?= e(route('admin_users', ['status' => 'suspended'])) ?>"><span class="sf-dash__n"><?= e($fmt($statusCounts['suspended'] ?? 0)) ?></span>Suspended</a></li>
            <li><a href="<?= e(route('admin_users', ['status' => 'blocked'])) ?>"><span class="sf-dash__n"><?= e($fmt($statusCounts['blocked'] ?? 0)) ?></span>Blocked</a></li>
        </ul>
    </section>

    <section class="sf-panel sf-dash__group" aria-labelledby="dash-posts">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title" id="dash-posts">Posts</h2>
            <a class="sf-small" href="<?= e(route('admin_posts')) ?>">Manage posts</a>
        </div>
        <p class="sf-stat"><span class="sf-stat__num"><?= e($fmt($published)) ?></span><span class="sf-stat__label">Published</span></p>
        <ul class="sf-dash__split">
            <li><a href="<?= e(route('admin_posts', ['status' => 'draft'])) ?>"><span class="sf-dash__n"><?= e($fmt($drafts)) ?></span><?= $drafts === 1 ? 'Draft' : 'Drafts' ?></a></li>
            <li><span><span class="sf-dash__n"><?= e($fmt($totalComments)) ?></span><?= $totalComments === 1 ? 'Comment' : 'Comments' ?></span></li>
        </ul>
    </section>

    <section class="sf-panel sf-dash__group" aria-labelledby="dash-inbox">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title" id="dash-inbox">Inbox</h2>
            <a class="sf-small" href="<?= e(route('admin_feedback')) ?>">Open inbox</a>
        </div>
        <p class="sf-stat"><span class="sf-stat__num"><?= e($fmt($totalFeedback)) ?></span><span class="sf-stat__label">Feedback reviews</span></p>
        <ul class="sf-dash__split">
            <?php if ($contact !== null): ?>
                <li><a href="<?= e(route('admin_feedback')) ?>"><span class="sf-dash__n<?= $contact['n'] > 0 && $contact['label'] !== 'Contact messages' ? ' sf-dash__n--new' : '' ?>"><?= e($fmt($contact['n'])) ?></span><?= e($contact['label']) ?></a></li>
            <?php else: ?>
                <li><span class="sf-muted">The contact form is not set up yet.</span></li>
            <?php endif; ?>
        </ul>
    </section>
</div>

<nav class="sf-btnrow sf-dash__shortcuts" aria-label="Shortcuts">
    <?php if ($drafts > 0): ?>
        <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('admin_posts', ['status' => 'draft'])) ?>"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Review drafts</a>
    <?php endif; ?>
    <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('admin_feedback')) ?>"><i class="bi bi-inbox" aria-hidden="true"></i>Read feedback</a>
    <?php if ($isSuper): ?>
        <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('admin_team')) ?>"><i class="bi bi-person-badge" aria-hidden="true"></i>Manage team</a>
        <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('admin_settings')) ?>"><i class="bi bi-sliders" aria-hidden="true"></i>Site settings</a>
    <?php endif; ?>
    <a class="sf-btn sf-btn--quiet sf-btn--sm" href="<?= e(route('home')) ?>"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>View public site</a>
</nav>

<div class="sf-dash__lists">
    <section class="sf-panel" aria-labelledby="dash-signups">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title" id="dash-signups">Recent sign-ups</h2>
            <a class="sf-small" href="<?= e(route('admin_users')) ?>">See all users</a>
        </div>
        <?php if ($recentUsers === null): ?>
            <p class="sf-alert sf-alert--error"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>Recent sign-ups could not be loaded. Reload the page; if it keeps failing, check the server error log.</span></p>
        <?php elseif (!$recentUsers): ?>
            <div class="sf-empty sf-empty--compact">
                <p class="sf-empty__title">No members yet</p>
                <p>New sign-ups show up here as soon as someone registers.</p>
                <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('register')) ?>">Open the sign-up page</a>
            </div>
        <?php else: ?>
            <ul class="sf-list">
                <?php foreach ($recentUsers as $u):
                    $name = trim($u['first_name'] . ' ' . $u['last_name']);
                    $st = strtolower((string) $u['status']); ?>
                    <li>
                        <img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($u['profile_pic'] ?? null)) ?>" alt="" loading="lazy">
                        <div class="sf-list__main">
                            <a class="sf-list__title" href="<?= e(route('admin_users', ['q' => $u['email']])) ?>"><?= e($name !== '' ? $name : $u['email']) ?></a>
                            <span class="sf-list__sub"><?= e($u['email']) ?></span>
                        </div>
                        <div class="sf-dash__meta">
                            <?php if ($st !== 'active'): ?><span class="sf-badge <?= e($statusBadge[$st] ?? '') ?>"><?= e(ucfirst($st)) ?></span><?php endif; ?>
                            <time datetime="<?= e($u['created_at']) ?>"><?= e(dash_when($u['created_at'])) ?></time>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="sf-panel" aria-labelledby="dash-posts-recent">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title" id="dash-posts-recent">Recent posts</h2>
            <a class="sf-small" href="<?= e(route('admin_posts')) ?>">See all posts</a>
        </div>
        <?php if ($recentPosts === null): ?>
            <p class="sf-alert sf-alert--error"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>Recent posts could not be loaded. Reload the page; if it keeps failing, check the server error log.</span></p>
        <?php elseif (!$recentPosts): ?>
            <div class="sf-empty sf-empty--compact">
                <p class="sf-empty__title">No posts yet</p>
                <p>Posts appear here once members start sharing. Invite a few people to get things going.</p>
                <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('admin_users')) ?>">See members</a>
            </div>
        <?php else: ?>
            <ul class="sf-list">
                <?php foreach ($recentPosts as $p):
                    [$text, $hasMedia] = dash_post_text($p['content']);
                    $author = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
                    if ($text === '') {
                        $text = $hasMedia ? 'Photo or video without text' : 'Empty post';
                    } ?>
                    <li>
                        <img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($p['profile_pic'] ?? null)) ?>" alt="" loading="lazy">
                        <div class="sf-list__main">
                            <span class="sf-list__title"><?= e($author !== '' ? $author : 'Deleted member') ?></span>
                            <span class="sf-list__sub"><?php if ($hasMedia): ?><i class="bi bi-image" aria-label="Has media"></i> <?php endif; ?><?= e(mb_substr($text, 0, 140)) ?></span>
                        </div>
                        <div class="sf-dash__meta">
                            <?php if (($p['status'] ?? '') === 'draft'): ?><span class="sf-badge">Draft</span><?php endif; ?>
                            <time datetime="<?= e($p['created_at']) ?>"><?= e(dash_when($p['created_at'])) ?></time>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php admin_footer();
