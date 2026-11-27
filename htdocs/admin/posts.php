<?php
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

// --- Restrict page to logged-in admins only (any role can view) ---
$loggedRole = require_admin(['superadmin', 'editor', 'viewer']);
$canModerate = in_array($loggedRole, ['editor', 'superadmin'], true);

const ADMIN_POST_PAGE_SIZE = 30;

/** Split legacy "text||MEDIA||uploads/file" content; media only accepted when it is a local upload. */
function admin_post_split(?string $content): array
{
    $parts = explode('||MEDIA||', (string) $content, 2);
    $media = trim($parts[1] ?? '');
    // Only real uploaded media files (never uploads/index.html or other non-media files).
    if (!preg_match('~^uploads/[A-Za-z0-9_-]+\.(jpe?g|png|gif|webp|mp4|webm|ogg|ogv|mp3|wav|m4a|oga)$~i', $media)) {
        $media = '';
    }
    return [$parts[0], $media];
}

/** 'image' | 'video' | 'audio' | '' for a validated media path. */
function admin_post_kind(string $media): string
{
    $ext = strtolower(pathinfo($media, PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) return 'image';
    if (in_array($ext, ['mp4', 'webm', 'ogg', 'ogv'], true)) return 'video';
    if (in_array($ext, ['mp3', 'wav', 'm4a', 'oga'], true)) return 'audio';
    return '';
}

/** Filters from a query array (GET, or the hidden fields posted back by an action form). */
function admin_post_filters(array $src): array
{
    $status = isset($src['status']) && is_string($src['status']) && in_array($src['status'], ['published', 'draft'], true) ? $src['status'] : 'all';
    $q = isset($src['q']) && is_string($src['q']) ? mb_substr(trim($src['q']), 0, 100) : '';
    $page = isset($src['page']) && is_scalar($src['page']) ? max(1, (int) $src['page']) : 1;
    return [$status, $q, $page];
}

/** URL of this page keeping the given filters. */
function admin_post_url(string $status, string $q, int $page = 1): string
{
    return route('admin_posts', array_filter(
        ['status' => $status !== 'all' ? $status : null, 'q' => $q !== '' ? $q : null, 'page' => $page > 1 ? $page : null],
        fn($v) => $v !== null
    ));
}

// --- Handle post status or delete actions (POST + CSRF, editor/superadmin only) ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    [$fStatus, $fQ, $fPage] = admin_post_filters($_POST);
    $back = admin_post_url($fStatus, $fQ, $fPage);

    if (!$canModerate) {
        flash('error', 'Your viewer role can look at posts but not change them. Ask a superadmin if you need that.');
        redirect($back);
    }

    $post_id = post_int('id');
    $action = post_str('action', 20);

    if ($post_id <= 0 || !in_array($action, ['delete', 'publish', 'draft'], true)) {
        flash('error', 'That action was not recognised. Reload the page and try again.');
        redirect($back);
    }

    $post = db_one('SELECT id, content FROM posts WHERE id = ?', [$post_id]);
    if (!$post) {
        flash('error', 'That post no longer exists; someone may have deleted it already.');
        redirect($back);
    }

    try {
        if ($action === 'delete') {
            [, $mediaPath] = admin_post_split($post['content']);
            $conn->begin_transaction();
            db_query('DELETE FROM post_likes WHERE post_id = ?', [$post_id]);
            db_query('DELETE FROM post_comments WHERE post_id = ?', [$post_id]);
            try {
                db_query('DELETE FROM notifications WHERE post_id = ?', [$post_id]);
            } catch (mysqli_sql_exception $e) {
                // notifications table/column may not exist on older installs; not fatal.
                error_log('[SocialFlow] admin_post notifications cleanup skipped: ' . $e->getMessage());
            }
            $stmt = db_query('DELETE FROM posts WHERE id = ?', [$post_id]);
            $deleted = $stmt instanceof mysqli_stmt ? $stmt->affected_rows : 0;
            $conn->commit();
            if ($deleted > 0) {
                if ($mediaPath !== '') {
                    delete_upload($mediaPath);
                }
                flash('success', 'Post deleted');
            } else {
                flash('error', 'The post was not deleted. Reload the page and try again.');
            }
        } else {
            $newStatus = $action === 'publish' ? 'published' : 'draft';
            db_query('UPDATE posts SET status = ?, updated_at = updated_at WHERE id = ?', [$newStatus, $post_id]);
            flash('success', $action === 'publish' ? 'Post published' : 'Post moved to drafts');
        }
    } catch (mysqli_sql_exception $e) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
        error_log('[SocialFlow] admin_post action failed: ' . $e->getMessage());
        flash('error', 'The change was not saved because the database refused it. Try again; if it keeps failing, check the server error log.');
    }
    redirect($back);
}

// --- Filters, counts and the page of posts (LEFT JOIN so posts of deleted users still appear) ---
[$statusFilter, $search, $page] = admin_post_filters($_GET);

$counts = ['all' => 0, 'published' => 0, 'draft' => 0];
$where = [];
$params = [];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    // Search the text part only (not the stored media path), and the author's name and email.
    $where[] = "(SUBSTRING_INDEX(p.content, '||MEDIA||', 1) LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ?)";
    array_push($params, $like, $like, $like);
}
$searchSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
foreach (db_all("SELECT p.status, COUNT(*) AS c FROM posts p LEFT JOIN users u ON u.id = p.user_id $searchSql GROUP BY p.status", $params) as $r) {
    if (isset($counts[$r['status']])) {
        $counts[$r['status']] = (int) $r['c'];
    }
    $counts['all'] += (int) $r['c'];
}
if ($statusFilter !== 'all') {
    $where[] = 'p.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$matching = $counts[$statusFilter];
$totalPages = max(1, (int) ceil($matching / ADMIN_POST_PAGE_SIZE));
$page = min($page, $totalPages);
$offset = ($page - 1) * ADMIN_POST_PAGE_SIZE;

$posts = db_all(
    "SELECT p.id, p.user_id, p.content, p.status, p.created_at, u.first_name, u.last_name, u.email, pr.profile_pic,
            (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) AS like_count,
            (SELECT COUNT(*) FROM post_comments WHERE post_id = p.id) AS comment_count
       FROM posts p
       LEFT JOIN users u ON p.user_id = u.id
       LEFT JOIN user_profiles pr ON pr.user_id = p.user_id
       $whereSql
      ORDER BY p.created_at DESC, p.id DESC
      LIMIT ? OFFSET ?",
    array_merge($params, [ADMIN_POST_PAGE_SIZE, $offset])
);

$tabs = ['all' => 'All', 'published' => 'Published', 'draft' => 'Drafts'];
$keep = function () use ($statusFilter, $search, $page): string {
    return '<input type="hidden" name="status" value="' . e($statusFilter) . '">'
        . '<input type="hidden" name="q" value="' . e($search) . '">'
        . '<input type="hidden" name="page" value="' . (int) $page . '">';
};

admin_header('Posts', 'posts');
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Posts</h1>
        <p>Everything members have shared, newest first. Move a post to drafts to hide it from feeds without deleting it.</p>
    </div>
</header>

<?php if (!$canModerate): ?>
    <div class="sf-alert sf-alert--info" role="note">
        <i class="bi bi-eye" aria-hidden="true"></i>
        <div><strong>You have view-only access</strong>Your viewer role can read posts but not publish, hide or delete them. Ask a superadmin if you need that.</div>
    </div>
<?php endif; ?>

<div class="sf-adm-toolbar">
    <form class="sf-inputgroup sf-adm-search" role="search" method="get" action="<?= e(route('admin_posts')) ?>">
        <label class="sf-visually-hidden" for="postSearch">Search posts by text, author name or email</label>
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" class="sf-input" id="postSearch" name="q" value="<?= e($search) ?>" placeholder="Search text or author">
        <?php if ($statusFilter !== 'all'): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
        <button type="submit" class="sf-btn sf-btn--quiet sf-btn--sm">Search</button>
    </form>
    <nav aria-label="Filter by status">
        <ul class="sf-tabs sf-adm-tabs">
            <?php foreach ($tabs as $key => $label): ?>
                <li><a href="<?= e(admin_post_url($key, $search)) ?>"<?= $key === $statusFilter ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="sf-badge"><?= e(number_format($counts[$key])) ?></span></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
</div>

<?php if ($search !== ''): ?>
    <p class="sf-small sf-muted sf-adm-searchnote"><?= e(number_format($counts['all'])) ?> <?= $counts['all'] === 1 ? 'post matches' : 'posts match' ?> "<?= e($search) ?>". <a href="<?= e(admin_post_url($statusFilter, '')) ?>">Clear search</a></p>
<?php endif; ?>

<?php if (!$posts): ?>
    <div class="sf-panel">
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-card-text" aria-hidden="true"></i></div>
            <?php if ($search !== ''): ?>
                <p class="sf-empty__title">No posts match your search</p>
                <p>Try part of a word, or an author's first name or email.</p>
                <a class="sf-btn sf-btn--secondary" href="<?= e(admin_post_url($statusFilter, '')) ?>">Clear search</a>
            <?php elseif ($statusFilter === 'draft'): ?>
                <p class="sf-empty__title">No drafts</p>
                <p>Posts you move to drafts, and drafts members save, wait here until they are published.</p>
                <a class="sf-btn sf-btn--secondary" href="<?= e(admin_post_url('all', '')) ?>">Show all posts</a>
            <?php else: ?>
                <p class="sf-empty__title">No posts yet</p>
                <p>Posts show up here as soon as members start sharing.</p>
                <a class="sf-btn sf-btn--secondary" href="<?= e(route('admin_users')) ?>">See members</a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
<div class="sf-table-wrap sf-adm-table">
    <table class="sf-table sf-adm-stack sf-adm-posts">
        <thead>
            <tr>
                <th scope="col">Post</th>
                <th scope="col">Author</th>
                <th scope="col">Status</th>
                <th scope="col" class="sf-num">Likes</th>
                <th scope="col" class="sf-num">Comments</th>
                <th scope="col">Date</th>
                <th scope="col" class="sf-actions"><span class="sf-visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($posts as $post):
                $pid = (int) $post['id'];
                [$postText, $mediaPath] = admin_post_split($post['content']);
                $postText = trim($postText);
                $kind = $mediaPath !== '' ? admin_post_kind($mediaPath) : '';
                // The stored file can be gone (deleted from uploads/): say so instead of a broken thumbnail.
                $mediaMissing = $kind !== '' && (media_url($mediaPath) === '' || !is_file(PUBLIC_ROOT . '/' . $mediaPath));
                if ($mediaMissing) {
                    $kind = '';
                }
                $authorName = trim(($post['first_name'] ?? '') . ' ' . ($post['last_name'] ?? ''));
                $isPublished = ($post['status'] ?? '') === 'published';
                $ts = !empty($post['created_at']) ? strtotime((string) $post['created_at']) : false;
                $excerpt = $postText !== '' ? $postText : ($kind !== '' ? ucfirst($kind) . ' without text' : 'Empty post');
                ?>
                <tr>
                    <td class="sf-adm-cell-post">
                        <div class="sf-adm-postcell">
                            <?php if ($kind === 'image'): ?>
                                <img class="sf-adm-thumb" src="<?= e(media_url($mediaPath)) ?>" alt="" loading="lazy">
                            <?php elseif ($kind !== ''): ?>
                                <span class="sf-adm-thumb sf-adm-thumb--icon"><i class="bi <?= $kind === 'video' ? 'bi-play-btn' : 'bi-music-note-beamed' ?>" aria-hidden="true"></i><span class="sf-visually-hidden"><?= e(ucfirst($kind)) ?></span></span>
                            <?php endif; ?>
                            <p class="sf-adm-excerpt<?= $postText === '' ? ' sf-muted' : '' ?>"><?= e(mb_substr($excerpt, 0, 220)) ?><?php if ($mediaMissing): ?> <span class="sf-small sf-muted">(media file is missing from uploads)</span><?php endif; ?></p>
                        </div>
                    </td>
                    <td class="sf-adm-cell-author">
                        <span class="sf-table__person">
                            <img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($post['profile_pic'] ?? null)) ?>" alt="" loading="lazy">
                            <?php if ($authorName !== ''): ?>
                                <a class="sf-adm-author" href="<?= e(route('admin_users', ['q' => (string) $post['email']])) ?>"><?= e($authorName) ?></a>
                            <?php else: ?>
                                <span class="sf-muted">Deleted member</span>
                            <?php endif; ?>
                        </span>
                    </td>
                    <td class="sf-adm-cell-status"><span class="sf-badge <?= $isPublished ? 'sf-badge--stream' : '' ?>"><?= $isPublished ? 'Published' : 'Draft' ?></span></td>
                    <td class="sf-num sf-adm-cell-meta" data-label="Likes"><?= (int) $post['like_count'] ?></td>
                    <td class="sf-num sf-adm-cell-meta" data-label="Comments"><?= (int) $post['comment_count'] ?></td>
                    <td class="sf-adm-cell-meta sf-adm-nowrap"><?php if ($ts): ?><time datetime="<?= e(date('c', $ts)) ?>"><?= e(date('j M Y, H:i', $ts)) ?></time><?php endif; ?></td>
                    <td class="sf-actions">
                        <div class="sf-menuwrap">
                            <button type="button" class="sf-btn sf-btn--quiet sf-btn--icon sf-btn--sm" data-sf-menu aria-controls="pm-<?= $pid ?>" aria-label="Actions for post <?= $pid ?>"><i class="bi bi-three-dots" aria-hidden="true"></i></button>
                            <div class="sf-menu" id="pm-<?= $pid ?>" hidden>
                                <button type="button" class="sf-menu__item" data-read-post="<?= $pid ?>"><i class="bi bi-book" aria-hidden="true"></i>Read full post</button>
                                <?php if ($mediaPath !== '' && $kind !== ''): ?>
                                    <a class="sf-menu__item" href="<?= e(media_url($mediaPath)) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>Open <?= e($kind) ?> file</a>
                                <?php endif; ?>
                                <?php if ($canModerate): ?>
                                    <hr class="sf-menu__sep">
                                    <form method="post" action="<?= e(route('admin_posts')) ?>">
                                        <?= csrf_field() ?><?= $keep() ?>
                                        <input type="hidden" name="id" value="<?= $pid ?>">
                                        <?php if (!$isPublished): ?>
                                            <input type="hidden" name="action" value="publish">
                                            <button type="submit" class="sf-menu__item"><i class="bi bi-send" aria-hidden="true"></i>Publish post</button>
                                        <?php else: ?>
                                            <input type="hidden" name="action" value="draft">
                                            <button type="submit" class="sf-menu__item"><i class="bi bi-eye-slash" aria-hidden="true"></i>Move to drafts</button>
                                        <?php endif; ?>
                                    </form>
                                    <form method="post" action="<?= e(route('admin_posts')) ?>" data-sf-confirm="Delete this post? Its likes, comments and attached file are removed too. This cannot be undone." data-sf-confirm-label="Delete post">
                                        <?= csrf_field() ?><?= $keep() ?>
                                        <input type="hidden" name="id" value="<?= $pid ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="sf-menu__item sf-menu__item--danger"><i class="bi bi-trash3" aria-hidden="true"></i>Delete post</button>
                                    </form>
                                <?php else: ?>
                                    <p class="sf-menu__label">Your viewer role can't change posts.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div hidden id="post-full-<?= $pid ?>" data-author="<?= e($authorName !== '' ? $authorName : 'Deleted member') ?>" data-date="<?= $ts ? e(date('j M Y, H:i', $ts)) : '' ?>"><?= e($postText !== '' ? $postText : $excerpt) ?></div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<div class="sf-adm-foot">
    <p class="sf-muted sf-small">
        <?php if ($matching > 0): ?>
            Showing <?= e(number_format($offset + 1)) ?> to <?= e(number_format($offset + count($posts))) ?> of <?= e(number_format($matching)) ?>.
        <?php endif; ?>
    </p>
    <?php if ($totalPages > 1): ?>
        <nav class="sf-btnrow" aria-label="Post pages">
            <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(admin_post_url($statusFilter, $search, max(1, $page - 1))) ?>"<?= $page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '' ?>><i class="bi bi-chevron-left" aria-hidden="true"></i>Newer</a>
            <span class="sf-small sf-muted">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>
            <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(admin_post_url($statusFilter, $search, min($totalPages, $page + 1))) ?>"<?= $page >= $totalPages ? ' aria-disabled="true" tabindex="-1"' : '' ?>>Older<i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        </nav>
    <?php endif; ?>
</div>

<div class="modal fade" id="postModal" tabindex="-1" aria-labelledby="postModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="postModalTitle">Post</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="sf-muted sf-small" id="postModalMeta"></p>
                <p class="sf-usertext sf-adm-fulltext" id="postModalText"></p>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-read-post]');
    if (!b) return;
    var src = document.getElementById('post-full-' + parseInt(b.getAttribute('data-read-post'), 10));
    if (!src || !window.bootstrap) return;
    document.getElementById('postModalTitle').textContent = 'Post by ' + (src.getAttribute('data-author') || '');
    document.getElementById('postModalMeta').textContent = src.getAttribute('data-date') || '';
    document.getElementById('postModalText').textContent = src.textContent;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('postModal')).show();
});
</script>
<?php admin_footer();
