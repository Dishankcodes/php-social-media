<?php
/**
 * auth/google-callback.php — Google redirects here after the user picks an account.
 * Verifies the anti-CSRF state, exchanges the code for a token (cURL), reads the
 * verified profile, then logs the user in or sends new users to auth/complete-profile.php.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/auth_helpers.php';

/** Abort the Google flow with a friendly message on the login page. */
function google_fail(string $message, string $logDetail = ''): void
{
    if ($logDetail !== '') {
        error_log('[SocialFlow] Google login: ' . $logDetail);
    }
    unset($_SESSION['oauth_state'], $_SESSION['oauth_state_time']);
    $_SESSION['error'] = $message;
    redirect(route('login'));
}

/** Small cURL helper. Returns [httpCode, decodedJsonOrNull]. */
function google_http(string $url, ?array $postFields = null, array $headers = []): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
    ];
    if ($postFields !== null) {
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        error_log('[SocialFlow] Google HTTP error: ' . $err);
        return [0, null];
    }
    $json = json_decode((string)$body, true);
    return [$code, is_array($json) ? $json : null];
}

/** Put a Google user (who still needs phone + password) into the "pending" state. */
function google_set_pending(int $userId, string $email): void
{
    session_regenerate_id(true);
    // Make sure they are NOT logged in until the profile is completed.
    unset($_SESSION['user_id'], $_SESSION['email'], $_SESSION['username']);
    $_SESSION['complete_email']  = $email;
    $_SESSION['pending_user_id'] = $userId;
    $_SESSION['pending_since']   = time();
    redirect(route('complete_profile'));
}

const GOOGLE_GENERIC_FAIL = 'Google sign-in did not finish. Try again, or log in with your email and password.';

if (!google_login_enabled()) {
    google_fail('Google sign-in is switched off on this site. Log in with your email and password instead.');
}
if (!function_exists('curl_init')) {
    google_fail('Google sign-in is switched off on this site. Log in with your email and password instead.', 'cURL extension missing');
}

// ---------------------------------------------------------------- 1. user cancelled / error from Google
if (isset($_GET['error'])) {
    google_fail('Google sign-in was cancelled. Continue with Google again, or log in with your email.');
}

// ---------------------------------------------------------------- 2. state (anti login-CSRF)
$state    = $_GET['state'] ?? '';
$expected = $_SESSION['oauth_state'] ?? '';
$issued   = (int)($_SESSION['oauth_state_time'] ?? 0);
unset($_SESSION['oauth_state'], $_SESSION['oauth_state_time']);

if (!is_string($state) || !is_string($expected) || $expected === '' || !hash_equals($expected, $state)
    || time() - $issued > 600) {
    google_fail('Your Google sign-in took too long and expired. Continue with Google again.', 'state mismatch');
}

$code = $_GET['code'] ?? '';
if (!is_string($code) || $code === '' || strlen($code) > 2048) {
    google_fail(GOOGLE_GENERIC_FAIL, 'no code returned');
}

// ---------------------------------------------------------------- 3. exchange code for token
[$status, $token] = google_http('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => route('google_callback'),
    'grant_type'    => 'authorization_code',
]);
if ($status !== 200 || empty($token['access_token']) || !is_string($token['access_token'])) {
    google_fail(GOOGLE_GENERIC_FAIL, 'token exchange failed (HTTP ' . $status . ' ' . ($token['error'] ?? '') . ')');
}

// ---------------------------------------------------------------- 4. fetch profile (token in header, not URL)
[$status, $profile] = google_http(
    'https://openidconnect.googleapis.com/v1/userinfo',
    null,
    ['Authorization: Bearer ' . $token['access_token']]
);
if ($status !== 200 || !$profile) {
    google_fail(GOOGLE_GENERIC_FAIL, 'userinfo failed (HTTP ' . $status . ')');
}

$email    = is_string($profile['email'] ?? null) ? trim($profile['email']) : '';
$verified = ($profile['email_verified'] ?? false) === true || ($profile['email_verified'] ?? '') === 'true';

if ($email === '' || mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    google_fail('Your Google account did not share a valid email address.');
}
if (!$verified) {
    google_fail('Your Google email address is not verified. Please verify it with Google first.');
}

$given  = is_string($profile['given_name'] ?? null) ? trim($profile['given_name']) : '';
$family = is_string($profile['family_name'] ?? null) ? trim($profile['family_name']) : '';
$full   = is_string($profile['name'] ?? null) ? trim($profile['name']) : '';
if ($given === '') {
    $given = $full !== '' ? $full : strstr($email, '@', true);
}
$given  = mb_substr($given, 0, 50);
$family = mb_substr($family, 0, 50);

// ---------------------------------------------------------------- 5. find or create the user
$user = db_one(
    'SELECT id, email, first_name, last_name, password, status, login_type FROM users WHERE email = ? LIMIT 1',
    [$email]
);

if ($user) {
    $blocked = auth_status_block_message($user['status'] ?? '');
    if ($blocked !== null) {
        google_fail($blocked);
    }

    // Google signup that never finished: send them back to complete it.
    if (($user['login_type'] ?? '') === 'google' && (string)($user['password'] ?? '') === '') {
        google_set_pending((int)$user['id'], (string)$user['email']);
    }

    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
    unset($user['password']);
    login_user($user);
    redirect(route('feed'));
}

// New Google user. Phone is filled in on auth/complete-profile.php.
$newId = 0;
try {
    $newId = google_insert_user($given, $family, $email, null);
} catch (mysqli_sql_exception $e) {
    if ((int)$e->getCode() === 1048) {
        // phone column is NOT NULL in this database: fall back to an empty string.
        try {
            $newId = google_insert_user($given, $family, $email, '');
        } catch (mysqli_sql_exception $e2) {
            google_fail(GOOGLE_GENERIC_FAIL, 'insert failed: ' . $e2->getMessage());
        }
    } elseif ((int)$e->getCode() === 1062) {
        google_fail('That email already has an account. Log in with your email and password.');
    } else {
        google_fail(GOOGLE_GENERIC_FAIL, 'insert failed: ' . $e->getMessage());
    }
}

if ($newId <= 0) {
    google_fail(GOOGLE_GENERIC_FAIL, 'insert returned no id');
}
google_set_pending($newId, $email);

function google_insert_user(string $first, string $last, string $email, ?string $phone): int
{
    db_query(
        "INSERT INTO users (first_name, last_name, email, phone, password, status, login_type)
         VALUES (?, ?, ?, ?, '', 'active', 'google')",
        [$first, $last, $email, $phone]
    );
    return (int)db()->insert_id;
}
