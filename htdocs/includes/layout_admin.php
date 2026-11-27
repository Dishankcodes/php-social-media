<?php
/**
 * layout_admin.php — chrome for admin pages (admin/*.php). Ink rail, wide column, dense tables.
 *
 *   require_once dirname(__DIR__) . '/includes/app.php';
 *   require_once dirname(__DIR__) . '/includes/layout_admin.php';
 *   $role = require_admin();
 *   admin_header('Users', 'users');
 *   ... page content (inside <main id="main" class="sf-main">) ...
 *   admin_footer();
 *
 * $active: dashboard | users | posts | feedback | team | settings | profile | ''.
 * $opts: 'description', 'body_class', 'head', 'jquery' (default true).
 */

require_once __DIR__ . '/layout_common.php';

$GLOBALS['__sf_admin_opts'] = [];

function admin_header(string $title, string $active = '', array $opts = []): void
{
    $GLOBALS['__sf_admin_opts'] = $opts;
    $role = strtolower((string) ($_SESSION['role'] ?? ''));
    $roleLabels = ['superadmin' => 'Superadmin', 'editor' => 'Editor', 'viewer' => 'Viewer'];
    $adminName = (string) ($_SESSION['adminname'] ?? '');

    $nav = [
        'dashboard' => ['Dashboard', 'bi-grid-1x2', 'admin'],
        'users'     => ['Users', 'bi-people', 'admin_users'],
        'posts'     => ['Posts', 'bi-card-text', 'admin_posts'],
        'feedback'  => ['Feedback and messages', 'bi-inbox', 'admin_feedback'],
        'team'      => ['Team', 'bi-person-badge', 'admin_team'],
        'settings'  => ['Settings', 'bi-sliders', 'admin_settings'],
        'profile'   => ['Your profile', 'bi-person', 'admin_profile'],
    ];

    sf_head([
        'title' => sf_page_title($title . ' | Admin'),
        'description' => (string) ($opts['description'] ?? ''),
        'noindex' => true,
        'head' => (string) ($opts['head'] ?? ''),
    ]);
    ?>
<body class="sf-admin-body<?= !empty($opts['body_class']) ? ' ' . e($opts['body_class']) : '' ?>">
<a class="sf-skip" href="#main">Skip to content</a>

<div class="sf-admin">
    <nav class="sf-rail" aria-label="Admin">
        <a class="sf-wordmark" href="<?= e(route('admin')) ?>"><?= sf_mark() ?><span><?= e(sf_site_name()) ?> <small>Admin</small></span></a>
        <ul class="sf-nav">
            <?php foreach ($nav as $key => [$label, $icon, $routeName]): ?>
            <li>
                <a class="sf-nav__link" href="<?= e(route($routeName)) ?>"<?= sf_current($key, $active) ?> title="<?= e($label) ?>">
                    <i class="bi <?= e($icon) ?>" aria-hidden="true"></i><span class="sf-nav__label"><?= e($label) ?></span>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <div class="sf-admin__who">
            <?php if ($adminName !== ''): ?>
                <span class="sf-admin__name"><?= e($adminName) ?></span>
            <?php endif; ?>
            <?php if (isset($roleLabels[$role])): ?>
                <span class="sf-role sf-role--<?= e($role) ?>"><?= e($roleLabels[$role]) ?></span>
            <?php endif; ?>
            <div class="sf-admin__links">
                <a href="<?= e(route('home')) ?>" title="View site"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span>View site</span></a>
                <button type="button" data-theme-toggle><i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i><span>Theme</span></button>
                <a href="<?= e(route('logout', ['token' => csrf_token()])) ?>" title="Log out"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Log out</span></a>
            </div>
        </div>
    </nav>

    <main id="main" class="sf-main" tabindex="-1">
<?php
}

function admin_footer(): void
{
    $opts = $GLOBALS['__sf_admin_opts'] ?? [];
    ?>
    </main>
</div>

<div class="sf-toasts" role="status" aria-live="polite"></div>
<?php sf_scripts($opts['jquery'] ?? true); ?>
</body>
</html>
<?php
}
