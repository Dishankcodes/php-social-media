<?php
/**
 * feed_lib.php — posts, likes, comments and the thread markup, shared by user/feed.php,
 * user/post.php and user/profile.php. Load after app.php:
 *
 *   require_once dirname(__DIR__) . '/includes/feed_lib.php';
 *
 * ---------------------------------------------------------------------------------------
 * PUBLIC API (keep these signatures stable — other pages call them)
 *
 *   feed_fetch_posts(int $viewerId, array $filters = [], ?bool &$hasMore = null): array
 *       Posts the viewer is allowed to see, newest first, ready for feed_render_post().
 *       $filters:
 *         'author_id'      => ?int   only this author's posts (null = everyone visible)
 *         'page'           => int    1-based page (FEED_PAGE_SIZE per page)
 *         'per_page'       => int    optional, 1..50
 *         'include_drafts' => bool   also return drafts — only honoured when author_id is the viewer
 *       Privacy: own posts always; other authors must be active (not blocked/suspended), the
 *       post must be published, and authors in privacy_mode 'private' are visible to followers only.
 *       $hasMore (by reference) is set to true when another page exists.
 *
 *   feed_render_post(array $post, int $viewerId, array $opts = []): string
 *       One <li class="sf-post"> for an <ol class="sf-thread">. $post is a row from
 *       feed_fetch_posts() / feed_fetch_post(). $opts:
 *         'comments' => 'preview' (default: latest 2 + "View all" link) | 'all' | 'none'
 *         'new'      => bool  add sf-post--new (the slide-in moment)
 *         'single'   => bool  the post page: comment form always open, delete returns to the feed
 *
 *   feed_client_script(): string
 *       The <script> tag that wires likes, comments, edit, delete, share, drafts and the
 *       composer. Echo it once on any page that renders posts (before app_footer()).
 *       Every action POSTs to route('post') (user/post.php), which calls feed_handle_action().
 *
 *   feed_people_you_may_know(int $viewerId, int $limit = 4): array  +  feed_render_suggestions()
 *       Real active users the viewer does not follow yet, friends-of-friends first.
 *
 * Storage note: post media is stored inside posts.content as "text||MEDIA||uploads/file.ext"
 * (kept for compatibility with the admin posts page). User text can never contain the
 * delimiter (it is stripped on save) and media paths are validated on render.
 */

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/notify.php';

const FEED_MEDIA_DELIM = '||MEDIA||';
const FEED_POST_MAX    = 5000;
const FEED_COMMENT_MAX = 1000;
const FEED_PAGE_SIZE   = 20;
const FEED_PREVIEW_COMMENTS = 2;
/** Users with these statuses are hidden from everyone else. */
const FEED_HIDDEN_STATUS_SQL = "('blocked','suspended','banned','deleted')";

// ======================================================================= content + media

/** Split stored content into [text, mediaPath|null]. Invalid/external media paths are dropped. */
function feed_split_content(?string $content): array
{
    $parts = explode(FEED_MEDIA_DELIM, (string) $content, 2);
    $text = $parts[0];
    $media = isset($parts[1]) ? trim($parts[1]) : '';
    return [$text, feed_valid_media_path($media) ? $media : null];
}

/** Only local files directly inside uploads/ are accepted (no URLs, no traversal). */
function feed_valid_media_path(?string $p): bool
{
    if (!$p || strlen($p) > 255) return false;
    if (!preg_match('~^uploads/[^/\\\\?#:<>"\'\x00-\x1f]+$~u', $p)) return false;
    return !str_contains($p, '..');
}

/** Extension -> [kind, mime]. */
function feed_media_info(string $path): ?array
{
    $map = [
        'jpg' => ['image', 'image/jpeg'], 'jpeg' => ['image', 'image/jpeg'], 'png' => ['image', 'image/png'],
        'gif' => ['image', 'image/gif'], 'webp' => ['image', 'image/webp'],
        'mp4' => ['video', 'video/mp4'], 'webm' => ['video', 'video/webm'], 'ogv' => ['video', 'video/ogg'],
        'ogg' => ['video', 'video/ogg'], // legacy uploads: rendered as <video>, which also plays ogg audio
        'mp3' => ['audio', 'audio/mpeg'], 'wav' => ['audio', 'audio/wav'], 'm4a' => ['audio', 'audio/mp4'],
        'oga' => ['audio', 'audio/ogg'],
    ];
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return $map[$ext] ?? null;
}

/** Absolute URL of a stored media path: media_url() for normal names, encoded URL for legacy names. */
function feed_media_src(string $path): string
{
    // A file that was deleted from uploads/ would only show as a broken image: render no media instead.
    if (!feed_valid_media_path($path) || !is_file(PUBLIC_ROOT . '/' . $path)) return '';
    $u = media_url($path);
    if ($u !== '') return $u;
    return feed_valid_media_path($path) ? url('uploads/' . rawurlencode(substr($path, 8))) : '';
}

/** <figure class="sf-post__media"> for a post's media ('' when there is none / invalid). */
function feed_render_media(?string $path, string $authorName = ''): string
{
    if (!$path || !feed_valid_media_path($path)) return '';
    $info = feed_media_info($path);
    $src = feed_media_src($path);
    if (!$info || $src === '') return '';
    [$kind, $mime] = $info;
    if ($kind === 'image') {
        $alt = $authorName !== '' ? 'Photo shared by ' . $authorName : 'Shared photo';
        return '<figure class="sf-post__media"><img src="' . e($src) . '" alt="' . e($alt) . '" loading="lazy"></figure>';
    }
    if ($kind === 'video') {
        return '<figure class="sf-post__media"><video controls preload="metadata" playsinline><source src="' . e($src) . '" type="' . e($mime) . '"></video></figure>';
    }
    return '<figure class="sf-post__media sf-post__media--audio"><audio controls preload="metadata"><source src="' . e($src) . '" type="' . e($mime) . '"></audio></figure>';
}

/** Store an uploaded audio file (save_upload() in app.php only handles images/videos). */
function feed_save_audio(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['error' => 'The upload did not finish. Try attaching the file again.'];
    if ($file['size'] <= 0 || $file['size'] > UPLOAD_MAX_BYTES) {
        return ['error' => 'File must be under ' . round(UPLOAD_MAX_BYTES / 1048576) . ' MB.'];
    }
    if (!is_uploaded_file($file['tmp_name'])) return ['error' => 'Invalid upload.'];
    $mime = feed_detect_mime($file['tmp_name']);
    $audio = [
        'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav',
        'audio/wave' => 'wav', 'audio/vnd.wave' => 'wav', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a',
        'audio/m4a' => 'm4a', 'audio/ogg' => 'oga',
    ];
    if (!isset($audio[$mime])) return ['error' => 'Only MP3, WAV, M4A or OGG audio is allowed.'];
    $dir = PUBLIC_ROOT . '/uploads';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) return ['error' => 'Upload folder missing.'];
    $name = 'post_' . bin2hex(random_bytes(8)) . '.' . $audio[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return ['error' => 'Could not save file.'];
    @chmod($dir . '/' . $name, 0644);
    return ['path' => 'uploads/' . $name, 'type' => 'audio'];
}

function feed_detect_mime(string $tmp): string
{
    if (class_exists('finfo')) return (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    if (function_exists('mime_content_type')) return mime_content_type($tmp) ?: '';
    return '';
}

/** Validate + save the optional post media upload. Returns ['path'=>?string] or ['error'=>string]. */
function feed_handle_media_upload(?array $file): array
{
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) return ['path' => null];
    if (is_array($file['error'])) return ['error' => 'Attach one file at a time.'];
    if ($file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])
        && str_starts_with(feed_detect_mime($file['tmp_name']), 'audio/')) {
        $r = feed_save_audio($file);
    } else {
        $r = save_upload($file, 'post', true);
    }
    return isset($r['error']) ? ['error' => $r['error']] : ['path' => $r['path']];
}

/** Delete a post's media file (only files inside uploads/). */
function feed_delete_media(?string $media): void
{
    if (!$media) return;
    if (preg_match('~^uploads/[A-Za-z0-9_.-]+$~', $media)) {
        delete_upload($media);
        return;
    }
    // Legacy file names (spaces etc.): unlink only if it is really inside uploads/.
    $dir = realpath(PUBLIC_ROOT . '/uploads');
    $full = realpath(PUBLIC_ROOT . '/' . $media);
    if ($dir && $full && str_starts_with($full, $dir . DIRECTORY_SEPARATOR) && is_file($full)) @unlink($full);
}

/** Clean user text: strip the media delimiter and control characters, trim, cap length. */
function feed_clean_text(string $text, int $max): string
{
    $text = str_replace(FEED_MEDIA_DELIM, '', $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return mb_substr(trim($text), 0, $max);
}

// ======================================================================= time

/** The database clock (timestamps are written by MySQL, so compare with MySQL's NOW()). */
function feed_db_now(): int
{
    static $now = null;
    if ($now === null) {
        $row = db_one('SELECT NOW() AS n');
        $now = $row ? (int) strtotime($row['n']) : time();
    }
    return $now;
}

/** Short relative time: "Just now", "5m", "3h", "Yesterday", "Mar 4", "Mar 4, 2024". */
function feed_time_ago(?string $datetime): string
{
    $t = $datetime ? strtotime($datetime) : false;
    if (!$t) return '';
    $now = feed_db_now();
    $d = max(0, $now - $t);
    if ($d < 60) return 'Just now';
    if ($d < 3600) return floor($d / 60) . 'm';
    if ($d < 86400 && date('Y-m-d', $t) === date('Y-m-d', $now)) return floor($d / 3600) . 'h';
    if (date('Y-m-d', $t) === date('Y-m-d', $now - 86400)) return 'Yesterday';
    if ($d < 86400) return floor($d / 3600) . 'h';
    if (date('Y', $t) === date('Y', $now)) return date('M j', $t);
    return date('M j, Y', $t);
}

function feed_time_tag(?string $datetime): string
{
    $t = $datetime ? strtotime($datetime) : false;
    if (!$t) return '';
    return '<time datetime="' . e(date('Y-m-d\TH:i:s', $t)) . '" title="' . e(date('j F Y, H:i', $t)) . '">' . e(feed_time_ago($datetime)) . '</time>';
}

// ======================================================================= privacy + queries

/**
 * SQL condition: may viewer ? see posts written by "$alias.user_id"?
 * Own posts always; posts of users whose privacy_mode is 'private' only when
 * the viewer follows them. Bind feed_privacy_params($uid) for its placeholders.
 */
function feed_privacy_sql(string $alias = 'p'): string
{
    return "($alias.user_id = ?
             OR NOT EXISTS (SELECT 1 FROM settings ps WHERE ps.user_id = $alias.user_id AND ps.privacy_mode = 'private')
             OR EXISTS (SELECT 1 FROM followers pf WHERE pf.follower_id = ? AND pf.following_id = $alias.user_id))";
}

function feed_privacy_params(int $uid): array
{
    return [$uid, $uid];
}

/** Columns every post row carries (needs "posts p JOIN users u", "LEFT JOIN user_profiles up"). */
function feed_post_columns(): string
{
    return "p.id, p.user_id, p.content, p.status, p.created_at, p.updated_at,
            u.first_name, u.last_name, up.profile_pic,
            (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count,
            (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) AS comment_count";
}

/**
 * Posts the viewer may see, newest first, with likes/comments attached. See the API notes at the top.
 */
function feed_fetch_posts(int $viewerId, array $filters = ['author_id' => null, 'page' => 1, 'include_drafts' => false], ?bool &$hasMore = null): array
{
    $authorId = isset($filters['author_id']) && $filters['author_id'] !== null ? (int) $filters['author_id'] : null;
    $page = min(10000, max(1, (int) ($filters['page'] ?? 1))); // cap: a huge page would overflow OFFSET
    $perPage = min(50, max(1, (int) ($filters['per_page'] ?? FEED_PAGE_SIZE)));
    $drafts = !empty($filters['include_drafts']) && $authorId !== null && $authorId === $viewerId;

    $where = [];
    $params = [];
    if ($authorId !== null) {
        $where[] = 'p.user_id = ?';
        $params[] = $authorId;
    }
    if ($drafts) {
        $where[] = "(p.status = 'published' OR (p.status = 'draft' AND p.user_id = ?))";
        $params[] = $viewerId;
    } else {
        $where[] = "p.status = 'published'";
    }
    $where[] = "(p.user_id = ? OR u.status NOT IN " . FEED_HIDDEN_STATUS_SQL . ")";
    $params[] = $viewerId;
    $where[] = feed_privacy_sql('p');
    $params = array_merge($params, feed_privacy_params($viewerId));

    $rows = db_all(
        'SELECT ' . feed_post_columns() . '
           FROM posts p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN user_profiles up ON up.user_id = p.user_id
          WHERE ' . implode(' AND ', $where) . '
          ORDER BY p.created_at DESC, p.id DESC
          LIMIT ? OFFSET ?',
        array_merge($params, [$perPage + 1, ($page - 1) * $perPage])
    );
    $hasMore = count($rows) > $perPage;
    return feed_attach_extras(array_slice($rows, 0, $perPage), $viewerId);
}

/** One post the viewer may see (published, or a draft of their own), with extras; null otherwise. */
function feed_fetch_post(int $postId, int $viewerId): ?array
{
    if ($postId <= 0) return null;
    $rows = db_all(
        'SELECT ' . feed_post_columns() . '
           FROM posts p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN user_profiles up ON up.user_id = p.user_id
          WHERE p.id = ?
            AND (p.status = \'published\' OR p.user_id = ?)
            AND (p.user_id = ? OR u.status NOT IN ' . FEED_HIDDEN_STATUS_SQL . ')
            AND ' . feed_privacy_sql('p'),
        array_merge([$postId, $viewerId, $viewerId], feed_privacy_params($viewerId))
    );
    $rows = feed_attach_extras($rows, $viewerId);
    return $rows[0] ?? null;
}

/** Minimal row for permission checks: a published post (or own draft) the viewer may see. */
function feed_get_visible_post(int $postId, int $uid): ?array
{
    if ($postId <= 0) return null;
    return db_one(
        "SELECT p.id, p.user_id, p.status, p.content FROM posts p JOIN users u ON u.id = p.user_id
          WHERE p.id = ? AND (p.status = 'published' OR p.user_id = ?)
            AND (p.user_id = ? OR u.status NOT IN " . FEED_HIDDEN_STATUS_SQL . ")
            AND " . feed_privacy_sql('p'),
        array_merge([$postId, $uid, $uid], feed_privacy_params($uid))
    );
}

/** The viewer's own drafts, newest first. */
function feed_fetch_drafts(int $viewerId): array
{
    $rows = db_all(
        'SELECT ' . feed_post_columns() . '
           FROM posts p JOIN users u ON u.id = p.user_id LEFT JOIN user_profiles up ON up.user_id = p.user_id
          WHERE p.user_id = ? AND p.status = \'draft\'
          ORDER BY p.created_at DESC, p.id DESC LIMIT 50',
        [$viewerId]
    );
    return feed_attach_extras($rows, $viewerId);
}

function feed_count_drafts(int $viewerId): int
{
    return (int) (db_one("SELECT COUNT(*) AS c FROM posts WHERE user_id = ? AND status = 'draft'", [$viewerId])['c'] ?? 0);
}

function feed_like_count(int $postId): int
{
    return (int) (db_one('SELECT COUNT(*) AS cnt FROM post_likes WHERE post_id = ?', [$postId])['cnt'] ?? 0);
}

function feed_comment_count(int $postId): int
{
    return (int) (db_one('SELECT COUNT(*) AS cnt FROM post_comments WHERE post_id = ?', [$postId])['cnt'] ?? 0);
}

/**
 * Add 'liked' (bool) and 'comments' (list, oldest first) to each post row. Two queries total.
 * Comments by hidden (blocked/suspended) users are left out, except the viewer's own.
 */
function feed_attach_extras(array $posts, int $uid): array
{
    if (!$posts) return $posts;
    $ids = array_map(fn($p) => (int) $p['id'], $posts);
    $in = implode(',', array_fill(0, count($ids), '?'));

    $liked = [];
    foreach (db_all("SELECT post_id FROM post_likes WHERE user_id = ? AND post_id IN ($in)", array_merge([$uid], $ids)) as $r) {
        $liked[(int) $r['post_id']] = true;
    }
    $comments = [];
    $rows = db_all(
        "SELECT c.id, c.post_id, c.user_id, c.comment, c.created_at, u.first_name, u.last_name, up.profile_pic
           FROM post_comments c
           JOIN users u ON u.id = c.user_id
           LEFT JOIN user_profiles up ON up.user_id = c.user_id
          WHERE c.post_id IN ($in) AND (c.user_id = ? OR u.status NOT IN " . FEED_HIDDEN_STATUS_SQL . ")
          ORDER BY c.created_at ASC, c.id ASC",
        array_merge($ids, [$uid])
    );
    foreach ($rows as $r) {
        $comments[(int) $r['post_id']][] = $r;
    }
    foreach ($posts as &$p) {
        $p['liked'] = isset($liked[(int) $p['id']]);
        $p['comments'] = $comments[(int) $p['id']] ?? [];
        $p['comment_count'] = count($p['comments']);
    }
    unset($p);
    return $posts;
}

// ======================================================================= rendering

function feed_person_name(array $row): string
{
    $n = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    return $n !== '' ? $n : 'Former member';
}

/** True when the post text was changed after it was published (posts.updated_at moved on). */
function feed_is_edited(array $post): bool
{
    if (($post['status'] ?? '') !== 'published' || empty($post['updated_at']) || empty($post['created_at'])) return false;
    return strtotime($post['updated_at']) > strtotime($post['created_at']);
}

function feed_render_comment(array $c, int $viewerId, int $postOwnerId): string
{
    $cid = (int) $c['id'];
    $name = feed_person_name($c);
    $profile = route('profile', ['id' => (int) $c['user_id']]);
    $canDelete = (int) $c['user_id'] === $viewerId || $postOwnerId === $viewerId;
    ob_start(); ?>
<li class="sf-comment" data-comment-id="<?= $cid ?>">
    <a href="<?= e($profile) ?>" tabindex="-1" aria-hidden="true"><img class="sf-avatar" src="<?= e(avatar_url($c['profile_pic'] ?? null)) ?>" alt="" width="32" height="32" loading="lazy"></a>
    <div class="sf-comment__bubble">
        <div class="sf-comment__head"><a class="sf-name" href="<?= e($profile) ?>"><?= e($name) ?></a><?= feed_time_tag($c['created_at'] ?? null) ?></div>
        <div class="sf-comment__body"><?= e($c['comment']) ?></div>
    </div>
    <?php if ($canDelete): ?>
    <div class="sf-comment__tools">
        <button type="button" class="sf-action" data-feed="delete-comment" data-comment-id="<?= $cid ?>">Delete<span class="sf-visually-hidden"> comment by <?= e($name) ?></span></button>
    </div>
    <?php endif; ?>
</li>
<?php
    return (string) ob_get_clean();
}

/** One <li class="sf-post"> for an <ol class="sf-thread">. See the API notes at the top of this file. */
function feed_render_post(array $post, int $viewerId, array $opts = []): string
{
    static $seq = 0;
    $seq++;
    [$text, $media] = feed_split_content($post['content'] ?? '');
    $id = (int) $post['id'];
    $authorId = (int) $post['user_id'];
    $own = $authorId === $viewerId;
    $draft = ($post['status'] ?? 'published') === 'draft';
    $name = feed_person_name($post);
    $profile = route('profile', ['id' => $authorId]);
    $postUrl = route('post', ['id' => $id]);
    $liked = !empty($post['liked']);
    $likes = (int) ($post['like_count'] ?? 0);
    $comments = $post['comments'] ?? [];
    $commentCount = count($comments);
    $mode = $opts['comments'] ?? 'preview';
    $single = !empty($opts['single']);
    if ($mode === 'preview' && $commentCount > FEED_PREVIEW_COMMENTS) {
        $shown = array_slice($comments, -FEED_PREVIEW_COMMENTS);
    } else {
        $shown = $mode === 'none' ? [] : $comments;
    }
    $menuId = 'sf-pm-' . $id . '-' . $seq;
    $classes = 'sf-post' . (!empty($opts['new']) ? ' sf-post--new' : '') . ($draft ? ' sf-post--draft' : '');
    $me = function_exists('sf_current_member') ? sf_current_member() : null;

    ob_start(); ?>
<li class="<?= $classes ?>" data-post-id="<?= $id ?>"<?= $single ? ' data-single' : '' ?>>
    <a class="sf-post__node" href="<?= e($profile) ?>" aria-label="<?= e($name) ?>"><img class="sf-avatar" src="<?= e(avatar_url($post['profile_pic'] ?? null)) ?>" alt="" width="44" height="44" loading="lazy"></a>
    <div class="sf-post__main">
        <header class="sf-post__head">
            <a class="sf-name" href="<?= e($profile) ?>"><?= e($name) ?></a>
            <?php if ($draft): ?>
                <span class="sf-badge">Draft</span>
            <?php else: ?>
                <a class="sf-post__time" href="<?= e($postUrl) ?>"><?= feed_time_tag($post['created_at'] ?? null) ?></a>
            <?php endif; ?>
            <span class="sf-post__edited"<?= feed_is_edited($post) ? '' : ' hidden' ?>>Edited</span>
        </header>
        <div class="sf-post__body" data-post-text><?= e($text) ?></div>
        <?= feed_render_media($media, $name) ?>
        <div class="sf-post__actions">
            <?php if ($draft): ?>
                <button type="button" class="sf-btn sf-btn--primary sf-btn--sm" data-feed="publish-draft">Publish draft</button>
            <?php else: ?>
                <button type="button" class="sf-action<?= $liked ? ' is-liked' : '' ?>" data-feed="like" aria-pressed="<?= $liked ? 'true' : 'false' ?>">
                    <i class="bi <?= $liked ? 'bi-heart-fill' : 'bi-heart' ?>" aria-hidden="true"></i><span data-like-count><?= $likes ?></span><span class="sf-visually-hidden"> <?= $likes === 1 ? 'like' : 'likes' ?>, like this post</span>
                </button>
                <a class="sf-action" href="<?= e($postUrl) ?>#comments" data-feed="comment" aria-label="Comment, <?= $commentCount ?> <?= $commentCount === 1 ? 'comment' : 'comments' ?>">
                    <i class="bi bi-chat" aria-hidden="true"></i><span data-comment-count><?= $commentCount ?></span>
                </a>
                <button type="button" class="sf-action" data-feed="share" data-share-url="<?= e($postUrl) ?>">
                    <i class="bi bi-link-45deg" aria-hidden="true"></i>Share
                </button>
            <?php endif; ?>
            <?php if ($own): ?>
            <div class="sf-menuwrap">
                <button type="button" class="sf-action" data-sf-menu aria-controls="<?= e($menuId) ?>" aria-label="More options for this post"><i class="bi bi-three-dots" aria-hidden="true"></i></button>
                <div class="sf-menu" id="<?= e($menuId) ?>" hidden>
                    <button type="button" class="sf-menu__item" data-feed="edit"><i class="bi bi-pencil" aria-hidden="true"></i>Edit post</button>
                    <hr class="sf-menu__sep">
                    <button type="button" class="sf-menu__item sf-menu__item--danger" data-feed="delete"><i class="bi bi-trash3" aria-hidden="true"></i><?= $draft ? 'Delete draft' : 'Delete post' ?></button>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php if (!$draft && $mode !== 'none'): ?>
            <ol class="sf-comments" id="<?= $single ? 'comments' : 'comments-' . $id ?>"<?= $shown ? '' : ' hidden' ?>>
                <?php foreach ($shown as $c) echo feed_render_comment($c, $viewerId, $authorId); ?>
            </ol>
            <?php if ($mode === 'preview' && $commentCount > count($shown)): ?>
                <p class="sf-post__more"><a href="<?= e($postUrl) ?>#comments">View all <?= $commentCount ?> comments</a></p>
            <?php endif; ?>
            <form class="sf-comment-form" method="post" action="<?= e(route('post')) ?>" data-feed="comment-form"<?= $single ? '' : ' hidden' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_comment">
                <input type="hidden" name="post_id" value="<?= $id ?>">
                <input type="hidden" name="return" value="<?= e($postUrl) ?>">
                <img class="sf-avatar sf-avatar--sm" src="<?= e($me['avatar'] ?? avatar_url(null)) ?>" alt="" width="32" height="32">
                <label class="sf-visually-hidden" for="c-<?= e($menuId) ?>">Write a comment</label>
                <input class="sf-input" id="c-<?= e($menuId) ?>" name="comment" maxlength="<?= FEED_COMMENT_MAX ?>" placeholder="Write a comment" autocomplete="off" required>
                <button type="submit" class="sf-btn sf-btn--quiet sf-btn--sm">Comment</button>
            </form>
        <?php endif; ?>
    </div>
</li>
<?php
    return (string) ob_get_clean();
}

/**
 * The composer <li class="sf-post sf-composer"> (text + optional photo/video, publish or save draft).
 * Works without JavaScript (multipart POST to route('post')); feed.js upgrades it to AJAX and slides the
 * new post into the page's [data-feed-thread] list, or goes to $afterPublishUrl when the page has none.
 */
function feed_render_composer(string $returnUrl, string $placeholder = 'What are you up to?', string $afterPublishUrl = ''): string
{
    $me = sf_current_member();
    $mb = (int) round(UPLOAD_MAX_BYTES / 1048576);
    ob_start(); ?>
<li class="sf-post sf-composer">
    <span class="sf-post__node"><img class="sf-avatar" src="<?= e($me['avatar'] ?? avatar_url(null)) ?>" alt="" width="44" height="44"></span>
    <form class="sf-post__main" method="post" action="<?= e(route('post')) ?>" enctype="multipart/form-data" data-feed="composer"<?= $afterPublishUrl !== '' ? ' data-after-publish="' . e($afterPublishUrl) . '"' : '' ?> data-max-bytes="<?= (int) UPLOAD_MAX_BYTES ?>" data-max-mb="<?= $mb ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_post">
        <input type="hidden" name="return" value="<?= e($returnUrl) ?>">
        <label class="sf-visually-hidden" for="composer">Write a post</label>
        <textarea class="sf-textarea" id="composer" name="post_content" rows="1" maxlength="<?= FEED_POST_MAX ?>" placeholder="<?= e($placeholder) ?>" data-autogrow></textarea>
        <div class="sf-composer__file" data-feed="file-chip" hidden>
            <i class="bi bi-paperclip" aria-hidden="true"></i><span class="sf-truncate" data-file-name></span>
            <button type="button" class="sf-action" data-feed="file-clear" aria-label="Remove attachment"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <p class="sf-error" data-feed="composer-error" role="alert" hidden></p>
        <div class="sf-composer__bar">
            <label class="sf-action sf-composer__attach">
                <i class="bi bi-image" aria-hidden="true"></i><span>Photo or video</span>
                <input type="file" name="post_media" class="sf-visually-hidden" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg">
            </label>
            <span class="sf-composer__hint sf-xs sf-muted">Up to <?= $mb ?> MB</span>
            <button type="submit" class="sf-btn sf-btn--quiet sf-btn--sm" name="post_status" value="draft">Save draft</button>
            <button type="submit" class="sf-btn sf-btn--primary sf-btn--sm" name="post_status" value="published">Publish post</button>
        </div>
    </form>
</li>
<?php
    return (string) ob_get_clean();
}

/** <script> that wires every post control on the page. Echo once, before app_footer(). */
function feed_client_script(): string
{
    return '<script src="' . e(asset('js/feed.js')) . '" defer'
        . ' data-endpoint="' . e(route('post')) . '"'
        . ' data-feed-url="' . e(route('feed')) . '"'
        . ' data-comment-max="' . FEED_COMMENT_MAX . '"'
        . ' data-post-max="' . FEED_POST_MAX . '"></script>';
}

// ======================================================================= suggestions (aside)

/** Active users the viewer does not follow yet: friends-of-friends first, then the newest members. */
function feed_people_you_may_know(int $viewerId, int $limit = 4): array
{
    $limit = max(1, min(10, $limit));
    return db_all(
        "SELECT u.id, u.first_name, u.last_name, up.profile_pic, u.created_at,
                (SELECT COUNT(*) FROM followers f1 JOIN followers f2 ON f2.follower_id = f1.following_id
                  WHERE f1.follower_id = ? AND f2.following_id = u.id) AS mutual,
                (SELECT CONCAT(m.first_name, ' ', m.last_name) FROM followers f1
                   JOIN followers f2 ON f2.follower_id = f1.following_id
                   JOIN users m ON m.id = f1.following_id
                  WHERE f1.follower_id = ? AND f2.following_id = u.id LIMIT 1) AS via_name
           FROM users u
           LEFT JOIN user_profiles up ON up.user_id = u.id
          WHERE u.id <> ? AND u.status NOT IN " . FEED_HIDDEN_STATUS_SQL . "
            AND NOT EXISTS (SELECT 1 FROM followers f WHERE f.follower_id = ? AND f.following_id = u.id)
            -- Private accounts are left out of suggestions (Settings promises this).
            AND NOT EXISTS (SELECT 1 FROM settings ps WHERE ps.user_id = u.id AND ps.privacy_mode = 'private')
          ORDER BY mutual DESC, u.created_at DESC, u.id DESC
          LIMIT ?",
        [$viewerId, $viewerId, $viewerId, $viewerId, $limit]
    );
}

/** The "People you may know" panel. Follow works with and without JavaScript. */
function feed_render_suggestions(int $viewerId, string $returnUrl): void
{
    $people = feed_people_you_may_know($viewerId);
    ?>
    <section class="sf-panel">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title">People you may know</h2>
            <a class="sf-small" href="<?= e(route('search')) ?>">See more</a>
        </div>
        <?php if (!$people): ?>
            <p class="sf-small sf-muted">You follow everyone here already. New members will show up in this list.</p>
        <?php else: ?>
        <ul class="sf-list sf-people sf-people--compact">
            <?php foreach ($people as $p):
                $name = feed_person_name($p);
                $joined = strtotime((string) $p['created_at']);
                if ((int) $p['mutual'] > 0 && !empty($p['via_name'])) {
                    $sub = 'Followed by ' . trim($p['via_name']);
                } elseif ($joined && feed_db_now() - $joined < 14 * 86400) {
                    $sub = 'New here';
                } else {
                    $sub = $joined ? 'Joined ' . date('F Y', $joined) : '';
                }
                $profile = route('profile', ['id' => (int) $p['id']]); ?>
            <li class="sf-person">
                <a href="<?= e($profile) ?>" tabindex="-1" aria-hidden="true"><img class="sf-avatar sf-avatar--md" src="<?= e(avatar_url($p['profile_pic'] ?? null)) ?>" alt="" width="36" height="36" loading="lazy"></a>
                <div class="sf-list__main"><a class="sf-list__title sf-name" href="<?= e($profile) ?>"><?= e($name) ?></a><span class="sf-list__sub"><?= e($sub) ?></span></div>
                <form method="post" action="<?= e(route('post')) ?>" data-feed="follow-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="follow_user">
                    <input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="return" value="<?= e($returnUrl) ?>">
                    <button type="submit" class="sf-btn sf-btn--primary sf-btn--sm" data-name="<?= e($p['first_name'] ?? $name) ?>">Follow<span class="sf-visually-hidden"> <?= e($name) ?></span></button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <?php
}

/** Small profile summary panel for the aside. */
function feed_render_me_panel(int $viewerId): void
{
    $me = sf_current_member();
    if (!$me) return;
    $c = db_one(
        // Same counting rules as the profile page: people with hidden accounts are not counted.
        "SELECT (SELECT COUNT(*) FROM posts WHERE user_id = ? AND status = 'published') AS posts,
                (SELECT COUNT(*) FROM followers f JOIN users u ON u.id = f.follower_id
                  WHERE f.following_id = ? AND u.status NOT IN " . FEED_HIDDEN_STATUS_SQL . ") AS followers,
                (SELECT COUNT(*) FROM followers f JOIN users u ON u.id = f.following_id
                  WHERE f.follower_id = ? AND u.status NOT IN " . FEED_HIDDEN_STATUS_SQL . ") AS following",
        [$viewerId, $viewerId, $viewerId]
    ) ?? ['posts' => 0, 'followers' => 0, 'following' => 0];
    $profile = route('profile', ['id' => $viewerId]);
    ?>
    <section class="sf-panel sf-mecard">
        <div class="sf-row">
            <img class="sf-avatar" src="<?= e($me['avatar']) ?>" alt="" width="44" height="44">
            <div class="sf-grow"><a class="sf-name sf-truncate" href="<?= e($profile) ?>"><?= e($me['name'] !== '' ? $me['name'] : 'Your profile') ?></a></div>
        </div>
        <dl class="sf-mecard__stats">
            <div><dt><?= (int) $c['posts'] === 1 ? 'Post' : 'Posts' ?></dt><dd><?= (int) $c['posts'] ?></dd></div>
            <div><dt><?= (int) $c['followers'] === 1 ? 'Follower' : 'Followers' ?></dt><dd><?= (int) $c['followers'] ?></dd></div>
            <div><dt>Following</dt><dd><?= (int) $c['following'] ?></dd></div>
        </dl>
    </section>
    <?php
}

// ======================================================================= actions (POST to user/post.php)

/** Where a non-AJAX request goes back to: the posted "return" URL when it is on this site, else $fallback. */
function feed_return_url(string $fallback): string
{
    $r = $_POST['return'] ?? '';
    $base = rtrim(BASE_URL, '/') . '/';
    if (is_string($r) && $r !== '' && strncasecmp($r, $base, strlen($base)) === 0 && !preg_match('~[\r\n\0\\\\]~', $r)) {
        return $r;
    }
    return $fallback;
}

/** Error: JSON for fetch(), flash + redirect for a plain form post. */
function feed_fail(string $msg, int $status = 400): void
{
    if (is_ajax_request()) {
        json_response(['success' => false, 'message' => $msg, 'error' => $msg], $status);
    }
    flash('error', $msg);
    redirect(feed_return_url(route('feed')));
}

/** Success: JSON for fetch(), flash + redirect for a plain form post. */
function feed_ok(array $data, string $flashMsg = '', ?string $redirectTo = null): void
{
    if (is_ajax_request()) {
        // The page is about to navigate away (e.g. deleting on the post page): show the toast there.
        if ($flashMsg !== '' && ($_POST['flash_next'] ?? '') === '1') flash('success', $flashMsg);
        json_response(['success' => true] + $data);
    }
    if ($flashMsg !== '') flash('success', $flashMsg);
    redirect($redirectTo ?? feed_return_url(route('feed')));
}

/**
 * Handle one POSTed action for the signed-in user. Call after require_login() on a POST.
 * Always ends the request. Actions and JSON shapes (all include "success"):
 *   create_post    post_content, post_status=published|draft, post_media(file) -> {post_id, status, html}
 *   edit_post      post_id, post_content            -> {post_id, text, edited}
 *   delete_post    post_id                           -> {post_id}
 *   publish_draft  post_id                           -> {post_id}
 *   toggle_like    post_id                           -> {liked, like_count}
 *   add_comment    post_id, comment                  -> {comment_count, comment:{id,name,text,avatar,profile_url,time,can_delete}}
 *   delete_comment comment_id                        -> {post_id, comment_count}
 *   follow_user    user_id                           -> {status:'followed'}
 */
function feed_handle_action(int $uid): void
{
    // Body larger than post_max_size: PHP drops $_POST/$_FILES entirely (and the CSRF token with them).
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        feed_fail('That file is too large to upload. Choose one under ' . round(UPLOAD_MAX_BYTES / 1048576) . ' MB.', 413);
    }
    csrf_verify();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    switch ($action) {
        case 'create_post':
            feed_action_create_post($uid);
        case 'edit_post':
            feed_action_edit_post($uid);
        case 'delete_post':
            feed_action_delete_post($uid);
        case 'publish_draft':
            feed_action_publish_draft($uid);
        case 'toggle_like':
            feed_action_toggle_like($uid);
        case 'add_comment':
            feed_action_add_comment($uid);
        case 'delete_comment':
            feed_action_delete_comment($uid);
        case 'follow_user':
            feed_action_follow($uid);
    }
    feed_fail('That action is not available. Reload the page and try again.');
}

function feed_action_create_post(int $uid): void
{
    if (!rate_limit('create_post', 10, 300)) feed_fail('You have posted a lot in the last few minutes. Wait a moment, then try again.', 429);
    $raw = $_POST['post_content'] ?? '';
    $content = is_string($raw) ? feed_clean_text($raw, FEED_POST_MAX + 1) : '';
    if (mb_strlen($content) > FEED_POST_MAX) feed_fail('Your post is longer than ' . FEED_POST_MAX . ' characters. Shorten it and publish again.');
    $status = (($_POST['post_status'] ?? '') === 'draft') ? 'draft' : 'published';

    $upload = feed_handle_media_upload($_FILES['post_media'] ?? null);
    if (isset($upload['error'])) feed_fail($upload['error']);
    $mediaPath = $upload['path'];
    if ($content === '' && !$mediaPath) feed_fail('Your post is empty. Write something or attach a photo or video.');

    $stored = $mediaPath ? $content . FEED_MEDIA_DELIM . $mediaPath : $content;
    try {
        db_query('INSERT INTO posts (user_id, content, status) VALUES (?, ?, ?)', [$uid, $stored, $status]);
    } catch (Throwable $ex) {
        if ($mediaPath) feed_delete_media($mediaPath);
        throw $ex;
    }
    $postId = (int) db()->insert_id;
    $html = '';
    if (is_ajax_request()) {
        $post = feed_fetch_post($postId, $uid);
        $html = $post ? feed_render_post($post, $uid, ['new' => true]) : '';
    }
    feed_ok(
        ['post_id' => $postId, 'status' => $status, 'html' => $html],
        $status === 'draft' ? 'Draft saved' : 'Post published',
        $status === 'draft' ? route('post', ['new' => 1]) : null
    );
}

function feed_action_edit_post(int $uid): void
{
    if (!rate_limit('edit_post', 30, 300)) feed_fail('You have edited a lot in the last few minutes. Wait a moment, then try again.', 429);
    $postId = post_int('post_id');
    $post = db_one('SELECT id, content, status FROM posts WHERE id = ? AND user_id = ?', [$postId, $uid]);
    if (!$post) feed_fail('This post no longer exists or is not yours, so it cannot be edited.', 404);

    $raw = $_POST['post_content'] ?? '';
    $text = is_string($raw) ? feed_clean_text($raw, FEED_POST_MAX + 1) : '';
    if (mb_strlen($text) > FEED_POST_MAX) feed_fail('Your post is longer than ' . FEED_POST_MAX . ' characters. Shorten it and save again.');
    [$oldText, $media] = feed_split_content($post['content']);
    if ($text === '' && !$media) feed_fail('A post without a photo or video needs some text. Write something, or delete the post instead.');

    if ($text !== $oldText) {
        $stored = $media ? $text . FEED_MEDIA_DELIM . $media : $text;
        db_query('UPDATE posts SET content = ?, updated_at = NOW() WHERE id = ? AND user_id = ?', [$stored, $postId, $uid]);
    }
    $fresh = db_one('SELECT status, created_at, updated_at FROM posts WHERE id = ?', [$postId]) ?? [];
    $edited = ($text !== $oldText && ($fresh['status'] ?? '') === 'published') || feed_is_edited($fresh);
    feed_ok(
        ['post_id' => $postId, 'text' => $text, 'edited' => $edited],
        'Changes saved',
        route('post', ['id' => $postId])
    );
}

/** Delete a post the user owns, with its likes, comments, notifications and media file. */
function feed_delete_post(int $postId, int $uid): bool
{
    $post = db_one('SELECT id, content FROM posts WHERE id = ? AND user_id = ?', [$postId, $uid]);
    if (!$post) return false;
    $conn = db();
    $conn->begin_transaction();
    try {
        db_query('DELETE FROM post_likes WHERE post_id = ?', [$postId]);
        db_query('DELETE FROM post_comments WHERE post_id = ?', [$postId]);
        db_query('DELETE FROM notifications WHERE post_id = ?', [$postId]);
        db_query('DELETE FROM posts WHERE id = ? AND user_id = ?', [$postId, $uid]);
        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
    [, $media] = feed_split_content($post['content']);
    feed_delete_media($media);
    return true;
}

function feed_action_delete_post(int $uid): void
{
    $postId = post_int('post_id');
    if (!feed_delete_post($postId, $uid)) feed_fail('This post was already deleted or is not yours.', 404);
    feed_ok(['post_id' => $postId], 'Post deleted', route('feed'));
}

function feed_action_publish_draft(int $uid): void
{
    $postId = post_int('post_id');
    $res = db_query(
        "UPDATE posts SET status = 'published', created_at = NOW(), updated_at = NOW() WHERE id = ? AND user_id = ? AND status = 'draft'",
        [$postId, $uid]
    );
    if ($res->affected_rows <= 0) feed_fail('This draft was already published or deleted. Reload the page to see the latest.', 404);
    feed_ok(['post_id' => $postId], 'Draft published', route('post', ['id' => $postId]));
}

/** Toggle like. Response {success, liked, like_count}. */
function feed_action_toggle_like(int $uid): void
{
    if (!rate_limit('like', 60, 60)) feed_fail('You are liking very quickly. Wait a moment, then try again.', 429);
    $postId = post_int('post_id');
    $post = feed_get_visible_post($postId, $uid);
    if (!$post || $post['status'] !== 'published') feed_fail('This post is no longer available.', 404);

    // Delete first: if nothing was deleted the user had not liked it yet -> insert.
    $del = db_query('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?', [$postId, $uid]);
    if ($del->affected_rows > 0) {
        $liked = false;
        removeNotification((int) $post['user_id'], $uid, 'like', $postId);
    } else {
        db_query('INSERT IGNORE INTO post_likes (post_id, user_id) VALUES (?, ?)', [$postId, $uid]);
        $liked = true;
        removeNotification((int) $post['user_id'], $uid, 'like', $postId); // de-duplicate
        addNotification((int) $post['user_id'], $uid, 'like', $postId, 'liked your post');
    }
    feed_ok(['liked' => $liked, 'like_count' => feed_like_count($postId)], '', route('post', ['id' => $postId]));
}

function feed_action_add_comment(int $uid): void
{
    if (!rate_limit('comment', 20, 60)) feed_fail('You are commenting very quickly. Wait a moment, then try again.', 429);
    $postId = post_int('post_id');
    $raw = $_POST['comment'] ?? '';
    $comment = is_string($raw) ? feed_clean_text($raw, FEED_COMMENT_MAX + 1) : '';
    if ($comment === '') feed_fail('Your comment is empty. Write something, then send it.');
    if (mb_strlen($comment) > FEED_COMMENT_MAX) feed_fail('Your comment is longer than ' . FEED_COMMENT_MAX . ' characters. Shorten it and try again.');
    $post = feed_get_visible_post($postId, $uid);
    if (!$post || $post['status'] !== 'published') feed_fail('This post is no longer available, so it cannot take comments.', 404);

    db_query('INSERT INTO post_comments (post_id, user_id, comment) VALUES (?, ?, ?)', [$postId, $uid, $comment]);
    $cid = (int) db()->insert_id;
    addNotification((int) $post['user_id'], $uid, 'comment', $postId, 'commented on your post');

    $me = sf_current_member();
    feed_ok([
        'comment_count' => feed_comment_count($postId),
        'comment' => [
            'id' => $cid,
            'name' => $me['name'] ?? 'You',
            'text' => $comment,
            'avatar' => $me['avatar'] ?? avatar_url(null),
            'profile_url' => route('profile', ['id' => $uid]),
            'time' => 'Just now',
            'can_delete' => true,
        ],
    ], '', route('post', ['id' => $postId]) . '#comments');
}

/** Delete a comment: allowed for the comment's author and for the post's owner. */
function feed_action_delete_comment(int $uid): void
{
    if (!rate_limit('delete_comment', 30, 60)) feed_fail('You are deleting very quickly. Wait a moment, then try again.', 429);
    $cid = post_int('comment_id');
    $row = db_one(
        'SELECT c.id, c.post_id, c.user_id, p.user_id AS post_owner
           FROM post_comments c JOIN posts p ON p.id = c.post_id WHERE c.id = ?',
        [$cid]
    );
    if (!$row || ((int) $row['user_id'] !== $uid && (int) $row['post_owner'] !== $uid)) {
        feed_fail('This comment was already deleted, or you cannot delete it.', 404);
    }
    db_query('DELETE FROM post_comments WHERE id = ?', [$cid]);
    $postId = (int) $row['post_id'];
    // The commenter's notification goes when their last comment on the post goes.
    if ((int) $row['user_id'] !== (int) $row['post_owner']
        && !db_one('SELECT 1 AS x FROM post_comments WHERE post_id = ? AND user_id = ? LIMIT 1', [$postId, (int) $row['user_id']])) {
        removeNotification((int) $row['post_owner'], (int) $row['user_id'], 'comment', $postId);
    }
    feed_ok(['post_id' => $postId, 'comment_count' => feed_comment_count($postId)], 'Comment deleted', route('post', ['id' => $postId]) . '#comments');
}

/** Follow someone from the suggestions panel (follow only; unfollow lives on profiles and search). */
function feed_action_follow(int $uid): void
{
    if (!rate_limit('follow_toggle', 60, 60)) feed_fail('You are following people very quickly. Wait a moment, then try again.', 429);
    $target = post_int('user_id');
    if ($target <= 0 || $target === $uid) feed_fail('You cannot follow this account.');
    $row = db_one('SELECT id, first_name FROM users u WHERE u.id = ? AND u.status NOT IN ' . FEED_HIDDEN_STATUS_SQL, [$target]);
    if (!$row) feed_fail('This member is no longer available.', 404);
    $stmt = db_query(
        'INSERT INTO followers (follower_id, following_id)
         SELECT ?, ? FROM DUAL
          WHERE NOT EXISTS (SELECT 1 FROM followers WHERE follower_id = ? AND following_id = ?)',
        [$uid, $target, $uid, $target]
    );
    if ($stmt instanceof mysqli_stmt && $stmt->affected_rows > 0) {
        addNotification($target, $uid, 'follow', null, 'started following you');
    }
    feed_ok(['status' => 'followed'], 'Followed ' . $row['first_name']);
}
