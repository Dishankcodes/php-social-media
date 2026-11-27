<?php
/**
 * layout_common.php — pieces shared by every layout (app, admin, auth, public).
 * Pages never include this directly; the layout files do.
 */

if (!function_exists('route')) {
    require_once __DIR__ . '/app.php';
}

function sf_site_name(): string
{
    return SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
}

/** "Feed | SocialFlow" (the banned list rules out middle dots). */
function sf_page_title(string $title): string
{
    return $title !== '' ? $title . ' | ' . sf_site_name() : sf_site_name();
}

/**
 * Echo <!DOCTYPE html> ... </head>.
 * $o: title (already full), description, canonical, head (extra trusted HTML), og (bool).
 */
function sf_head(array $o): void
{
    $title = (string) ($o['title'] ?? sf_site_name());
    $desc = (string) ($o['description'] ?? '');
    if ($desc === '') {
        $desc = sf_site_name() . ' is a small, calm social network for people you actually know.';
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
<?php if (!empty($o['canonical'])): ?>
    <link rel="canonical" href="<?= e($o['canonical']) ?>">
<?php endif; ?>
<?php if (!empty($o['og'])): ?>
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e(sf_site_name()) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($desc) ?>">
<?php if (!empty($o['canonical'])): ?>
    <meta property="og:url" content="<?= e($o['canonical']) ?>">
<?php endif; ?>
<?php endif; ?>
<?php if (!empty($o['noindex'])): ?>
    <meta name="robots" content="noindex">
<?php endif; ?>
    <meta name="theme-color" content="#F3F6F4" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0E1A1D" media="(prefers-color-scheme: dark)">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preload" href="<?= e(url('assets/fonts/atkinson-hyperlegible-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= e(url('assets/fonts/bricolage-grotesque-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/sf.css')) ?>">
    <?= csrf_meta() ?>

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
<?= $o['head'] ?? '' ?>
</head>
<?php
}

/** Scripts at the end of <body>: jQuery (optional), Bootstrap bundle, CSRF wiring, sf.js, then flash toasts. */
function sf_scripts(bool $jquery = true): void
{
    if ($jquery) {
        echo '<script src="' . e(asset('js/jquery-3.7.1.min.js')) . '"></script>' . "\n";
    }
    echo '<script src="' . e(asset('js/bootstrap.bundle.min.js')) . '"></script>' . "\n";
    echo csrf_script() . "\n";
    echo '<script src="' . e(asset('js/sf.js')) . '"></script>' . "\n";
    sf_flash_toasts();
}

/**
 * Turn pending flash messages into toasts: flash('success'), flash('error') and the
 * older $_SESSION['success'] / $_SESSION['error'] keys. Each is shown once, then removed.
 */
function sf_flash_toasts(): void
{
    $toasts = [];
    foreach (['success' => 'ok', 'error' => 'error', 'info' => 'info'] as $key => $type) {
        $m = flash($key);
        if (is_string($m) && $m !== '') {
            $toasts[] = [$m, $type];
        }
        if (isset($_SESSION[$key])) {
            if (is_string($_SESSION[$key]) && $_SESSION[$key] !== '') {
                $toasts[] = [$_SESSION[$key], $type];
            }
            unset($_SESSION[$key]);
        }
    }
    if (!$toasts) {
        return;
    }
    echo '<script>(function(){var t=' . js($toasts) . ';if(window.SF){t.forEach(function(x){SF.toast(x[0],x[1]);});}})();</script>' . "\n";
}

/** The brand mark (thread motif). $light = version for a coloured background. */
function sf_mark(bool $light = false, int $size = 32): string
{
    return '<img src="' . e(asset($light ? 'img/mark-light.svg' : 'img/favicon.svg')) . '" alt="" width="' . $size . '" height="' . $size . '">';
}

/**
 * The signed-in member for the chrome (name + avatar), queried once per request.
 * Returns null when nobody is logged in or the row is gone.
 */
function sf_current_member(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $uid = current_user_id();
    if (!$uid) {
        return $cache = null;
    }
    $row = db_one(
        'SELECT u.id, u.first_name, u.last_name, u.email, p.profile_pic
           FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
          WHERE u.id = ? LIMIT 1',
        [$uid]
    );
    if (!$row) {
        return $cache = null;
    }
    $row['name'] = trim($row['first_name'] . ' ' . $row['last_name']);
    $row['avatar'] = avatar_url($row['profile_pic'] ?? null);
    return $cache = $row;
}

/** ' aria-current="page"' when $key === $active. */
function sf_current(string $key, string $active): string
{
    return $key === $active ? ' aria-current="page"' : '';
}
