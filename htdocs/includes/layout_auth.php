<?php
/**
 * layout_auth.php — split-screen chrome for auth pages (auth/*.php).
 * The auth shell (story panel + form column). It replaced the old includes/auth_chrome.php, which is deleted.
 *
 *   require_once dirname(__DIR__) . '/includes/app.php';
 *   require_once dirname(__DIR__) . '/includes/layout_auth.php';
 *   auth_header('Log in', ['description' => '...']);
 *   <h1>Log in</h1> <p class="sf-auth__lead">...</p> <form>...</form>
 *   auth_footer();
 *
 * $opts: 'description', 'wide' (bool, 560px form column for longer forms), 'body_class', 'head', 'jquery' (default false).
 */

require_once __DIR__ . '/layout_common.php';

$GLOBALS['__sf_auth_opts'] = [];

function auth_header(string $title, array $opts = []): void
{
    $GLOBALS['__sf_auth_opts'] = $opts;
    $name = sf_site_name();
    sf_head([
        'title' => sf_page_title($title),
        'description' => (string) ($opts['description'] ?? ''),
        'head' => (string) ($opts['head'] ?? ''),
    ]);
    ?>
<body class="sf-auth-body<?= !empty($opts['body_class']) ? ' ' . e($opts['body_class']) : '' ?>">
<a class="sf-skip" href="#main">Skip to content</a>

<div class="sf-auth<?= !empty($opts['wide']) ? ' sf-auth--wide' : '' ?>">
    <section class="sf-auth__story" aria-label="About <?= e($name) ?>">
        <svg class="sf-auth__motif" viewBox="0 0 520 900" preserveAspectRatio="xMinYMin slice" aria-hidden="true" focusable="false">
            <!-- A quiet sketch of the feed: the thread starts under the logo, posts sit on it as
                 stones, a reply branches off, and one marigold node marks something new. -->
            <g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M16 112V900"/>
                <path d="M16 452h40M16 520h40"/>
                <rect x="52" y="318" width="232" height="96" rx="14"/>
            </g>
            <g fill="currentColor">
                <circle cx="16" cy="172" r="17"/>
                <circle cx="16" cy="282" r="17"/>
                <circle cx="64" cy="452" r="8"/>
                <circle cx="16" cy="624" r="17"/>
            </g>
            <g class="is-text" fill="currentColor">
                <rect x="50" y="160" width="190" height="9" rx="4.5"/>
                <rect x="50" y="178" width="128" height="9" rx="4.5"/>
                <rect x="50" y="270" width="214" height="9" rx="4.5"/>
                <rect x="50" y="288" width="150" height="9" rx="4.5"/>
                <rect x="82" y="448" width="120" height="8" rx="4"/>
                <rect x="82" y="516" width="96" height="8" rx="4"/>
                <rect x="50" y="612" width="176" height="9" rx="4.5"/>
                <rect x="50" y="630" width="110" height="9" rx="4.5"/>
            </g>
            <circle class="is-new" cx="64" cy="520" r="8" fill="currentColor"/>
        </svg>
        <a class="sf-wordmark" href="<?= e(route('home')) ?>"><?= sf_mark(true) ?><span><?= e($name) ?></span></a>
        <div class="sf-auth__words">
            <p class="sf-auth__line">A small, calm social network for people you actually know.</p>
            <p class="sf-auth__note">
                <?= e($name) ?> is an open-source student project<?php if (SITE_OWNER !== ''): ?> by <?= e(SITE_OWNER) ?><?php endif; ?>.
                Passwords are stored hashed and your data is never sold.
                <?php if (SITE_REPO_URL !== ''): ?><a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">Read the source code</a>.<?php endif; ?>
            </p>
            <nav class="sf-auth__legal" aria-label="Legal">
                <a href="<?= e(route('privacy')) ?>">Privacy policy</a>
                <a href="<?= e(route('terms')) ?>">Terms of use</a>
                <a href="<?= e(route('help')) ?>">Help</a>
            </nav>
        </div>
    </section>

    <main id="main" class="sf-auth__main" tabindex="-1">
        <div class="sf-auth__top">
            <a class="sf-wordmark" href="<?= e(route('home')) ?>"><?= sf_mark(false, 28) ?><span><?= e($name) ?></span></a>
            <a class="sf-auth__back" href="<?= e(route('home')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back to home</a>
        </div>
        <div class="sf-auth__card">
<?php
}

function auth_footer(): void
{
    $opts = $GLOBALS['__sf_auth_opts'] ?? [];
    ?>
        </div>
    </main>
</div>

<div class="sf-toasts" role="status" aria-live="polite"></div>
<?php sf_scripts($opts['jquery'] ?? false); ?>
</body>
</html>
<?php
}
