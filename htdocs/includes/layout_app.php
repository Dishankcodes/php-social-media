<?php
/**
 * layout_app.php — chrome for signed-in member pages (user/*.php).
 *
 *   require_once dirname(__DIR__) . '/includes/app.php';
 *   require_once dirname(__DIR__) . '/includes/layout_app.php';
 *   $uid = require_login();
 *   app_header('Feed', 'feed', ['aside' => function () { ... }]);
 *   ... page content (inside <main id="main" class="sf-main">) ...
 *   app_footer();
 *
 * $active: feed | search | messages | notifications | profile | settings | post | feedback | ''.
 * $opts:
 *   'description' => string   meta description
 *   'aside'       => callable  echoes the right column (desktop >= 992px only)
 *   'wide'        => bool      wider column (up to 960px), no aside
 *   'body_class'  => string    extra classes on <body>
 *   'head'        => string    extra trusted HTML for <head> (rarely needed)
 *   'jquery'      => bool      load jQuery (default true)
 */

require_once __DIR__ . '/layout_common.php';

$GLOBALS['__sf_app_opts'] = [];
$GLOBALS['__sf_app_active'] = '';

function app_header(string $title, string $active = '', array $opts = []): void
{
    $GLOBALS['__sf_app_opts'] = $opts;
    $GLOBALS['__sf_app_active'] = $active;
    $me = sf_current_member();
    $name = sf_site_name();
    $logoutUrl = route('logout', ['token' => csrf_token()]);
    $profileUrl = $me ? route('profile', ['id' => (int) $me['id']]) : route('profile');
    $newPostUrl = route('post', ['new' => 1]);

    $nav = [
        'feed'          => ['Feed', 'bi-house', 'bi-house-fill'],
        'search'        => ['Search', 'bi-search', 'bi-search'],
        'messages'      => ['Messages', 'bi-chat', 'bi-chat-fill'],
        'notifications' => ['Notifications', 'bi-bell', 'bi-bell-fill'],
        'profile'       => ['Profile', 'bi-person', 'bi-person-fill'],
        'settings'      => ['Settings', 'bi-gear', 'bi-gear-fill'],
    ];
    $hasAside = !empty($opts['aside']) && is_callable($opts['aside']) && empty($opts['wide']);
    $gridClass = 'sf-app' . (!empty($opts['wide']) ? ' sf-app--wide' : ($hasAside ? '' : ' sf-app--noaside'));

    sf_head([
        'title' => sf_page_title($title),
        'description' => (string) ($opts['description'] ?? ''),
        'noindex' => true,
        'head' => (string) ($opts['head'] ?? ''),
    ]);
    ?>
<body class="sf-app-body<?= !empty($opts['body_class']) ? ' ' . e($opts['body_class']) : '' ?>"<?php if ($me): ?> data-count-url="<?= e(route('notifications', ['count' => 1])) ?>"<?php endif; ?><?php if ($me && !empty($opts['msg_count_url'])): ?> data-msg-count-url="<?= e($opts['msg_count_url']) ?>"<?php endif; ?>>
<a class="sf-skip" href="#main">Skip to content</a>

<header class="sf-topbar">
    <a class="sf-wordmark" href="<?= e(route('feed')) ?>"><?= sf_mark(false, 28) ?><span><?= e($name) ?></span></a>
    <div class="sf-topbar__actions">
        <a class="sf-topbar__btn" href="<?= e(route('notifications')) ?>" aria-label="Notifications"<?= sf_current('notifications', $active) ?>>
            <i class="bi <?= $active === 'notifications' ? 'bi-bell-fill' : 'bi-bell' ?>" aria-hidden="true"></i>
            <span class="sf-count" data-unread-badge hidden></span>
        </a>
        <div class="sf-menuwrap">
            <button type="button" class="sf-topbar__btn" data-sf-menu aria-controls="sf-topmenu" aria-label="More options">
                <i class="bi bi-three-dots" aria-hidden="true"></i>
            </button>
            <div class="sf-menu" id="sf-topmenu" hidden>
                <?php app_me_menu_items($profileUrl, $logoutUrl); ?>
            </div>
        </div>
    </div>
</header>

<div class="<?= e($gridClass) ?>">
    <nav class="sf-rail" aria-label="Main">
        <a class="sf-wordmark" href="<?= e(route('feed')) ?>"><?= sf_mark() ?><span><?= e($name) ?></span></a>
        <ul class="sf-nav">
            <?php foreach ($nav as $key => [$label, $icon, $iconOn]): ?>
            <li>
                <a class="sf-nav__link" href="<?= e($key === 'profile' ? $profileUrl : route($key)) ?>"<?= sf_current($key, $active) ?>>
                    <i class="bi <?= $active === $key ? $iconOn : $icon ?>" aria-hidden="true"></i>
                    <span class="sf-nav__label"><?= e($label) ?></span>
                    <?php if ($key === 'notifications'): ?><span class="sf-count" data-unread-badge hidden></span><?php endif; ?>
                    <?php if ($key === 'messages' && !empty($opts['msg_count_url'])): ?><span class="sf-count" data-unread-msg-badge hidden></span><?php endif; ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <a class="sf-btn sf-btn--primary sf-rail__new" href="<?= e($newPostUrl) ?>" data-sf-compose<?= $active === 'post' ? ' aria-current="page"' : '' ?> aria-label="New post">
            <i class="bi bi-plus-lg" aria-hidden="true"></i><span class="sf-nav__label">New post</span>
        </a>
        <div class="sf-rail__me">
            <div class="sf-menu sf-menu--up" id="sf-memenu" hidden>
                <?php app_me_menu_items($profileUrl, $logoutUrl); ?>
            </div>
            <button type="button" class="sf-me" data-sf-menu aria-controls="sf-memenu" aria-label="Account menu">
                <?php if ($me): ?>
                    <img class="sf-avatar sf-avatar--sm" src="<?= e($me['avatar']) ?>" alt="" width="32" height="32">
                    <span class="sf-me__text">
                        <span class="sf-me__name"><?= e($me['name']) ?></span>
                        <span class="sf-me__sub"><?= e($me['email']) ?></span>
                    </span>
                <?php else: ?>
                    <img class="sf-avatar sf-avatar--sm" src="<?= e(asset('img/default-avatar.svg')) ?>" alt="" width="32" height="32">
                    <span class="sf-me__text"><span class="sf-me__name">Guest</span><span class="sf-me__sub">Not logged in</span></span>
                <?php endif; ?>
                <i class="bi bi-three-dots" aria-hidden="true"></i>
            </button>
        </div>
    </nav>

    <main id="main" class="sf-main" tabindex="-1">
<?php
}

/** Items of the account menu (rail and mobile top bar). */
function app_me_menu_items(string $profileUrl, string $logoutUrl): void
{
    ?>
                <a class="sf-menu__item" href="<?= e($profileUrl) ?>"><i class="bi bi-person" aria-hidden="true"></i>View profile</a>
                <a class="sf-menu__item" href="<?= e(route('settings')) ?>"><i class="bi bi-gear" aria-hidden="true"></i>Settings</a>
                <a class="sf-menu__item" href="<?= e(route('feedback')) ?>"><i class="bi bi-chat-square-text" aria-hidden="true"></i>Send feedback</a>
                <a class="sf-menu__item" href="<?= e(route('help')) ?>"><i class="bi bi-question-circle" aria-hidden="true"></i>Help</a>
                <button type="button" class="sf-menu__item" data-theme-toggle data-theme-keep-title><i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i><span data-theme-label>Dark theme</span></button>
                <hr class="sf-menu__sep">
                <a class="sf-menu__item" href="<?= e($logoutUrl) ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Log out</a>
    <?php
}

function app_footer(): void
{
    $opts = $GLOBALS['__sf_app_opts'] ?? [];
    $active = (string) ($GLOBALS['__sf_app_active'] ?? '');
    $hasAside = !empty($opts['aside']) && is_callable($opts['aside']) && empty($opts['wide']);
    $me = sf_current_member();
    $profileUrl = $me ? route('profile', ['id' => (int) $me['id']]) : route('profile');
    $tabs = [
        'feed'     => ['Feed', 'bi-house', 'bi-house-fill', route('feed')],
        'search'   => ['Search', 'bi-search', 'bi-search', route('search')],
        'post'     => ['New post', 'bi-plus-lg', 'bi-plus-lg', route('post', ['new' => 1])],
        'messages' => ['Messages', 'bi-chat', 'bi-chat-fill', route('messages')],
        'profile'  => ['Profile', 'bi-person', 'bi-person-fill', $profileUrl],
    ];
    ?>
    </main>
<?php if ($hasAside): ?>
    <aside class="sf-aside" aria-label="Related">
        <?php ($opts['aside'])(); ?>
    </aside>
<?php endif; ?>
</div>

<nav class="sf-tabbar" aria-label="Main">
<?php foreach ($tabs as $key => [$label, $icon, $iconOn, $href]):
    $on = $key === $active; ?>
    <a href="<?= e($href) ?>"<?= $key === 'post' ? ' class="sf-tabbar__new" data-sf-compose' : '' ?><?= $on ? ' aria-current="page"' : '' ?>>
        <i class="bi <?= $on ? $iconOn : $icon ?>" aria-hidden="true"></i><span><?= e($label) ?></span>
        <?php if ($key === 'messages' && !empty($opts['msg_count_url'])): ?><span class="sf-count" data-unread-msg-badge hidden></span><?php endif; ?>
    </a>
<?php endforeach; ?>
</nav>

<div class="sf-toasts" role="status" aria-live="polite"></div>
<?php sf_scripts($opts['jquery'] ?? true); ?>
</body>
</html>
<?php
}
