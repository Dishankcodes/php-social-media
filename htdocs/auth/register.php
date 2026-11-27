<?php
/**
 * auth/register.php — create a member account with email and password.
 * On success the member is sent to the login page with a "Account created" toast.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/auth_helpers.php';
require_once dirname(__DIR__) . '/includes/layout_auth.php';

// Logged-in users don't need to register.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && current_user_id()) {
    redirect(route('feed'));
}

csrf_protect_post();

$countryCodes = auth_country_codes();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['register'])) {
    $first_name   = post_str('first_name', 100);
    $last_name    = post_str('last_name', 100);
    $country_code = post_str('country_code', 5);
    $phone        = auth_digits(post_str('phone', 30));
    $email        = post_str('email', 200);
    $password     = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm      = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $honeypot     = post_str('website', 200);

    // Keep what the user typed (never the password) so they don't have to retype it.
    $_SESSION['register_old'] = [
        'first_name' => $first_name, 'last_name' => $last_name,
        'country_code' => $country_code, 'phone' => $phone, 'email' => $email,
    ];

    $error = null;
    $field = '';   // which input the error belongs to ('' = whole form)
    if ($honeypot !== '') {
        $error = 'The sign-up could not be completed. Reload the page and try again.';
    } elseif (auth_too_many_attempts('register', '', 1000, 10, 3600)) {
        $error = 'Too many sign-ups from your network in the last hour. Try again later.';
    } elseif ($first_name === '' || mb_strlen($first_name) > 50 || !preg_match('/^[\p{L}\p{M}\' .-]+$/u', $first_name)) {
        $error = 'Enter your first name using letters only (up to 50 characters).';
        $field = 'first_name';
    } elseif ($last_name === '' || mb_strlen($last_name) > 50 || !preg_match('/^[\p{L}\p{M}\' .-]+$/u', $last_name)) {
        $error = 'Enter your last name using letters only (up to 50 characters).';
        $field = 'last_name';
    } elseif (!isset($countryCodes[$country_code])) {
        $error = 'Choose a country code from the list.';
        $field = 'phone';
    } elseif (!preg_match('/^[0-9]{7,15}$/', $phone)) {
        $error = 'Enter a phone number of 7 to 15 digits, without the country code.';
        $field = 'phone';
    } elseif (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address, like name@example.com.';
        $field = 'email';
    } elseif (($pErr = password_policy_error($password)) !== null) {
        $error = $pErr;
        $field = 'password';
    } elseif (!hash_equals($password, $confirm)) {
        $error = "The two passwords don't match. Type the same password in both fields.";
        $field = 'confirm_password';
    }

    if ($error === null) {
        $full_phone = $country_code . $phone;
        $exists = db_one('SELECT id FROM users WHERE email = ? OR phone = ? LIMIT 1', [$email, $full_phone]);
        if ($exists) {
            $error = 'That email or phone number already has an account. Log in instead, or reset your password.';
        } else {
            try {
                db_query(
                    'INSERT INTO users (first_name, last_name, phone, email, password) VALUES (?, ?, ?, ?, ?)',
                    [$first_name, $last_name, $full_phone, $email, hash_password($password)]
                );
                auth_record_attempt('register', '');
                unset($_SESSION['register_old']);
                $_SESSION['login_email'] = $email;
                flash('success', 'Account created. Log in with your email and password.');
                redirect(route('login'));
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() === 1062) {
                    $error = 'That email or phone number already has an account. Log in instead, or reset your password.';
                } else {
                    error_log('[SocialFlow] register insert failed: ' . $e->getMessage());
                    $error = 'Your account could not be saved. Try again in a minute.';
                }
            }
        }
    }

    $_SESSION['error'] = $error;
    $_SESSION['register_field'] = $field;
    redirect(route('register'));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    redirect(route('register'));
}

$errorMsg = auth_take_message('error');
$errField = is_string($_SESSION['register_field'] ?? null) ? $_SESSION['register_field'] : '';
unset($_SESSION['register_field']);
if ($errorMsg === null) {
    $errField = '';
}
$old = is_array($_SESSION['register_old'] ?? null) ? $_SESSION['register_old'] : [];
unset($_SESSION['register_old']);
$oldCode = $old['country_code'] ?? '+91';
$site = sf_site_name();

/** Attributes for an input: aria-invalid + described-by when the error belongs to it. */
function reg_attrs(string $name, string $errField, string $help = ''): string
{
    $ids = [];
    if ($help !== '') {
        $ids[] = $help;
    }
    $out = '';
    if ($name === $errField) {
        $out .= ' aria-invalid="true" autofocus';
        $ids[] = 'err-' . $name;
    }
    if ($ids) {
        $out .= ' aria-describedby="' . e(implode(' ', $ids)) . '"';
    }
    return $out;
}

/** The error line under a field, when the error belongs to it. */
function reg_error(string $name, string $errField, ?string $msg): void
{
    if ($name === $errField && $msg !== null) {
        echo '<p class="sf-error" id="err-' . e($name) . '">' . e($msg) . '</p>';
    }
}

auth_header('Create an account', [
    'wide' => true,
    'description' => 'Create a free ' . $site . ' account: a small, calm social network for people you actually know.',
]);
?>
<h1>Create your account</h1>
<p class="sf-auth__lead">It's free. Follow your friends, post updates and send messages.</p>

<?php if ($errorMsg !== null && $errField === ''): ?>
    <div class="sf-alert sf-alert--error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        <div>
            <?= e($errorMsg) ?>
            <?php if (str_contains($errorMsg, 'already has an account')): ?>
                <p class="sf-auth__alertlinks"><a href="<?= e(route('login')) ?>">Log in</a> <a href="<?= e(route('forgot')) ?>">Reset your password</a></p>
            <?php endif; ?>
        </div>
    </div>
<?php elseif ($errorMsg !== null): ?>
    <p class="sf-visually-hidden" role="alert"><?= e($errorMsg) ?></p>
<?php endif; ?>

<form method="post" action="<?= e(route('register')) ?>" autocomplete="on">
    <?= csrf_field() ?>
    <!-- Honeypot: humans never see or fill this -->
    <div class="sf-hp" aria-hidden="true">
        <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>

    <div class="sf-auth__pair">
        <div class="sf-field">
            <label class="sf-label" for="reg-first">First name</label>
            <input class="sf-input" id="reg-first" type="text" name="first_name" value="<?= e($old['first_name'] ?? '') ?>"
                maxlength="50" autocomplete="given-name" required<?= reg_attrs('first_name', $errField) ?>>
            <?php reg_error('first_name', $errField, $errorMsg); ?>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="reg-last">Last name</label>
            <input class="sf-input" id="reg-last" type="text" name="last_name" value="<?= e($old['last_name'] ?? '') ?>"
                maxlength="50" autocomplete="family-name" required<?= reg_attrs('last_name', $errField) ?>>
            <?php reg_error('last_name', $errField, $errorMsg); ?>
        </div>
    </div>

    <div class="sf-field">
        <label class="sf-label" for="reg-phone">Phone number</label>
        <div class="sf-auth__phone">
            <select class="sf-select" name="country_code" aria-label="Country code" required>
                <?php foreach ($countryCodes as $code => $label): ?>
                    <option value="<?= e($code) ?>"<?= $code === $oldCode ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input class="sf-input" id="reg-phone" type="text" name="phone" value="<?= e($old['phone'] ?? '') ?>"
                inputmode="numeric" pattern="[0-9]{7,15}" maxlength="15" autocomplete="tel-national" required<?= reg_attrs('phone', $errField, 'reg-phone-help') ?>>
        </div>
        <p class="sf-help" id="reg-phone-help">Digits only. It helps you reset your password later.</p>
        <?php reg_error('phone', $errField, $errorMsg); ?>
    </div>

    <div class="sf-field">
        <label class="sf-label" for="reg-email">Email</label>
        <input class="sf-input" id="reg-email" type="email" name="email" value="<?= e($old['email'] ?? '') ?>"
            maxlength="190" autocomplete="email" required<?= reg_attrs('email', $errField) ?>>
        <?php reg_error('email', $errField, $errorMsg); ?>
    </div>

    <div class="sf-field">
        <label class="sf-label" for="reg-password">Password</label>
        <input class="sf-input" id="reg-password" type="password" name="password"
            minlength="8" maxlength="72" autocomplete="new-password" required<?= reg_attrs('password', $errField, 'reg-password-help') ?>>
        <p class="sf-help" id="reg-password-help">At least 8 characters, with letters and numbers.</p>
        <?php reg_error('password', $errField, $errorMsg); ?>
    </div>
    <div class="sf-field">
        <label class="sf-label" for="reg-confirm">Confirm password</label>
        <input class="sf-input" id="reg-confirm" type="password" name="confirm_password"
            minlength="8" maxlength="72" autocomplete="new-password" required<?= reg_attrs('confirm_password', $errField) ?>>
        <?php reg_error('confirm_password', $errField, $errorMsg); ?>
    </div>

    <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg sf-auth__submit" name="register" value="1" data-busy-label="Creating account…">Create account</button>
</form>

<?php if (google_login_enabled()): ?>
    <div class="sf-or">or</div>
    <a class="sf-btn sf-btn--google sf-btn--block sf-btn--lg" href="<?= e(route('google_login')) ?>">
        <i class="bi bi-google" aria-hidden="true"></i>Continue with Google
    </a>
<?php endif; ?>

<p class="sf-auth__alt">Already have an account? <a href="<?= e(route('login')) ?>">Log in</a></p>
<?php auth_footer();
