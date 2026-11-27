<?php
/**
 * google_login.php — starts "Sign in with Google" (OAuth 2.0 authorization code flow).
 * Credentials come from config.php (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET).
 * The redirect URI registered in Google Cloud Console must be exactly url('google_callback.php').
 */
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/auth_helpers.php';

if (!google_login_enabled()) {
    $_SESSION['error'] = 'Google sign-in is not available right now. Please log in with your email and password.';
    redirect('login.php');
}

if (!rate_limit('google_login', 20, 600)) {
    $_SESSION['error'] = 'Too many sign-in attempts. Please wait a few minutes and try again.';
    redirect('login.php');
}

// Anti-CSRF state, checked in google_callback.php
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state']      = $state;
$_SESSION['oauth_state_time'] = time();

$params = [
    'response_type' => 'code',
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => url('google_callback.php'),
    'scope'         => 'openid email profile',
    'state'         => $state,
    'access_type'   => 'online',
    'prompt'        => 'select_account',
];

// redirect() only allows local URLs, so send the external Google URL directly.
header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
exit;
