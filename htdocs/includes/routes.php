<?php
/**
 * routes.php — one map of every page, so links never hard-code a folder.
 *
 * Loaded at the end of includes/app.php. Use in pages and layouts:
 *   route('feed')                       -> http://host/base/user/feed.php
 *   route('profile', ['id' => 7])       -> http://host/base/user/profile.php?id=7
 *   asset('css/sf.css')                 -> http://host/base/assets/css/sf.css?v=1732700000
 *   media_url($post['media'])           -> absolute URL for 'uploads/...' paths, '' otherwise
 *   current_route_is('feed')            -> true on user/feed.php
 */

if (!function_exists('url')) {
    require_once __DIR__ . '/app.php';
}

/** Route name => path relative to BASE_URL. */
const ROUTES = [
    // Public
    'home'             => 'index.php',
    'about'            => 'about.php',
    'help'             => 'help.php',
    'contact'          => 'contact.php',
    'privacy'          => 'privacy.php',
    'terms'            => 'terms.php',
    'sitemap'          => 'sitemap.php',
    // Auth
    'login'            => 'auth/login.php',
    'register'         => 'auth/register.php',
    'forgot'           => 'auth/forgot-password.php',
    'complete_profile' => 'auth/complete-profile.php',
    'logout'           => 'auth/logout.php',
    'google_login'     => 'auth/google-login.php',
    'google_callback'  => 'auth/google-callback.php',
    // Signed-in members
    'feed'             => 'user/feed.php',
    'post'             => 'user/post.php',
    'profile'          => 'user/profile.php',
    'search'           => 'user/search.php',
    'messages'         => 'user/messages.php',
    'notifications'    => 'user/notifications.php',
    'settings'         => 'user/settings.php',
    'feedback'         => 'user/feedback.php',
    // Admin
    'admin'            => 'admin/index.php',
    'admin_users'      => 'admin/users.php',
    'admin_posts'      => 'admin/posts.php',
    'admin_team'       => 'admin/team.php',
    'admin_feedback'   => 'admin/feedback.php',
    'admin_settings'   => 'admin/settings.php',
    'admin_profile'    => 'admin/profile.php',
    'admin_setup'      => 'admin/setup.php',
];

/** Path (relative to BASE_URL) of a named page. */
function route_path(string $name): string
{
    static $resolved = [];
    if (isset($resolved[$name])) {
        return $resolved[$name];
    }
    $path = ROUTES[$name] ?? null;
    if ($path === null) {
        error_log('[SocialFlow] Unknown route: ' . $name);
        return ROUTES['home'];
    }
    return $resolved[$name] = $path;
}

/** Absolute URL of a named page. Unknown names fall back to the home page (and are logged). */
function route(string $name, array $query = []): string
{
    $u = url(route_path($name));
    if ($query) {
        $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        if ($qs !== '') {
            $u .= '?' . $qs;
        }
    }
    return $u;
}

/** Absolute URL of a file in assets/, with ?v=<mtime> so browsers refetch it after a change. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $u = url('assets/' . $path);
    $file = PUBLIC_ROOT . '/assets/' . $path;
    if (strpos($path, '..') === false && is_file($file)) {
        $u .= '?v=' . filemtime($file);
    }
    return $u;
}

/** Absolute URL for a stored upload path ('uploads/abc.jpg'); '' for anything else (never trust DB paths). */
function media_url(?string $uploadsPath): string
{
    if ($uploadsPath && preg_match('~^uploads/[A-Za-z0-9_.-]+$~', $uploadsPath)) {
        return url($uploadsPath);
    }
    return '';
}

/** True when the current script is the page behind $name (compares paths relative to the web root). */
function current_route_is(string $name): bool
{
    if (!isset(ROUTES[$name])) {
        return false;
    }
    $path = route_path($name);
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $root = str_replace('\\', '/', PUBLIC_ROOT);
    if ($script !== '' && strncasecmp($script, $root . '/', strlen($root) + 1) === 0) {
        return strcasecmp(substr($script, strlen($root) + 1), $path) === 0;
    }
    // Fallback: compare the end of SCRIPT_NAME.
    $sn = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    return $sn !== '' && substr($sn, -strlen('/' . $path)) === '/' . $path;
}
