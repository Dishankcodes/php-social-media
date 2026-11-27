<?php
/**
 * auth/google-login.php — starts "Sign in with Google" (OAuth 2.0 authorization code flow).
 * Credentials come from config.php (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET).
 * The redirect URI registered in Google Cloud Console must be exactly route('google_callback').
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/auth_helpers.php';

if (!google_login_enabled()) {
    $_SESSION['error'] = 'Google sign-in is switched off on this site. Log in with your email and password instead.';
    redirect(route('login'));
}

if (!rate_limit('google_login', 20, 600)) {
    $_SESSION['error'] = 'Too many Google sign-in attempts. Wait 10 minutes, then try again.';
    redirect(route('login'));
}

// Anti-CSRF state, checked in auth/google-callback.php
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state']      = $state;
$_SESSION['oauth_state_time'] = time();

$params = [
    'response_type' => 'code',
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => route('google_callback'),
    'scope'         => 'openid email profile',
    'state'         => $state,
    'access_type'   => 'online',
    'prompt'        => 'select_account',
];

// redirect() only allows local URLs, so send the external Google URL directly.
header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
exit;
