<?php
/**
 * auth/complete-profile.php — first Google sign-in: collect phone + password, then log the user in.
 * Reached only from auth/google-callback.php, which sets complete_email / pending_user_id.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/auth_helpers.php';
require_once dirname(__DIR__) . '/includes/layout_auth.php';

const PENDING_MAX_AGE = 1800; // 30 minutes to finish

$pendingId = (int)($_SESSION['pending_user_id'] ?? 0);
$email     = is_string($_SESSION['complete_email'] ?? null) ? $_SESSION['complete_email'] : '';
$since     = (int)($_SESSION['pending_since'] ?? 0);

if ($pendingId <= 0 || $email === '') {
    redirect(route('login'));
}
if (time() - $since > PENDING_MAX_AGE) {
    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
    $_SESSION['error'] = 'Your 30 minutes to finish signing up ran out. Continue with Google again to pick up where you left off.';
    redirect(route('login'));
}

$user = db_one(
    'SELECT id, email, first_name, last_name, password, status, login_type FROM users WHERE id = ? AND email = ? LIMIT 1',
    [$pendingId, $email]
);
if (!$user || ($user['login_type'] ?? '') !== 'google' || (string)($user['password'] ?? '') !== '') {
    // Already completed, or not a Google account: nothing to do here.
    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
    redirect(route('login'));
}

csrf_protect_post();

$countryCodes = auth_country_codes();
$error    = null;
$errField = '';
$oldCode  = '+91';
$oldPhone = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $country_code = post_str('country_code', 5);
    $phone        = auth_digits(post_str('phone', 30));
    $password     = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm      = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $oldCode  = isset($countryCodes[$country_code]) ? $country_code : '+91';
    $oldPhone = $phone;

    if (!isset($countryCodes[$country_code])) {
        $error = 'Choose a country code from the list.';
        $errField = 'phone';
    } elseif (!preg_match('/^[0-9]{7,15}$/', $phone)) {
        $error = 'Enter a phone number of 7 to 15 digits, without the country code.';
        $errField = 'phone';
    } elseif (($pErr = password_policy_error($password)) !== null) {
        $error = $pErr;
        $errField = 'password';
    } elseif (!hash_equals($password, $confirm)) {
        $error = "The two passwords don't match. Type the same password in both fields.";
        $errField = 'confirm_password';
    }

    if ($error === null) {
        $full_phone = $country_code . $phone;
        $taken = db_one('SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1', [$full_phone, $pendingId]);
        if ($taken) {
            $error = 'That phone number already belongs to another account. Enter a different number.';
            $errField = 'phone';
        } else {
            try {
                db_query(
                    "UPDATE users SET phone = ?, password = ? WHERE id = ? AND login_type = 'google'",
                    [$full_phone, hash_password($password), $pendingId]
                );
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() === 1062) {
                    $error = 'That phone number already belongs to another account. Enter a different number.';
                    $errField = 'phone';
                } else {
                    error_log('[SocialFlow] complete_profile update failed: ' . $e->getMessage());
                    $error = 'Your details could not be saved. Try again in a minute.';
                }
            }

            if ($error === null) {
                $blocked = auth_status_block_message($user['status'] ?? '');
                unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
                if ($blocked !== null) {
                    $_SESSION['error'] = $blocked;
                    redirect(route('login'));
                }
                unset($user['password']);
                login_user($user);
                flash('success', 'Sign-up finished. Welcome to ' . sf_site_name() . '.');
                redirect(route('feed'));
            }
        }
    }
}

/** aria attributes for a field that owns the current error. */
function cp_attrs(string $name, string $errField, string $help = ''): string
{
    $ids = $help !== '' ? [$help] : [];
    $out = '';
    if ($name === $errField) {
        $out .= ' aria-invalid="true" autofocus';
        $ids[] = 'err-' . $name;
    }
    return $ids ? $out . ' aria-describedby="' . e(implode(' ', $ids)) . '"' : $out;
}

function cp_error(string $name, string $errField, ?string $msg): void
{
    if ($name === $errField && $msg !== null) {
        echo '<p class="sf-error" id="err-' . e($name) . '">' . e($msg) . '</p>';
    }
}

auth_header('Finish signing up', [
    'description' => 'Finish creating your ' . sf_site_name() . ' account after signing in with Google.',
]);
?>
<h1>Finish signing up</h1>
<p class="sf-auth__lead">You're signing in with Google as <strong class="sf-auth__email"><?= e($email) ?></strong>. Add a phone number and a password, and you're in.</p>

<?php if ($error !== null && $errField === ''): ?>
    <div class="sf-alert sf-alert--error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        <div><?= e($error) ?></div>
    </div>
<?php elseif ($error !== null): ?>
    <p class="sf-visually-hidden" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= e(route('complete_profile')) ?>">
    <?= csrf_field() ?>
    <div class="sf-field">
        <label class="sf-label" for="cp-phone">Phone number</label>
        <div class="sf-auth__phone">
            <select class="sf-select" name="country_code" aria-label="Country code" required>
                <?php foreach ($countryCodes as $code => $label): ?>
                    <option value="<?= e($code) ?>"<?= $code === $oldCode ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input class="sf-input" id="cp-phone" type="text" name="phone" value="<?= e($oldPhone) ?>"
                inputmode="numeric" pattern="[0-9]{7,15}" maxlength="15" autocomplete="tel-national" required<?= cp_attrs('phone', $errField) ?>
                <?= $errField === '' ? 'autofocus' : '' ?>>
        </div>
        <?php cp_error('phone', $errField, $error); ?>
    </div>
    <div class="sf-field">
        <label class="sf-label" for="cp-password">Password</label>
        <input class="sf-input" id="cp-password" type="password" name="password" minlength="8" maxlength="72"
            autocomplete="new-password" required<?= cp_attrs('password', $errField, 'cp-password-help') ?>>
        <p class="sf-help" id="cp-password-help">At least 8 characters, with letters and numbers. Use it to log in without Google.</p>
        <?php cp_error('password', $errField, $error); ?>
    </div>
    <div class="sf-field">
        <label class="sf-label" for="cp-confirm">Confirm password</label>
        <input class="sf-input" id="cp-confirm" type="password" name="confirm_password" minlength="8" maxlength="72"
            autocomplete="new-password" required<?= cp_attrs('confirm_password', $errField) ?>>
        <?php cp_error('confirm_password', $errField, $error); ?>
    </div>
    <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="complete_profile" value="1" data-busy-label="Finishing sign-up…">Finish sign-up</button>
</form>
<p class="sf-auth__alt">Not you? <a href="<?= e(route('login')) ?>">Log in with a different account</a></p>
<?php auth_footer();
