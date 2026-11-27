<?php
/**
 * inc_feed_lib.php — shared post/like/comment logic for feed.php and post.php.
 * Must be loaded after app.php:  require_once __DIR__ . '/feed_lib.php';
 *
 * Post media is still stored inside posts.content as "text||MEDIA||uploads/file.ext"
 * (format kept for compatibility with admin_post.php). User text can never contain
 * the delimiter (it is stripped on save) and media paths are validated on render.
 */

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/notify.php';

const FEED_MEDIA_DELIM   = '||MEDIA||';
const FEED_POST_MAX      = 5000;
const FEED_COMMENT_MAX   = 1000;
const FEED_PAGE_SIZE     = 20;

/** Split stored content into [text, mediaPath|null]. Invalid/external media paths are dropped. */
function feed_split_content(?string $content): array
{
    $parts = explode(FEED_MEDIA_DELIM, (string)$content, 2);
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

/** HTML for a post's media element (empty string when there is none / invalid). */
function feed_render_media(?string $path): string
{
    if (!$path || !feed_valid_media_path($path)) return '';
    $info = feed_media_info($path);
    if (!$info) return '';
    $src = e('uploads/' . rawurlencode(substr($path, 8)));
    [$kind, $mime] = $info;
    if ($kind === 'image') {
        return '<img src="' . $src . '" class="post-media" alt="Post image" loading="lazy">';
    }
    $tag = $kind === 'video' ? 'video' : 'audio';
    return '<' . $tag . ' class="post-media" controls preload="metadata"><source src="' . $src . '" type="' . e($mime) . '"></' . $tag . '>';
}

/** Store an uploaded audio file (save_upload() in app.php only handles images/videos). */
function feed_save_audio(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['error' => 'Upload failed.'];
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
    if (is_array($file['error'])) return ['error' => 'Invalid upload.'];
    if ($file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])
        && str_starts_with(feed_detect_mime($file['tmp_name']), 'audio/')) {
        $r = feed_save_audio($file);
    } else {
        $r = save_upload($file, 'post', true);
    }
    return isset($r['error']) ? ['error' => $r['error']] : ['path' => $r['path']];
}

/** Clean user post text: trim, cap length, remove the media delimiter. */
function feed_clean_text(string $text, int $max): string
{
    $text = str_replace(FEED_MEDIA_DELIM, '', $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return mb_substr(trim($text), 0, $max);
}

/** A post the viewer may interact with: published, or the viewer's own. */
/**
 * SQL condition: may viewer $uid see posts written by "$alias.user_id"?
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

function feed_get_visible_post(int $postId, int $uid): ?array
{
    if ($postId <= 0) return null;
    return db_one(
        "SELECT p.id, p.user_id, p.status, p.content FROM posts p
          WHERE p.id = ? AND (p.status = 'published' OR p.user_id = ?) AND " . feed_privacy_sql('p'),
        array_merge([$postId, $uid], feed_privacy_params($uid))
    );
}

function feed_fail(string $msg, int $status = 400): void
{
    json_response(['success' => false, 'message' => $msg, 'error' => $msg], $status);
}

function feed_like_count(int $postId): int
{
    return (int)(db_one('SELECT COUNT(*) AS cnt FROM post_likes WHERE post_id = ?', [$postId])['cnt'] ?? 0);
}

function feed_comment_count(int $postId): int
{
    return (int)(db_one('SELECT COUNT(*) AS cnt FROM post_comments WHERE post_id = ?', [$postId])['cnt'] ?? 0);
}

/** AJAX: toggle like. Response {success, liked, like_count}. */
function feed_action_toggle_like(int $uid): void
{
    if (!rate_limit('like', 60, 60)) feed_fail('You are doing that too fast. Please wait a moment.', 429);
    $postId = post_int('post_id');
    $post = feed_get_visible_post($postId, $uid);
    if (!$post) feed_fail('Post not found.', 404);

    // Delete first: if nothing was deleted the user had not liked it yet -> insert.
    $del = db_query('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?', [$postId, $uid]);
    if ($del->affected_rows > 0) {
        $liked = false;
        removeNotification((int)$post['user_id'], $uid, 'like', $postId);
    } else {
        db_query('INSERT IGNORE INTO post_likes (post_id, user_id) VALUES (?, ?)', [$postId, $uid]);
        $liked = true;
        removeNotification((int)$post['user_id'], $uid, 'like', $postId); // de-duplicate
        addNotification((int)$post['user_id'], $uid, 'like', $postId, 'liked your post');
    }
    json_response(['success' => true, 'liked' => $liked, 'like_count' => feed_like_count($postId)]);
}

/** AJAX: add comment. Response {success, comment_count, comment:{name,text}}. */
function feed_action_add_comment(int $uid, string $displayName): void
{
    if (!rate_limit('comment', 20, 60)) feed_fail('You are commenting too fast. Please wait a moment.', 429);
    $postId = post_int('post_id');
    $raw = $_POST['comment'] ?? '';
    $comment = is_string($raw) ? feed_clean_text($raw, FEED_COMMENT_MAX + 1) : '';
    if ($comment === '') feed_fail('Comment cannot be empty.');
    if (mb_strlen($comment) > FEED_COMMENT_MAX) feed_fail('Comment is too long (max ' . FEED_COMMENT_MAX . ' characters).');
    $post = feed_get_visible_post($postId, $uid);
    if (!$post) feed_fail('Post not found.', 404);

    db_query('INSERT INTO post_comments (post_id, user_id, comment) VALUES (?, ?, ?)', [$postId, $uid, $comment]);
    addNotification((int)$post['user_id'], $uid, 'comment', $postId, 'commented on your post');

    json_response([
        'success' => true,
        'comment_count' => feed_comment_count($postId),
        'comment' => ['name' => $displayName, 'text' => $comment],
    ]);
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
    if ($media && preg_match('~^uploads/[A-Za-z0-9_.-]+$~', $media)) {
        delete_upload($media);
    } elseif ($media) {
        // Legacy file names (spaces etc.): unlink only if it is really inside uploads/.
        $dir = realpath(PUBLIC_ROOT . '/uploads');
        $full = realpath(PUBLIC_ROOT . '/' . $media);
        if ($dir && $full && str_starts_with($full, $dir . DIRECTORY_SEPARATOR) && is_file($full)) @unlink($full);
    }
    return true;
}

function feed_action_delete_post(int $uid): void
{
    $postId = post_int('post_id');
    if (!feed_delete_post($postId, $uid)) feed_fail('Post not found or not yours.', 404);
    json_response(['success' => true]);
}

/**
 * Add 'liked' (bool) and 'comments' (list) to each post row using two queries total.
 * Rows need 'id'.
 */
function feed_attach_extras(array $posts, int $uid): array
{
    if (!$posts) return $posts;
    $ids = array_map(fn($p) => (int)$p['id'], $posts);
    $in = implode(',', array_fill(0, count($ids), '?'));

    $liked = [];
    foreach (db_all("SELECT post_id FROM post_likes WHERE user_id = ? AND post_id IN ($in)", array_merge([$uid], $ids)) as $r) {
        $liked[(int)$r['post_id']] = true;
    }
    $comments = [];
    $rows = db_all(
        "SELECT c.post_id, c.comment, c.created_at, u.first_name
           FROM post_comments c LEFT JOIN users u ON u.id = c.user_id
          WHERE c.post_id IN ($in)
          ORDER BY c.created_at ASC, c.id ASC",
        $ids
    );
    foreach ($rows as $r) {
        $comments[(int)$r['post_id']][] = $r;
    }
    foreach ($posts as &$p) {
        $p['liked'] = isset($liked[(int)$p['id']]);
        $p['comments'] = $comments[(int)$p['id']] ?? [];
    }
    unset($p);
    return $posts;
}

/** Render a published post card (shared markup for feed.php and post.php). */
function feed_render_post_card(array $post, int $uid, bool $withShare = false): string
{
    [$text, $media] = feed_split_content($post['content']);
    $id = (int)$post['id'];
    $own = (int)$post['user_id'] === $uid;
    $name = trim(($post['first_name'] ?? '') . ' ' . ($post['last_name'] ?? ''));
    if ($name === '') $name = 'Deleted user';
    $liked = !empty($post['liked']);
    $comments = $post['comments'] ?? [];
    $created = !empty($post['created_at']) ? date('M j, Y g:i A', strtotime($post['created_at'])) : '';

    ob_start(); ?>
    <div class="card post-card" data-postid="<?= $id ?>">
      <div class="card-body position-relative">
        <?php if ($own || $withShare): ?>
          <div class="dropdown position-absolute" style="top:10px; right:10px;">
            <button class="btn btn-sm btn-link p-0" type="button" data-bs-toggle="dropdown" aria-label="Post options"><i class="bi bi-three-dots-vertical"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
              <?php if ($own): ?>
                <li><a class="dropdown-item delete-post" href="#" data-postid="<?= $id ?>">🗑️ Delete</a></li>
              <?php endif; ?>
              <?php if ($withShare): ?>
                <li><a class="dropdown-item share-post" href="#" data-postid="<?= $id ?>">🔗 Share</a></li>
              <?php endif; ?>
            </ul>
          </div>
        <?php endif; ?>
        <strong class="post-author"><?= e($name) ?></strong>
        <?php if ($created): ?><div class="small text-muted"><?= e($created) ?></div><?php endif; ?>
        <?php if ($text !== ''): ?><p class="post-content mb-1" style="white-space:pre-wrap"><?= e($text) ?></p><?php endif; ?>
        <?= feed_render_media($media) ?>
        <div class="d-flex align-items-center mt-2 mb-2">
          <i class="bi <?= $liked ? 'bi-heart-fill red' : 'bi-heart' ?> like-heart" role="button" tabindex="0" aria-label="Like" data-postid="<?= $id ?>" style="cursor:pointer"></i>
          <span class="ms-2 like-count" data-postid="<?= $id ?>"><?= (int)($post['like_count'] ?? 0) ?></span>&nbsp;Likes
          <span class="ms-3">💬 Comments (<span class="comment-count" data-postid="<?= $id ?>"><?= count($comments) ?></span>)</span>
        </div>
        <div class="comment-section">
          <?php foreach ($comments as $c): ?>
            <div class="comment-box"><strong><?= e($c['first_name'] ?? 'Deleted user') ?>:</strong>
              <span><?= e($c['comment']) ?></span>
            </div>
          <?php endforeach; ?>
          <div class="d-flex mt-2 comment-form-row">
            <input type="text" class="form-control me-2 comment-input" maxlength="<?= FEED_COMMENT_MAX ?>" placeholder="Write a comment..." aria-label="Write a comment">
            <button class="btn btn-primary btn-sm add-comment" type="button">Comment</button>
          </div>
        </div>
      </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

/** Shared client-side handlers for like / comment / delete / share (same-page POST endpoint). */
function feed_client_script(): string
{
    return <<<'HTML'
<script>
(function () {
  function post(fd) {
    return fetch(window.location.pathname, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json().catch(function () { return { success: false, message: 'Unexpected server response.' }; }); })
      .catch(function () { return { success: false, message: 'Network error. Please try again.' }; });
  }
  function form(obj) { var fd = new FormData(); Object.keys(obj).forEach(function (k) { fd.append(k, obj[k]); }); return fd; }
  function fail(data, fallback) { alert((data && (data.message || data.error)) || fallback); }

  function toggleLike(heart) {
    if (heart.dataset.busy) return;
    heart.dataset.busy = '1';
    var postId = heart.dataset.postid;
    post(form({ action: 'toggle_like', post_id: postId })).then(function (data) {
      delete heart.dataset.busy;
      if (!data || data.success === false) return fail(data, 'Could not update like.');
      document.querySelectorAll('.like-count[data-postid="' + postId + '"]').forEach(function (c) { c.textContent = data.like_count; });
      // The same post can be on the page twice (post.php: shared post + "My Posts"): keep both hearts in sync.
      document.querySelectorAll('.like-heart[data-postid="' + postId + '"]').forEach(function (h) {
        h.classList.toggle('red', !!data.liked);
        h.classList.toggle('bi-heart-fill', !!data.liked);
        h.classList.toggle('bi-heart', !data.liked);
      });
    });
  }

  function addComment(btn) {
    var card = btn.closest('.post-card');
    var postId = card.dataset.postid;
    var input = card.querySelector('.comment-input');
    var text = input.value.trim();
    if (!text) return;
    btn.disabled = true;
    post(form({ action: 'add_comment', post_id: postId, comment: text })).then(function (data) {
      btn.disabled = false;
      if (!data || !data.success) return fail(data, 'Comment failed.');
      var box = document.createElement('div'); box.className = 'comment-box';
      var s = document.createElement('strong'); s.textContent = ((data.comment && data.comment.name) || 'You') + ':';
      var span = document.createElement('span'); span.textContent = (data.comment && data.comment.text) || text;
      box.appendChild(s); box.appendChild(document.createTextNode(' ')); box.appendChild(span);
      var row = card.querySelector('.comment-form-row');
      row.parentNode.insertBefore(box, row);
      var cnt = card.querySelector('.comment-count'); if (cnt) cnt.textContent = data.comment_count;
      input.value = '';
    });
  }

  document.addEventListener('click', function (e) {
    var el;
    if ((el = e.target.closest('.like-heart'))) { toggleLike(el); return; }
    if ((el = e.target.closest('.add-comment'))) { e.preventDefault(); addComment(el); return; }
    if ((el = e.target.closest('.delete-post'))) {
      e.preventDefault();
      if (!confirm('Are you sure you want to delete this post?')) return;
      var postId = el.dataset.postid;
      post(form({ action: 'delete_post', post_id: postId })).then(function (data) {
        if (!data || !data.success) return fail(data, 'Delete failed.');
        document.querySelectorAll('.post-card[data-postid="' + postId + '"]').forEach(function (c) { c.remove(); });
      });
      return;
    }
    if ((el = e.target.closest('.share-post'))) {
      e.preventDefault();
      var url = new URL('post.php', window.location.href); url.search = '?post=' + encodeURIComponent(el.dataset.postid);
      if (navigator.share) { navigator.share({ title: 'Check this post', url: url.href }).catch(function () {}); }
      else if (navigator.clipboard) { navigator.clipboard.writeText(url.href).then(function () { alert('Link copied to clipboard'); }); }
      else { prompt('Copy this link:', url.href); }
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('comment-input')) {
      e.preventDefault();
      var btn = e.target.closest('.post-card').querySelector('.add-comment'); if (btn) addComment(btn);
    } else if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('like-heart')) {
      e.preventDefault(); toggleLike(e.target);
    }
  });
})();
</script>
HTML;
}
