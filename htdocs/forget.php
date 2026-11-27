<?php
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/auth_helpers.php';
require_once __DIR__ . '/includes/auth_chrome.php';
require_once __DIR__ . '/includes/mail_helper.php';

const OTP_EXPIRY        = 600;  // seconds an emailed code stays valid
const OTP_MAX_ATTEMPTS  = 5;    // wrong guesses before the code is thrown away
const OTP_RESEND_WAIT   = 60;   // seconds between resends
const OTP_MAX_RESENDS   = 3;
const RESET_WINDOW      = 600;  // seconds to choose a new password after verifying

csrf_protect_post();

/** Password-reset state lives in one session array: $_SESSION['pr']. */
function pr_clear(): void
{
    unset($_SESSION['pr']);
}

function pr_new_otp(): string
{
    return (string)random_int(100000, 999999);
}

function pr_otp_hash(string $otp, string $key): string
{
    // Keyed per reset flow so the stored value is useless on its own.
    return hash_hmac('sha256', $otp, $key);
}

function pr_mask_email(string $email): string
{
    $at = strrpos($email, '@');
    if ($at === false) return $email;
    $name = substr($email, 0, $at);
    return mb_substr($name, 0, 1) . str_repeat('*', max(2, min(6, mb_strlen($name) - 1))) . substr($email, $at);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pr = is_array($_SESSION['pr'] ?? null) ? $_SESSION['pr'] : null;

// Expired reset flow → start over.
if ($pr && ($pr['step'] ?? '') === 'otp' && time() - (int)$pr['otp_time'] > OTP_EXPIRY + 1800) {
    pr_clear();
    $pr = null;
}
if ($pr && ($pr['step'] ?? '') === 'reset' && time() - (int)($pr['verified_at'] ?? 0) > RESET_WINDOW) {
    pr_clear();
    $pr = null;
    $_SESSION['error'] = 'Your reset session expired. Please start again.';
}

// ---------------------------------------------------------------- Step 1: verify identity, send code
if ($method === 'POST' && isset($_POST['verify_user'])) {
    $first_name = post_str('first_name', 100);
    $email      = post_str('email', 190);
    $phone      = auth_digits(post_str('phone', 30));

    if ($first_name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Please enter your first name and a valid email address.';
        redirect('forget.php');
    }
    if (!mail_configured()) {
        $_SESSION['error'] = 'Password reset by email is not available right now. Please contact support.';
        redirect('forget.php');
    }
    if (!rate_limit('pr_verify', 5, 900) || auth_too_many_attempts('pw_reset', $email, 3, 10, 3600)) {
        $_SESSION['error'] = 'Too many reset requests. Please wait a while and try again.';
        redirect('forget.php');
    }
    auth_record_attempt('pw_reset', $email);

    $user = db_one('SELECT id, email, first_name, phone FROM users WHERE email = ? LIMIT 1', [$email]);
    $match = false;
    if ($user) {
        $nameOk = mb_strtolower(trim((string)$user['first_name'])) === mb_strtolower($first_name);
        $stored = auth_digits((string)($user['phone'] ?? ''));
        // Accept the number with or without the country code; accounts without a phone (Google) skip this.
        $phoneOk = $stored === '' || ($phone !== '' && strlen($phone) >= 7 && str_ends_with($stored, $phone));
        $match = $nameOk && $phoneOk;
    }

    $otp = pr_new_otp();
    $key = bin2hex(random_bytes(16));
    if ($match) {
        if (!sendOTPEmail((string)$user['email'], $otp)) {
            $_SESSION['error'] = "We couldn't send the code right now. Please try again later.";
            redirect('forget.php');
        }
    }

    // Same response whether or not the details matched (no account enumeration).
    // For a non-match the state holds uid 0, so no code can ever succeed.
    $_SESSION['pr'] = [
        'step'        => 'otp',
        'uid'         => $match ? (int)$user['id'] : 0,
        'email'       => $match ? (string)$user['email'] : $email,
        'name'        => $match ? (string)$user['first_name'] : $first_name,
        'key'         => $key,
        'otp_hash'    => $match ? pr_otp_hash($otp, $key) : '',
        'otp_time'    => time(),
        'attempts'    => 0,
        'resends'     => 0,
        'last_sent'   => time(),
        'verified'    => false,
    ];
    $_SESSION['success'] = 'If the details match an account, a 6-digit code has been sent to that email.';
    redirect('forget.php');
}

// ---------------------------------------------------------------- Step 2: verify code
if ($method === 'POST' && isset($_POST['verify_otp'])) {
    if (!$pr || ($pr['step'] ?? '') !== 'otp') {
        pr_clear();
        $_SESSION['error'] = 'Session expired. Please verify your details again.';
        redirect('forget.php');
    }
    $entered = auth_digits(post_str('otp', 20));

    if (time() - (int)$pr['otp_time'] > OTP_EXPIRY) {
        $_SESSION['error'] = 'This code has expired. Please request a new one.';
        redirect('forget.php');
    }
    if ((int)$pr['attempts'] >= OTP_MAX_ATTEMPTS) {
        $_SESSION['error'] = 'Too many wrong codes. Please request a new code.';
        redirect('forget.php');
    }

    // For a non-matching request otp_hash is '' and uid is 0, so this is always false
    // (and the user sees exactly the same messages as for a wrong code).
    $valid = strlen($entered) === 6 && (int)$pr['uid'] > 0 && $pr['otp_hash'] !== ''
        && hash_equals($pr['otp_hash'], pr_otp_hash($entered, (string)$pr['key']));

    if ($valid) {
        session_regenerate_id(true);
        $_SESSION['pr']['step']        = 'reset';
        $_SESSION['pr']['verified']    = true;
        $_SESSION['pr']['verified_at'] = time();
        $_SESSION['pr']['otp_hash']    = '';   // single use
        $_SESSION['success'] = 'Code verified! You can now choose a new password.';
    } else {
        $_SESSION['pr']['attempts'] = (int)$pr['attempts'] + 1;
        $left = OTP_MAX_ATTEMPTS - $_SESSION['pr']['attempts'];
        $_SESSION['error'] = $left > 0
            ? "Invalid code. {$left} attempt" . ($left === 1 ? '' : 's') . ' left.'
            : 'Too many wrong codes. Please request a new code.';
    }
    redirect('forget.php');
}

// ---------------------------------------------------------------- Resend code
if ($method === 'POST' && isset($_POST['resend_otp'])) {
    if (!$pr || ($pr['step'] ?? '') !== 'otp') {
        pr_clear();
        $_SESSION['error'] = 'Session expired. Please verify your details again.';
        redirect('forget.php');
    }
    $wait = OTP_RESEND_WAIT - (time() - (int)$pr['last_sent']);
    if ($wait > 0) {
        $_SESSION['error'] = "Please wait {$wait} seconds before requesting another code.";
        redirect('forget.php');
    }
    if ((int)$pr['resends'] >= OTP_MAX_RESENDS) {
        pr_clear();
        $_SESSION['error'] = 'Too many codes requested. Please start again later.';
        redirect('forget.php');
    }

    $otp = pr_new_otp();
    if ((int)$pr['uid'] > 0 && !sendOTPEmail((string)$pr['email'], $otp)) {
        $_SESSION['error'] = "We couldn't send a new code right now. Please try again later.";
        redirect('forget.php');
    }
    $_SESSION['pr']['otp_hash']  = (int)$pr['uid'] > 0 ? pr_otp_hash($otp, (string)$pr['key']) : '';
    $_SESSION['pr']['otp_time']  = time();
    $_SESSION['pr']['last_sent'] = time();
    $_SESSION['pr']['attempts']  = 0;
    $_SESSION['pr']['resends']   = (int)$pr['resends'] + 1;
    $_SESSION['success'] = 'A new code has been sent if the details matched an account.';
    redirect('forget.php');
}

// ---------------------------------------------------------------- Back / start over
if ($method === 'POST' && isset($_POST['back_step'])) {
    pr_clear();
    $_SESSION['success'] = 'Please verify your details again.';
    redirect('forget.php');
}

// ---------------------------------------------------------------- Step 3: set new password
if ($method === 'POST' && isset($_POST['reset_password'])) {
    $allowed = $pr
        && ($pr['step'] ?? '') === 'reset'
        && ($pr['verified'] ?? false) === true
        && (int)($pr['uid'] ?? 0) > 0
        && time() - (int)($pr['verified_at'] ?? 0) <= RESET_WINDOW;

    if (!$allowed) {
        pr_clear();
        $_SESSION['error'] = 'Unauthorized or expired request. Please start again.';
        redirect('forget.php');
    }

    $new     = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    if (($pErr = password_policy_error($new)) !== null) {
        $_SESSION['error'] = $pErr;
        redirect('forget.php');
    }
    if (!hash_equals($new, $confirm)) {
        $_SESSION['error'] = 'Passwords do not match.';
        redirect('forget.php');
    }

    db_query('UPDATE users SET password = ? WHERE id = ?', [hash_password($new), (int)$pr['uid']]);
    auth_clear_attempts('user_login', (string)$pr['email']);
    auth_clear_attempts('pw_reset', (string)$pr['email']);
    pr_clear();

    $_SESSION['success'] = 'Password reset successful! Please log in.';
    redirect('login.php');
}

if ($method === 'POST') {
    redirect('forget.php');
}

$errorMsg   = auth_take_message('error');
$successMsg = auth_take_message('success');
$pr   = is_array($_SESSION['pr'] ?? null) ? $_SESSION['pr'] : null;
$step = $pr['step'] ?? 'verify';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title>Reset your password · <?= e(auth_site_name()) ?></title>
    <meta name="description" content="Reset the password for your <?= e(auth_site_name()) ?> account, an open-source student social network project.">
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
    <style>
        body.dark-mode {
            background-color: #121212;
            color: #fff;
        }

        body.light-mode {
            background-color: #f8f9fa;
            color: #000;
        }

        .forgot-box {
            max-width: 400px;
            width: 100%;
            margin: 80px auto;
            background: rgba(255, 255, 255, 0.9);
            padding: 25px;
            border-radius: 10px;
        }

        body.dark-mode .forgot-box {
            background: rgba(30, 30, 30, 0.9);
        }

        footer {
            position: fixed;
            bottom: 0;
            width: 100%;
            text-align: center;
            padding: 10px 0;
            background: #343a40;
            color: white;
            font-size: 14px;
        }
    </style>
</head>

<body class="dark-mode d-flex flex-column min-vh-100">

    <div class="flex-grow-1 d-flex align-items-center px-3">
        <div class="forgot-box shadow">
            <?php auth_brand_row(); ?>
            <h1 class="auth-title">Reset your password</h1>

            <!-- Alerts -->
            <?php if ($errorMsg !== null): ?>
                <div class="alert alert-danger text-center py-2"><?= e($errorMsg) ?></div>
            <?php endif; ?>

            <?php if ($successMsg !== null): ?>
                <div class="alert alert-success text-center py-2"><?= e($successMsg) ?></div>
            <?php endif; ?>


            <!-- Step 1: Verification Form -->
            <?php if ($step === 'verify'): ?>
                <p class="auth-sub">Enter the first name, email and phone number you used when you signed up. If they match, we'll email you a 6-digit code.</p>
                <form method="POST" action="forget.php">
                    <?= csrf_field() ?>
                    <div class="mb-3"><input type="text" name="first_name" class="form-control"
                            placeholder="Enter your first name" maxlength="50" required></div>
                    <div class="mb-3"><input type="email" name="email" class="form-control"
                            placeholder="Enter your email address" maxlength="190" autocomplete="email" required></div>
                    <div class="mb-3"><input type="text" name="phone" class="form-control" inputmode="tel"
                            placeholder="Your phone number (e.g. +91 9876543210)" maxlength="25"></div>
                    <button type="submit" class="btn btn-primary w-100" name="verify_user" value="1">Verify</button>
                </form>
            <?php endif; ?>


            <!-- Step 2: OTP Form -->
            <?php if ($step === 'otp'): ?>
                <p class="text-center mt-3">Enter the 6-digit code sent to
                    <strong><?= e(pr_mask_email((string)$pr['email'])) ?></strong>. It is valid for 10 minutes.</p>

                <!-- OTP VERIFY FORM -->
                <form method="POST" action="forget.php">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <input type="text" name="otp" class="form-control text-center" placeholder="Enter OTP"
                            inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                    </div>
                    <button type="submit" class="btn btn-warning w-100 mb-2" name="verify_otp" value="1">Verify OTP</button>
                </form>

                <!-- RESEND OTP FORM -->
                <form method="POST" action="forget.php">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-secondary w-100 mb-2" name="resend_otp" value="1">Resend OTP</button>
                </form>

                <!-- BACK BUTTON FORM -->
                <form method="POST" action="forget.php">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-dark w-100" name="back_step" value="1">Back</button>
                </form>
            <?php endif; ?>


            <!-- Step 3: Reset Password Form -->
            <?php if ($step === 'reset'): ?>
                <p class="text-center mt-3">Hello, <?= e($pr['name'] ?? '') ?>! Set your new password.</p>

                <form method="POST" action="forget.php">
                    <?= csrf_field() ?>
                    <div class="mb-3"><input type="password" name="new_password" class="form-control"
                            placeholder="Enter new password" minlength="8" maxlength="72" autocomplete="new-password"
                            required>
                        <div class="form-text" style="color:#adb5bd;">At least 8 characters, with letters and numbers.</div>
                    </div>
                    <div class="mb-3"><input type="password" name="confirm_password" class="form-control"
                            placeholder="Confirm new password" minlength="8" maxlength="72" autocomplete="new-password"
                            required></div>
                    <button type="submit" class="btn btn-success w-100" name="reset_password" value="1">Reset Password</button>
                </form>
            <?php endif; ?>

            <div class="text-center mt-3">
                <a href="login.php" style="color:#0d6efd;">← Back to log in</a>
            </div>

            <?php auth_trust_note(); ?>

        </div>
    </div>

    <?php auth_footer(); ?>

</body>

</html>
