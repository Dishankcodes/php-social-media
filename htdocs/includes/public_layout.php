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
 */

if (!function_exists('e')) {
    require_once __DIR__ . '/app.php';
}

/** Current page filename, e.g. "about.php" (only safe characters). */
function public_current_page(): string
{
    $page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    return preg_match('/^[A-Za-z0-9_-]+\.php$/', $page) ? $page : 'index.php';
}

function public_header(string $title, string $active, string $description = ''): void
{
    $siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
    $fullTitle = $title !== '' ? $title . ' · ' . $siteName : $siteName;
    if ($description === '') {
        $description = $siteName . ' is an open-source social network built with PHP and MySQL as a student portfolio project.';
    }
    $page = public_current_page();
    $canonical = url($page === 'index.php' ? '' : $page);
    $loggedIn = (bool) current_user_id();

    $nav = [
        'home'    => ['index.php', 'Home'],
        'about'   => ['about.php', 'About'],
        'help'    => ['help.php', 'Help'],
        'contact' => ['contact.php', 'Contact'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($fullTitle) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <link rel="canonical" href="<?= e($canonical) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:title" content="<?= e($fullTitle) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:url" content="<?= e($canonical) ?>">
    <meta name="theme-color" content="#f6f8fb" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0d1520" media="(prefers-color-scheme: dark)">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/public.css">
    <script>
    (function () {
        var t = null;
        try { t = localStorage.getItem('sf-theme'); } catch (err) { t = null; }
        if (t !== 'light' && t !== 'dark') {
            t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
        }
        document.documentElement.setAttribute('data-theme', t);
        document.documentElement.setAttribute('data-bs-theme', t);
    })();
    </script>
</head>
<body class="pub">
<a class="pub-skip" href="#main">Skip to content</a>

<header class="pub-header">
    <nav class="navbar navbar-expand-md pub-nav" aria-label="Main">
        <div class="container pub-container">
            <a class="pub-brand" href="index.php" aria-label="<?= e($siteName) ?> home">
                <img src="assets/img/favicon.svg" alt="" width="32" height="32">
                <span><?= e($siteName) ?></span>
            </a>
            <button class="navbar-toggler pub-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav"
                    aria-controls="pubNav" aria-expanded="false" aria-label="Toggle navigation">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <div class="collapse navbar-collapse" id="pubNav">
                <ul class="navbar-nav pub-links">
                    <?php foreach ($nav as $key => [$href, $label]): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= $active === $key ? ' active' : '' ?>" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="pub-actions">
                    <button type="button" class="pub-theme" data-theme-toggle aria-label="Switch colour theme" title="Switch colour theme">
                        <i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i>
                    </button>
                    <?php if ($loggedIn): ?>
                        <a class="btn pub-btn pub-btn-primary" href="feed.php">Open app</a>
                    <?php else: ?>
                        <a class="btn pub-btn pub-btn-ghost" href="login.php">Log in</a>
                        <a class="btn pub-btn pub-btn-primary" href="register.php">Sign up</a>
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
    $siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
    ?>
</main>

<footer class="pub-footer">
    <div class="container pub-container">
        <div class="pub-footer-grid">
            <div class="pub-footer-about">
                <a class="pub-brand" href="index.php">
                    <img src="assets/img/favicon.svg" alt="" width="28" height="28">
                    <span><?= e($siteName) ?></span>
                </a>
                <p>A small social network for sharing posts, following people and sending messages.</p>
                <p class="pub-footer-owner">
                    An open-source student project<?php if (SITE_OWNER !== ''): ?> by
                        <?php if (SITE_OWNER_URL !== ''): ?><a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a><?php else: ?><?= e(SITE_OWNER) ?><?php endif; ?><?php endif; ?>.
                </p>
            </div>
            <nav aria-labelledby="ft-product">
                <h2 id="ft-product">Product</h2>
                <ul>
                    <li><a href="index.php#features">Features</a></li>
                    <li><a href="register.php">Sign up</a></li>
                    <li><a href="login.php">Log in</a></li>
                </ul>
            </nav>
            <nav aria-labelledby="ft-resources">
                <h2 id="ft-resources">Resources</h2>
                <ul>
                    <li><a href="help.php">Help &amp; FAQ</a></li>
                    <?php if (SITE_REPO_URL !== ''): ?>
                        <li><a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">Source code on GitHub</a></li>
                    <?php endif; ?>
                    <li><a href="contact.php">Report a problem</a></li>
                </ul>
            </nav>
            <nav aria-labelledby="ft-legal">
                <h2 id="ft-legal">Legal</h2>
                <ul>
                    <li><a href="privacy.php">Privacy Policy</a></li>
                    <li><a href="terms.php">Terms of Use</a></li>
                    <li><a href="contact.php">Contact</a></li>
                </ul>
            </nav>
        </div>
        <div class="pub-footer-bottom">
            <span>&copy; <?= e(date('Y')) ?> <?= e($siteName) ?></span>
            <span>Not affiliated with any other social network.</span>
        </div>
    </div>
</footer>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/public.js"></script>
</body>
</html>
<?php
}
