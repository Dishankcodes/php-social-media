<?php
/**
 * public_layout.php — shared chrome for the PUBLIC pages (home, about, help, contact, privacy, terms).
 *
 *   require_once __DIR__ . '/includes/app.php';
 *   require_once __DIR__ . '/includes/public_layout.php';
 *   public_header('About', 'about', 'What SocialFlow is and who built it.');
 *   ... page markup inside <main id="main"> is opened/closed by the layout ...
 *   public_footer();
 *
 * $active is one of: home, about, help, contact, privacy, terms, '' (none).
 * Styles live in assets/css/sf.css (section 16 for the shell, section 18 for page parts; classes prefixed pub-).
 * Signed-in members see "Open app" (route('feed')) instead of Log in / Sign up.
 */

if (!function_exists('e')) {
    require_once __DIR__ . '/app.php';
}
require_once __DIR__ . '/layout_common.php';

/** Current page filename relative to the web root, e.g. "about.php" (only safe characters). */
function public_current_page(): string
{
    $page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    return preg_match('/^[A-Za-z0-9_-]+\.php$/', $page) ? $page : 'index.php';
}

function public_header(string $title, string $active, string $description = ''): void
{
    $siteName = sf_site_name();
    if ($description === '') {
        $description = $siteName . ' is an open-source social network built with PHP and MySQL as a student portfolio project.';
    }
    $page = public_current_page();
    $canonical = url($page === 'index.php' ? '' : $page);
    $loggedIn = (bool) current_user_id();

    $nav = ['home' => 'Home', 'about' => 'About', 'help' => 'Help', 'contact' => 'Contact'];

    sf_head([
        'title' => sf_page_title($title),
        'description' => $description,
        'canonical' => $canonical,
        'og' => true,
    ]);
    ?>
<body class="pub sf-public">
<a class="pub-skip" href="#main">Skip to content</a>

<header class="pub-header">
    <nav class="navbar navbar-expand-md pub-nav" aria-label="Main">
        <div class="container pub-container">
            <a class="pub-brand" href="<?= e(route('home')) ?>" aria-label="<?= e($siteName) ?> home">
                <?= sf_mark() ?>
                <span><?= e($siteName) ?></span>
            </a>
            <button class="navbar-toggler pub-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav"
                    aria-controls="pubNav" aria-expanded="false" aria-label="Toggle navigation">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <div class="collapse navbar-collapse" id="pubNav">
                <ul class="navbar-nav pub-links">
                    <?php foreach ($nav as $key => $label): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= $active === $key ? ' active' : '' ?>" href="<?= e(route($key)) ?>"<?= sf_current($key, $active) ?>><?= e($label) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="pub-actions">
                    <button type="button" class="pub-theme" data-theme-toggle aria-label="Switch colour theme" title="Switch colour theme">
                        <i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i>
                    </button>
                    <?php if ($loggedIn): ?>
                        <a class="sf-btn sf-btn--primary" href="<?= e(route('feed')) ?>">Open app</a>
                    <?php else: ?>
                        <a class="sf-btn sf-btn--quiet" href="<?= e(route('login')) ?>">Log in</a>
                        <a class="sf-btn sf-btn--primary" href="<?= e(route('register')) ?>">Sign up</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
</header>

<main id="main" tabindex="-1">
<?php
}

function public_footer(): void
{
    $siteName = sf_site_name();
    ?>
</main>

<footer class="pub-footer">
    <div class="container pub-container">
        <div class="pub-footer-grid">
            <div class="pub-footer-about">
                <a class="pub-brand" href="<?= e(route('home')) ?>">
                    <?= sf_mark(false, 28) ?>
                    <span><?= e($siteName) ?></span>
                </a>
                <p>A small, calm social network for people you actually know.</p>
                <p class="pub-footer-owner">
                    An open-source student project<?php if (SITE_OWNER !== ''): ?> by
                        <?php if (SITE_OWNER_URL !== ''): ?><a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a><?php else: ?><?= e(SITE_OWNER) ?><?php endif; ?><?php endif; ?>.
                </p>
            </div>
            <nav aria-labelledby="ft-product">
                <h2 id="ft-product">Product</h2>
                <ul>
                    <li><a href="<?= e(route('home')) ?>#features">Features</a></li>
                    <?php if (current_user_id()): ?>
                        <li><a href="<?= e(route('feed')) ?>">Open app</a></li>
                    <?php else: ?>
                        <li><a href="<?= e(route('register')) ?>">Sign up</a></li>
                        <li><a href="<?= e(route('login')) ?>">Log in</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
            <nav aria-labelledby="ft-resources">
                <h2 id="ft-resources">Resources</h2>
                <ul>
                    <li><a href="<?= e(route('help')) ?>">Help centre</a></li>
                    <?php if (SITE_REPO_URL !== ''): ?>
                        <li><a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">Source code on GitHub</a></li>
                    <?php endif; ?>
                    <li><a href="<?= e(route('contact')) ?>">Report a problem</a></li>
                </ul>
            </nav>
            <nav aria-labelledby="ft-legal">
                <h2 id="ft-legal">Legal</h2>
                <ul>
                    <li><a href="<?= e(route('privacy')) ?>">Privacy policy</a></li>
                    <li><a href="<?= e(route('terms')) ?>">Terms of use</a></li>
                    <li><a href="<?= e(route('contact')) ?>">Contact</a></li>
                </ul>
            </nav>
        </div>
        <div class="pub-footer-bottom">
            <span>&copy; <?= e(date('Y')) ?> <?= e($siteName) ?></span>
            <span>Not affiliated with any other social network.</span>
        </div>
    </div>
</footer>

<div class="sf-toasts" role="status" aria-live="polite"></div>
<?php sf_scripts(false); ?>
</body>
</html>
<?php
}
