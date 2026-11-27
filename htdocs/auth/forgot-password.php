<?php
/**
 * auth/forgot-password.php — reset a forgotten password in three steps:
 *   1. confirm your details (first name, email, phone) and get a 6-digit code by email,
 *   2. enter the code,
 *   3. choose a new password.
 * State lives in $_SESSION['pr']. Responses never reveal whether an account exists.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/auth_helpers.php';
require_once dirname(__DIR__) . '/includes/mail_helper.php';
require_once dirname(__DIR__) . '/includes/layout_auth.php';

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

$self   = route('forgot');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pr = is_array($_SESSION['pr'] ?? null) ? $_SESSION['pr'] : null;

// Expired reset flow: start over.
if ($pr && ($pr['step'] ?? '') === 'otp' && time() - (int)$pr['otp_time'] > OTP_EXPIRY + 1800) {
    pr_clear();
    $pr = null;
}
if ($pr && ($pr['step'] ?? '') === 'reset' && time() - (int)($pr['verified_at'] ?? 0) > RESET_WINDOW) {
    pr_clear();
    $pr = null;
    $_SESSION['error'] = 'Your 10 minutes to choose a new password ran out. Confirm your details again to get a new code.';
}

// ---------------------------------------------------------------- Step 1: verify identity, send code
if ($method === 'POST' && isset($_POST['verify_user'])) {
    $first_name = post_str('first_name', 100);
    $email      = post_str('email', 190);
    $phone      = auth_digits(post_str('phone', 30));
    $_SESSION['pr_old'] = ['first_name' => $first_name, 'email' => $email];

    if ($first_name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Enter your first name and a valid email address, like name@example.com.';
        redirect($self);
    }
    if (!mail_configured()) {
        $_SESSION['error'] = 'Password reset by email is switched off on this site. Contact the site team to reset your password.';
        redirect($self);
    }
    if (!rate_limit('pr_verify', 5, 900) || auth_too_many_attempts('pw_reset', $email, 3, 10, 3600)) {
        $_SESSION['error'] = 'Too many reset requests. Wait an hour, then try again.';
        redirect($self);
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
            $_SESSION['error'] = "The code email could not be sent. Try again in a few minutes.";
            redirect($self);
        }
    }

    // Same response whether or not the details matched (no account enumeration).
    // For a non-match the state holds uid 0, so no code can ever succeed.
    unset($_SESSION['pr_old']);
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
    flash('success', 'Code sent if the details match an account. Check your email.');
    redirect($self);
}

// ---------------------------------------------------------------- Step 2: verify code
if ($method === 'POST' && isset($_POST['verify_otp'])) {
    if (!$pr || ($pr['step'] ?? '') !== 'otp') {
        pr_clear();
        $_SESSION['error'] = 'This reset has expired. Confirm your details again to get a new code.';
        redirect($self);
    }
    $entered = auth_digits(post_str('otp', 20));

    if (time() - (int)$pr['otp_time'] > OTP_EXPIRY) {
        $_SESSION['error'] = 'This code has expired. Send a new code and enter that one.';
        redirect($self);
    }
    if ((int)$pr['attempts'] >= OTP_MAX_ATTEMPTS) {
        $_SESSION['error'] = 'Too many wrong codes. Send a new code and try again.';
        redirect($self);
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
        flash('success', 'Code verified');
    } else {
        $_SESSION['pr']['attempts'] = (int)$pr['attempts'] + 1;
        $left = OTP_MAX_ATTEMPTS - $_SESSION['pr']['attempts'];
        $_SESSION['error'] = $left > 0
            ? "That code doesn't match. Check the latest email and try again ({$left} attempt" . ($left === 1 ? '' : 's') . ' left).'
            : 'Too many wrong codes. Send a new code and try again.';
    }
    redirect($self);
}

// ---------------------------------------------------------------- Resend code
if ($method === 'POST' && isset($_POST['resend_otp'])) {
    if (!$pr || ($pr['step'] ?? '') !== 'otp') {
        pr_clear();
        $_SESSION['error'] = 'This reset has expired. Confirm your details again to get a new code.';
        redirect($self);
    }
    $wait = OTP_RESEND_WAIT - (time() - (int)$pr['last_sent']);
    if ($wait > 0) {
        $_SESSION['error'] = "A code was sent less than a minute ago. Wait {$wait} seconds, then send a new one.";
        redirect($self);
    }
    if ((int)$pr['resends'] >= OTP_MAX_RESENDS) {
        pr_clear();
        $_SESSION['error'] = 'You have asked for the maximum number of codes. Start again later.';
        redirect($self);
    }

    $otp = pr_new_otp();
    if ((int)$pr['uid'] > 0 && !sendOTPEmail((string)$pr['email'], $otp)) {
        $_SESSION['error'] = 'The new code could not be sent. Try again in a few minutes.';
        redirect($self);
    }
    $_SESSION['pr']['otp_hash']  = (int)$pr['uid'] > 0 ? pr_otp_hash($otp, (string)$pr['key']) : '';
    $_SESSION['pr']['otp_time']  = time();
    $_SESSION['pr']['last_sent'] = time();
    $_SESSION['pr']['attempts']  = 0;
    $_SESSION['pr']['resends']   = (int)$pr['resends'] + 1;
    flash('success', 'New code sent if the details match an account.');
    redirect($self);
}

// ---------------------------------------------------------------- Back / start over
if ($method === 'POST' && isset($_POST['back_step'])) {
    pr_clear();
    redirect($self);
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
        $_SESSION['error'] = 'This reset has expired. Confirm your details again to get a new code.';
        redirect($self);
    }

    $new     = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    if (($pErr = password_policy_error($new)) !== null) {
        $_SESSION['error'] = $pErr;
        redirect($self);
    }
    if (!hash_equals($new, $confirm)) {
        $_SESSION['error'] = "The two passwords don't match. Type the same password in both fields.";
        redirect($self);
    }

    db_query('UPDATE users SET password = ? WHERE id = ?', [hash_password($new), (int)$pr['uid']]);
    auth_clear_attempts('user_login', (string)$pr['email']);
    auth_clear_attempts('pw_reset', (string)$pr['email']);
    $_SESSION['login_email'] = (string)$pr['email'];
    pr_clear();

    flash('success', 'Password reset. Log in with your new password.');
    redirect(route('login'));
}

if ($method === 'POST') {
    redirect($self);
}

$errorMsg = auth_take_message('error');
$pr   = is_array($_SESSION['pr'] ?? null) ? $_SESSION['pr'] : null;
$step = $pr['step'] ?? 'verify';
if (!in_array($step, ['verify', 'otp', 'reset'], true)) {
    $step = 'verify';
}
$old = is_array($_SESSION['pr_old'] ?? null) ? $_SESSION['pr_old'] : [];
unset($_SESSION['pr_old']);
$mailOn = mail_configured();
$resendWait = $step === 'otp' ? max(0, OTP_RESEND_WAIT - (time() - (int)$pr['last_sent'])) : 0;
$resendsLeft = $step === 'otp' ? max(0, OTP_MAX_RESENDS - (int)$pr['resends']) : 0;

$steps = ['verify' => 'Confirm your details', 'otp' => 'Enter the code', 'reset' => 'Choose a new password'];
$stepIndex = array_search($step, array_keys($steps), true);

auth_header('Reset your password', [
    'description' => 'Reset the password for your ' . sf_site_name() . ' account with a code sent to your email.',
]);
?>
<h1>Reset your password</h1>

<ol class="sf-steps" aria-label="Password reset progress">
    <?php $i = 0; foreach ($steps as $key => $label): ?>
        <li class="sf-steps__item<?= $i < $stepIndex ? ' is-done' : '' ?>"<?= $key === $step ? ' aria-current="step"' : '' ?>>
            <span class="sf-steps__num" aria-hidden="true"><?php if ($i < $stepIndex): ?><i class="bi bi-check-lg"></i><?php else: ?><?= $i + 1 ?><?php endif; ?></span>
            <span class="sf-steps__label"><?= e($label) ?><?php if ($i < $stepIndex): ?><span class="sf-visually-hidden"> (done)</span><?php endif; ?></span>
        </li>
    <?php $i++; endforeach; ?>
</ol>

<?php if ($errorMsg !== null): ?>
    <div class="sf-alert sf-alert--error" role="alert" id="reset-error">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        <div><?= e($errorMsg) ?></div>
    </div>
<?php endif; ?>

<?php if ($step === 'verify'): ?>
    <?php if (!$mailOn): ?>
        <div class="sf-alert sf-alert--info">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <div>Reset codes are sent by email, and email is switched off on this site right now. Contact the site team and they can help you get back in.</div>
        </div>
        <a class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg" href="<?= e(route('contact')) ?>">Contact the site team</a>
    <?php else: ?>
        <p class="sf-auth__lead">Enter the details you signed up with. If they match an account, we'll email a 6-digit code to that address.</p>
        <form method="post" action="<?= e($self) ?>">
            <?= csrf_field() ?>
            <div class="sf-field">
                <label class="sf-label" for="pr-first">First name</label>
                <input class="sf-input" id="pr-first" type="text" name="first_name" value="<?= e($old['first_name'] ?? '') ?>"
                    maxlength="50" autocomplete="given-name" required autofocus>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="pr-email">Email</label>
                <input class="sf-input" id="pr-email" type="email" name="email" value="<?= e($old['email'] ?? '') ?>"
                    maxlength="190" autocomplete="email" required>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="pr-phone">Phone number <span class="sf-optional">(if you added one)</span></label>
                <input class="sf-input" id="pr-phone" type="text" name="phone" inputmode="tel" maxlength="25"
                    autocomplete="tel" aria-describedby="pr-phone-help">
                <p class="sf-help" id="pr-phone-help">With or without the country code, for example 9876543210.</p>
            </div>
            <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="verify_user" value="1" data-busy-label="Sending code…">Send code</button>
        </form>
    <?php endif; ?>

<?php elseif ($step === 'otp'): ?>
    <p class="sf-auth__lead">If your details matched an account, a 6-digit code is on its way to <strong><?= e(pr_mask_email((string)$pr['email'])) ?></strong>. It works for 10 minutes. Not there? Check your spam folder.</p>
    <form method="post" action="<?= e($self) ?>">
        <?= csrf_field() ?>
        <div class="sf-field">
            <label class="sf-label" for="pr-otp">Code</label>
            <input class="sf-input sf-otp" id="pr-otp" type="text" name="otp" inputmode="numeric" pattern="[0-9]{6}"
                maxlength="6" autocomplete="one-time-code" required autofocus<?= $errorMsg !== null ? ' aria-invalid="true" aria-describedby="reset-error"' : '' ?>>
        </div>
        <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="verify_otp" value="1" data-busy-label="Checking code…">Verify code</button>
    </form>
    <div class="sf-auth__secondary">
        <?php if ($resendsLeft > 0): ?>
            <form method="post" action="<?= e($self) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="sf-btn sf-btn--secondary" name="resend_otp" value="1"<?= $resendWait > 0 ? ' aria-describedby="pr-resend-help"' : '' ?>>Send a new code</button>
            </form>
        <?php endif; ?>
        <form method="post" action="<?= e($self) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="sf-btn sf-btn--quiet" name="back_step" value="1">Start over</button>
        </form>
    </div>
    <?php if ($resendsLeft > 0 && $resendWait > 0): ?>
        <p class="sf-help" id="pr-resend-help">You can send a new code <?= $resendWait >= 60 ? 'in a minute' : 'in ' . (int)$resendWait . ' seconds' ?>.</p>
    <?php endif; ?>

<?php else: ?>
    <p class="sf-auth__lead">Hello, <?= e($pr['name'] ?? '') ?>. Choose a new password for your account. You have 10 minutes.</p>
    <form method="post" action="<?= e($self) ?>">
        <?= csrf_field() ?>
        <div class="sf-field">
            <label class="sf-label" for="pr-new">New password</label>
            <input class="sf-input" id="pr-new" type="password" name="new_password" minlength="8" maxlength="72"
                autocomplete="new-password" required autofocus aria-describedby="pr-new-help">
            <p class="sf-help" id="pr-new-help">At least 8 characters, with letters and numbers.</p>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="pr-confirm">Confirm new password</label>
            <input class="sf-input" id="pr-confirm" type="password" name="confirm_password" minlength="8" maxlength="72"
                autocomplete="new-password" required>
        </div>
        <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="reset_password" value="1" data-busy-label="Resetting password…">Reset password</button>
    </form>
<?php endif; ?>

<p class="sf-auth__alt">Remembered it? <a href="<?= e(route('login')) ?>">Log in</a></p>
<?php auth_footer();
