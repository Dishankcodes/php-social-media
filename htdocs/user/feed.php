<?php
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';
require_once dirname(__DIR__) . '/includes/feed_lib.php';

$user_id = require_login();

// Older clients POST their actions here: the same handler as user/post.php.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    feed_handle_action($user_id);
}

$page = min(10000, max(1, get_int('page', 1)));
$has_more = false;
$posts = feed_fetch_posts($user_id, ['author_id' => null, 'page' => $page, 'include_drafts' => false], $has_more);
$draft_count = feed_count_drafts($user_id);
$feed_url = route('feed');

app_header('Feed', 'feed', [
    'msg_count_url' => route('messages', ['count' => 1]),
    'description' => 'The latest posts from people on ' . sf_site_name() . '.',
    'aside' => function () use ($user_id, $feed_url) {
        feed_render_me_panel($user_id);
        feed_render_suggestions($user_id, $feed_url);
    },
]);
?>
<header class="sf-pagehead">
    <h1>Feed</h1>
    <div class="sf-pagehead__actions">
        <a class="sf-btn sf-btn--quiet sf-btn--sm" href="<?= e(route('post', ['new' => 1])) ?>" data-drafts-link<?= $draft_count ? '' : ' hidden' ?>>
            Drafts <span class="sf-badge" data-drafts-count><?= (int) $draft_count ?></span>
        </a>
    </div>
</header>

<ol class="sf-thread" data-feed-thread>
    <?php if ($page === 1) echo feed_render_composer($feed_url); ?>
    <?php foreach ($posts as $post) echo feed_render_post($post, $user_id); ?>
</ol>

<?php if (!$posts && $page === 1): ?>
    <div class="sf-empty" data-feed-empty>
        <div class="sf-empty__icon"><i class="bi bi-water" aria-hidden="true"></i></div>
        <p class="sf-empty__title">Your feed is empty</p>
        <p>Follow a few people and their posts will show up here. You can also write the first post above.</p>
        <a class="sf-btn sf-btn--primary" href="<?= e(route('search')) ?>">Find people</a>
    </div>
<?php elseif (!$posts): ?>
    <div class="sf-empty">
        <div class="sf-empty__icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></div>
        <p class="sf-empty__title">You're all caught up</p>
        <p>There are no older posts. Head back to the latest ones.</p>
        <a class="sf-btn sf-btn--primary" href="<?= e($feed_url) ?>">Back to latest</a>
    </div>
<?php endif; ?>

<?php if ($posts && ($has_more || $page > 1)): ?>
    <nav class="sf-feed-more" aria-label="More posts" data-feed-more>
        <?php if ($has_more): ?>
            <a class="sf-btn sf-btn--secondary" href="<?= e(route('feed', ['page' => $page + 1])) ?>" data-feed="more">Show older posts</a>
        <?php endif; ?>
        <?php if ($page > 1): ?>
            <a class="sf-btn sf-btn--quiet" href="<?= e($feed_url) ?>">Back to latest</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>

<?= feed_client_script() ?>
<?php app_footer();
