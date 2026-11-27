<?php
/**
 * app.php — shared bootstrap for every page.
 *
 *   require_once __DIR__ . '/includes/app.php';
 *
 * Provides: config, secure session, $conn (mysqli, exceptions on, utf8mb4),
 * escaping, CSRF, auth guards, password hashing/upgrade, safe uploads, JSON helpers.
 */

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);
define('PUBLIC_ROOT', dirname(__DIR__)); // htdocs/ (web root)

// ---------------------------------------------------------------- config
$__cfg = __DIR__ . '/config.php';
if (!is_file($__cfg)) {
    http_response_code(500);
    exit('Missing includes/config.php — copy includes/config.sample.php to includes/config.php and fill it in.');
}
require_once $__cfg;
unset($__cfg);

// Defaults for settings added after a config.php was created (older configs keep working).
foreach ([
    'SITE_NAME' => 'SocialFlow', 'SITE_OWNER' => '', 'SITE_OWNER_URL' => '', 'SITE_REPO_URL' => '',
    'CONTACT_EMAIL' => '', 'UPLOAD_MAX_BYTES' => 5 * 1024 * 1024,
] as $__k => $__v) {
    if (!defined($__k)) define($__k, $__v);
}
unset($__k, $__v);

// ---------------------------------------------------------------- errors
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'development' ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('UTC');

set_exception_handler(function (Throwable $e) {
    error_log('[SocialFlow] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (is_ajax_request()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'error' => 'Server error']);
    } elseif (APP_ENV === 'development') {
        echo '<pre>' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        echo 'Something went wrong. Please try again later.';
    }
    exit;
});

// ---------------------------------------------------------------- security headers
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// ---------------------------------------------------------------- session
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        return true;
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        return true; // InfinityFree / proxies
    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('SFSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---------------------------------------------------------------- database
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('[SocialFlow] DB connect failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Database unavailable. Please try again later.');
}

/** Get the shared connection anywhere (e.g. inside functions). */
function db(): mysqli
{
    global $conn;
    return $conn;
}

/**
 * Run a prepared statement. Types are inferred (i for int, d for float, s otherwise).
 * Returns mysqli_result for SELECT-like queries, otherwise the mysqli_stmt (use ->affected_rows / db()->insert_id).
 */
function db_query(string $sql, array $params = [])
{
    $stmt = db()->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        }
        $stmt->bind_param($types, ...array_values($params));
    }
    $stmt->execute();
    $res = $stmt->get_result();
    return $res === false ? $stmt : $res;
}

function db_one(string $sql, array $params = []): ?array
{
    $res = db_query($sql, $params);
    $row = $res instanceof mysqli_result ? $res->fetch_assoc() : null;
    return $row ?: null;
}

function db_all(string $sql, array $params = []): array
{
    $res = db_query($sql, $params);
    return $res instanceof mysqli_result ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

// ---------------------------------------------------------------- output escaping
/** HTML-escape for element content AND quoted attributes. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Safely embed a PHP value inside <script>: var x = <?= js($val) ?>; */
function js($value): string
{
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

// ---------------------------------------------------------------- CSRF
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input for HTML forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** <meta> tag for JS: read with document.querySelector('meta[name=csrf-token]').content */
function csrf_meta(): string
{
    return '<meta name="csrf-token" content="' . e(csrf_token()) . '">';
}

/**
 * Small script that makes every same-origin jQuery AJAX / fetch POST and every <form method=post>
 * automatically carry the CSRF token. Echo once per page AFTER jQuery (if used) is loaded.
 */
function csrf_script(): string
{
    $t = js(csrf_token());
    return <<<HTML
<script>
(function(){
  var T = {$t};
  window.CSRF_TOKEN = T;
  if (window.jQuery) { jQuery.ajaxSetup({ headers: { 'X-CSRF-Token': T } }); }
  if (window.fetch) {
    var of = window.fetch;
    window.fetch = function(input, init){
      init = init || {};
      var u = (typeof input === 'string') ? input : (input && input.url) || '';
      var same = !/^https?:\/\//i.test(u) || u.indexOf(location.origin) === 0;
      if (same) {
        var h = new Headers(init.headers || {});
        h.set('X-CSRF-Token', T);
        init.headers = h;
        if (!init.credentials) init.credentials = 'same-origin';
      }
      return of.call(this, input, init);
    };
  }
  document.addEventListener('submit', function(ev){
    var f = ev.target;
    if (f && f.method && f.method.toLowerCase() === 'post' && !f.querySelector('input[name=csrf_token]')) {
      var i = document.createElement('input'); i.type = 'hidden'; i.name = 'csrf_token'; i.value = T; f.appendChild(i);
    }
  }, true);
})();
</script>
HTML;
}

function csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $sent);
}

/** Call at the top of every POST handler. Aborts with 403 on failure. */
function csrf_verify(): void
{
    if (csrf_valid())
        return;
    if (is_ajax_request()) {
        json_response(['success' => false, 'error' => 'Invalid or expired security token. Refresh the page.'], 403);
    }
    http_response_code(403);
    exit('Invalid or expired security token. Please go back, refresh the page and try again.');
}

/** Verify CSRF automatically for any POST request. Pages call this once near the top. */
function csrf_protect_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        csrf_verify();
    }
}

// ---------------------------------------------------------------- request / response helpers
function is_ajax_request(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || !empty($_SERVER['HTTP_X_CSRF_TOKEN'])
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || isset($_GET['ajax']);
}

function json_response($data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Redirect to a LOCAL page only (prevents open redirects). */
function redirect(string $to): void
{
    // Allowed: relative paths ('feed.php', '../user/feed.php') and absolute URLs on this site (route()).
    $base = rtrim(BASE_URL, '/') . '/';
    $ownAbsolute = strncasecmp($to, $base, strlen($base)) === 0;
    if (str_contains($to, "\n") || str_contains($to, "\r") || str_contains($to, "\0") || str_contains($to, '\\')
        || (!$ownAbsolute && preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $to))) {
        $to = route('login');
    }
    header('Location: ' . $to);
    exit;
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $m = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $m;
}

function post_str(string $key, int $maxLen = 1000): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $maxLen) : '';
}

function get_int(string $key, int $default = 0): int
{
    $v = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    return $v === false || $v === null ? $default : $v;
}

function post_int(string $key, int $default = 0): int
{
    $v = filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT);
    return $v === false || $v === null ? $default : $v;
}

// ---------------------------------------------------------------- auth
function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/**
 * Fingerprint of a stored password hash. Kept in the session so that a
 * password change/reset ends every other session of that account.
 */
function password_fingerprint(?string $storedHash): string
{
    return hash('sha256', 'sf-session|' . (string) $storedHash);
}

/** Log a user in: regenerates session id to stop session fixation. */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['email'] = $user['email'] ?? '';
    $_SESSION['username'] = $user['username'] ?? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $_SESSION['last_activity'] = time();
    $row = db_one('SELECT password FROM users WHERE id = ?', [(int) $user['id']]);
    $_SESSION['pw_fp'] = password_fingerprint($row['password'] ?? '');
    db_query('UPDATE users SET last_login_at = NOW() WHERE id = ?', [(int) $user['id']]);
    unset($_SESSION['csrf_token']);
}

/**
 * Call after a password row changed: if it belongs to the account logged in
 * on THIS session, refresh the fingerprint so only the other sessions end.
 */
function password_session_sync(string $table, int $id): void
{
    if ($table === 'users' && current_user_id() === $id) {
        $row = db_one('SELECT password FROM users WHERE id = ?', [$id]);
        $_SESSION['pw_fp'] = password_fingerprint($row['password'] ?? '');
    } elseif ($table === 'admins' && (int) ($_SESSION['admin_id'] ?? 0) === $id) {
        $row = db_one('SELECT password FROM admins WHERE id = ?', [$id]);
        $_SESSION['admin_pw_fp'] = password_fingerprint($row['password'] ?? '');
    }
}

function login_admin(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['adminname'] = $admin['adminname'];
    $_SESSION['role'] = $admin['role'];
    $_SESSION['last_activity'] = time();
    $row = db_one('SELECT password FROM admins WHERE id = ?', [(int) $admin['id']]);
    $_SESSION['admin_pw_fp'] = password_fingerprint($row['password'] ?? '');
    db_query('UPDATE admins SET last_login_at = NOW() WHERE id = ?', [(int) $admin['id']]);
    unset($_SESSION['csrf_token']);
}

function logout_all(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Log out, then start a fresh session carrying a message for the login page and send the user there. */
function logout_with_message(string $message, int $ajaxStatus = 401): void
{
    logout_all();
    if (is_ajax_request())
        json_response(['success' => false, 'error' => $message], $ajaxStatus);
    session_id(session_create_id()); // never reuse the old id
    session_start();
    $_SESSION['error'] = $message;
    redirect(route('login'));
}

/**
 * Guard for user pages. Also enforces that the account is still active
 * (blocked/suspended users are logged out immediately), that the password
 * has not changed since this session logged in, and the user's auto-logout
 * (inactivity) timer from settings.auto_logout_timer (hours, 0 = off).
 */
/** $touch = false for background polling, which must not count as user activity. */
function require_login(bool $touch = true): int
{
    $uid = current_user_id();
    if (!$uid) {
        if (is_ajax_request())
            json_response(['success' => false, 'error' => 'Not logged in'], 401);
        redirect(route('login'));
    }
    $u = db_one(
        'SELECT u.status, u.password, s.auto_logout_timer
           FROM users u LEFT JOIN settings s ON s.user_id = u.id
          WHERE u.id = ? LIMIT 1',
        [$uid]
    );
    $st = strtolower((string) ($u['status'] ?? ''));
    if ($u && in_array($st, ['blocked', 'suspended', 'banned'], true)) {
        // Tell the member why they were signed out instead of a silent bounce to the login page.
        logout_with_message($st === 'suspended'
            ? 'Your account is suspended, so you were logged out. Use the contact page to ask the site team about it.'
            : 'Your account has been blocked, so you were logged out. Use the contact page to ask the site team about it.', 403);
    }
    if (!$u || $st === 'deleted') {
        logout_all();
        if (is_ajax_request())
            json_response(['success' => false, 'error' => 'Account unavailable'], 403);
        redirect(route('login'));
    }

    // Password changed/reset elsewhere -> this session is no longer valid.
    $fp = password_fingerprint($u['password'] ?? '');
    if (!isset($_SESSION['pw_fp'])) {
        $_SESSION['pw_fp'] = $fp; // session from before this check existed
    } elseif (!hash_equals((string) $_SESSION['pw_fp'], $fp)) {
        logout_with_message('Your password was changed. Please log in again.');
    }

    // Server-side inactivity timeout.
    $hours = (int) ($u['auto_logout_timer'] ?? 0);
    $last = (int) ($_SESSION['last_activity'] ?? 0);
    if ($hours > 0 && $last > 0 && time() - $last > $hours * 3600) {
        logout_with_message('Your session expired due to inactivity. Please log in again.');
    }
    if ($touch || $last <= 0)
        $_SESSION['last_activity'] = time();
    return $uid;
}

/**
 * Guard for admin pages. $roles = allowed roles; empty = any admin.
 * Roles: superadmin > editor > viewer.
 * The admin is identified by the id stored at login (never by name), so a
 * deleted/renamed account can never be "inherited" by a stale session.
 */
function require_admin(array $roles = []): string
{
    $adminId = isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : 0;
    if ($adminId <= 0 || empty($_SESSION['adminname']) || empty($_SESSION['role'])) {
        if (is_ajax_request())
            json_response(['success' => false, 'error' => 'Admin login required'], 401);
        redirect(route('login', ['tab' => 'admin']));
    }
    // Re-check against DB so a deleted/demoted admin loses access immediately.
    $row = db_one('SELECT id, adminname, role, password FROM admins WHERE id = ?', [$adminId]);
    $fp = $row ? password_fingerprint($row['password'] ?? '') : '';
    if ($row && !isset($_SESSION['admin_pw_fp'])) {
        $_SESSION['admin_pw_fp'] = $fp;
    }
    if (!$row || !hash_equals((string) $_SESSION['admin_pw_fp'], $fp)) {
        logout_all();
        if (is_ajax_request())
            json_response(['success' => false, 'error' => 'Admin login required'], 401);
        // Say why on the admin login tab (password changed elsewhere, or account removed).
        session_id(session_create_id());
        session_start();
        $_SESSION['error'] = $row
            ? 'Your admin password was changed, so you were logged out. Log in with the new password.'
            : 'Your admin account no longer exists, so you were logged out. Ask a superadmin if you still need access.';
        redirect(route('login', ['tab' => 'admin']));
    }
    $_SESSION['adminname'] = $row['adminname'];
    $_SESSION['role'] = $row['role'];
    $_SESSION['admin_id'] = (int) $row['id'];
    if ($roles && !in_array($row['role'], $roles, true)) {
        if (is_ajax_request())
            json_response(['success' => false, 'error' => 'Not allowed for your role'], 403);
        http_response_code(403);
        exit('You do not have permission to do that.');
    }
    return $row['role'];
}

// ---------------------------------------------------------------- passwords
function hash_password(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

/**
 * Verify a password against the stored value. Legacy rows stored plaintext:
 * if the stored value is not a hash and matches exactly, it is upgraded to a
 * hash in-place ($table/$id given). Returns true on success.
 */
function verify_password_and_upgrade(string $plain, ?string $stored, string $table = '', int $id = 0): bool
{
    if ($stored === null || $stored === '')
        return false;
    $info = password_get_info($stored);
    if (!empty($info['algo'])) {
        if (!password_verify($plain, $stored))
            return false;
        if ($table && $id && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            db_query("UPDATE `$table` SET password = ? WHERE id = ?", [hash_password($plain), $id]);
            password_session_sync($table, $id);
        }
        return true;
    }
    // Legacy plaintext
    if (!hash_equals($stored, $plain))
        return false;
    if ($table && $id && in_array($table, ['users', 'admins'], true)) {
        db_query("UPDATE `$table` SET password = ? WHERE id = ?", [hash_password($plain), $id]);
        password_session_sync($table, $id);
    }
    return true;
}

/** Minimum policy: 8+ chars, at least one letter and one number. Returns error string or null. */
function password_policy_error(string $p): ?string
{
    if (strlen($p) < 8)
        return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p))
        return 'Password must contain letters and numbers.';
    if (strlen($p) > 72)
        return 'Password is too long (max 72 characters).';
    return null;
}

// ---------------------------------------------------------------- rate limiting (session + DB-less, simple)
/** Returns true if the action is allowed; tracks attempts per session key within a window. */
function rate_limit(string $key, int $max, int $windowSeconds): bool
{
    $now = time();
    $bucket = $_SESSION['rl'][$key] ?? [];
    $bucket = array_values(array_filter($bucket, fn($t) => $t > $now - $windowSeconds));
    if (count($bucket) >= $max) {
        $_SESSION['rl'][$key] = $bucket;
        return false;
    }
    $bucket[] = $now;
    $_SESSION['rl'][$key] = $bucket;
    return true;
}

// ---------------------------------------------------------------- uploads
/**
 * Validate and store an uploaded image (or video when $allowVideo).
 * Returns ['path' => 'uploads/xxx.jpg', 'type' => 'image'|'video'] or ['error' => '...'].
 * Files get random names; extension is derived from the real MIME type, never the client name.
 */
function save_upload(array $file, string $prefix = 'file', bool $allowVideo = false): array
{
    if (!isset($file['error']) || is_array($file['error']))
        return ['error' => 'Invalid upload.'];
    if ($file['error'] === UPLOAD_ERR_NO_FILE)
        return ['error' => 'No file selected.'];
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE)
        return ['error' => 'File is too large.'];
    if ($file['error'] !== UPLOAD_ERR_OK)
        return ['error' => 'Upload failed.'];
    if ($file['size'] <= 0 || $file['size'] > UPLOAD_MAX_BYTES) {
        return ['error' => 'File must be under ' . round(UPLOAD_MAX_BYTES / 1048576) . ' MB.'];
    }
    if (!is_uploaded_file($file['tmp_name']))
        return ['error' => 'Invalid upload.'];

    $images = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $videos = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogv'];

    $mime = '';
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    } elseif (function_exists('mime_content_type')) {
        $mime = mime_content_type($file['tmp_name']) ?: '';
    }

    if (isset($images[$mime])) {
        if (@getimagesize($file['tmp_name']) === false)
            return ['error' => 'File is not a valid image.'];
        $ext = $images[$mime];
        $kind = 'image';
    } elseif ($allowVideo && isset($videos[$mime])) {
        $ext = $videos[$mime];
        $kind = 'video';
    } else {
        return [
            'error' => $allowVideo ? 'Only JPG, PNG, GIF, WEBP images or MP4/WEBM videos are allowed.'
                : 'Only JPG, PNG, GIF or WEBP images are allowed.'
        ];
    }

    $dir = PUBLIC_ROOT . '/uploads';
    if (!is_dir($dir) && !mkdir($dir, 0755, true))
        return ['error' => 'Upload folder missing.'];

    $prefix = preg_replace('/[^a-z0-9_]/i', '', $prefix) ?: 'file';
    $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name))
        return ['error' => 'Could not save file.'];
    @chmod($dir . '/' . $name, 0644);
    return ['path' => 'uploads/' . $name, 'type' => $kind];
}

/** Delete a previously uploaded file, only if it lives inside uploads/. */
function delete_upload(?string $relPath): void
{
    if (!$relPath || !preg_match('~^uploads/[A-Za-z0-9_.-]+$~', $relPath))
        return;
    $full = PUBLIC_ROOT . '/' . $relPath;
    if (is_file($full))
        @unlink($full);
}

/** Safe absolute <img src> for user-controlled paths: local uploads/, Google profile photos, or the bundled default. */
function avatar_url(?string $path, string $default = ''): string
{
    // Missing files (deleted or never uploaded) fall back to the default instead of a broken image.
    if ($path && preg_match('~^uploads/[A-Za-z0-9_.-]+$~', $path) && is_file(PUBLIC_ROOT . '/' . $path))
        return url($path);
    if ($path && preg_match('~^https://[a-z0-9.-]*googleusercontent\.com/~i', $path))
        return $path;
    if ($default !== '') {
        // Older callers pass a site-relative default such as 'assets/img/x.png': make it absolute.
        return preg_match('~^https?://~i', $default) ? $default : url($default);
    }
    return asset('img/default-avatar.svg');
}

// ---------------------------------------------------------------- routes: route(), asset(), media_url()
require_once __DIR__ . '/routes.php';
