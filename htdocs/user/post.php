<?php
/**
 * user/post.php — one post with all its comments (?id=ID, legacy ?post=ID), or the
 * "New post" page (?new=1, also the default) with the composer and your drafts.
 * Every post action of the app POSTs here (see feed_handle_action() in includes/feed_lib.php).
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';
require_once dirname(__DIR__) . '/includes/feed_lib.php';

// require_login() also logs out blocked/suspended accounts, so every action below
// is only reachable by active users.
$user_id = require_login();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    feed_handle_action($user_id);
}

$post_id = get_int('id') ?: get_int('post');
$feed_url = route('feed');

// ---------------------------------------------------------------- single post
if ($post_id > 0) {
    $post = feed_fetch_post($post_id, $user_id);
    $title = 'Post';
    if ($post) {
        $title = 'Post by ' . feed_person_name($post);
    }
    app_header($title, '', [
        'msg_count_url' => route('messages', ['count' => 1]),
        'aside' => function () use ($user_id, $post) {
            feed_render_me_panel($user_id);
            feed_render_suggestions($user_id, $post ? route('post', ['id' => (int) $post['id']]) : route('feed'));
        },
    ]);
    ?>
    <header class="sf-pagehead sf-pagehead--back">
        <a class="sf-btn sf-btn--quiet sf-btn--sm sf-backlink" href="<?= e($feed_url) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back to feed</a>
        <h1><?= $post && $post['status'] === 'draft' ? 'Draft' : 'Post' ?></h1>
    </header>
    <?php if ($post): ?>
        <ol class="sf-thread sf-thread--single">
            <?= feed_render_post($post, $user_id, ['comments' => 'all', 'single' => true]) ?>
        </ol>
    <?php else: ?>
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-eye-slash" aria-hidden="true"></i></div>
            <p class="sf-empty__title">This post isn't available</p>
            <p>It may have been deleted, or its author shares posts with followers only. Check the link, or go back to your feed.</p>
            <a class="sf-btn sf-btn--primary" href="<?= e($feed_url) ?>">Back to feed</a>
        </div>
    <?php endif; ?>
    <?= feed_client_script() ?>
    <?php
    app_footer();
    exit;
}

// ---------------------------------------------------------------- new post + drafts
$drafts = feed_fetch_drafts($user_id);
$new_url = route('post', ['new' => 1]);
app_header('New post', 'post', [
    'msg_count_url' => route('messages', ['count' => 1]),
    'aside' => function () use ($user_id) {
        feed_render_me_panel($user_id);
        ?>
        <section class="sf-panel sf-panel--quiet">
            <p class="sf-small sf-muted">Drafts are only visible to you. Publish one when it's ready and it goes to the top of the feed.</p>
        </section>
        <?php
    },
]);
?>
<header class="sf-pagehead">
    <h1>New post</h1>
    <p>Share a thought, a photo or a short video with the people who follow you.</p>
</header>

<ol class="sf-thread sf-thread--composer">
    <?= feed_render_composer($new_url, 'What do you want to share?', $feed_url) ?>
</ol>

<h2 class="sf-section-title" id="drafts">Your drafts</h2>
<?php if (!$drafts): ?>
    <p class="sf-small sf-muted" data-drafts-empty>No drafts yet. Choose Save draft above to keep a post for later.</p>
<?php endif; ?>
<ol class="sf-thread" data-feed-drafts<?= $drafts ? '' : ' hidden' ?>>
    <?php foreach ($drafts as $d) echo feed_render_post($d, $user_id, ['comments' => 'none']); ?>
</ol>

<?= feed_client_script() ?>
<?php app_footer();
