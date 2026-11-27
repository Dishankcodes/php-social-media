<?php
/**
 * complete_profile.php — first Google sign-in: collect phone + password, then log the user in.
 * Reached only from google_callback.php, which sets complete_email / pending_user_id.
 */
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/auth_helpers.php';

const PENDING_MAX_AGE = 1800; // 30 minutes to finish

$pendingId = (int)($_SESSION['pending_user_id'] ?? 0);
$email     = is_string($_SESSION['complete_email'] ?? null) ? $_SESSION['complete_email'] : '';
$since     = (int)($_SESSION['pending_since'] ?? 0);

if ($pendingId <= 0 || $email === '') {
    redirect('login.php');
}
if (time() - $since > PENDING_MAX_AGE) {
    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
    $_SESSION['error'] = 'Your sign-up session expired. Please sign in with Google again.';
    redirect('login.php');
}

$user = db_one(
    'SELECT id, email, first_name, last_name, password, status, login_type FROM users WHERE id = ? AND email = ? LIMIT 1',
    [$pendingId, $email]
);
if (!$user || ($user['login_type'] ?? '') !== 'google' || (string)($user['password'] ?? '') !== '') {
    // Already completed, or not a Google account: nothing to do here.
    unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
    redirect('login.php');
}

csrf_protect_post();

$countryCodes = auth_country_codes();
$error   = null;
$oldCode = '+91';
$oldPhone = '';

// ------------------ FORM SUBMISSION HANDLER ------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $country_code = post_str('country_code', 5);
    $phone        = auth_digits(post_str('phone', 30));
    $password     = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm      = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $oldCode  = isset($countryCodes[$country_code]) ? $country_code : '+91';
    $oldPhone = $phone;

    if (!isset($countryCodes[$country_code])) {
        $error = 'Please choose a valid country code.';
    } elseif (!preg_match('/^[0-9]{7,15}$/', $phone)) {
        $error = 'Phone number must be 7 to 15 digits.';
    } elseif (($pErr = password_policy_error($password)) !== null) {
        $error = $pErr;
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Passwords do not match.';
    }

    if ($error === null) {
        $full_phone = $country_code . $phone;
        $taken = db_one('SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1', [$full_phone, $pendingId]);
        if ($taken) {
            $error = 'This phone number is already registered!';
        } else {
            try {
                db_query(
                    "UPDATE users SET phone = ?, password = ? WHERE id = ? AND login_type = 'google'",
                    [$full_phone, hash_password($password), $pendingId]
                );
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() === 1062) {
                    $error = 'This phone number is already registered!';
                } else {
                    error_log('[SocialFlow] complete_profile update failed: ' . $e->getMessage());
                    $error = 'Something went wrong. Please try again.';
                }
            }

            if ($error === null) {
                $blocked = auth_status_block_message($user['status'] ?? '');
                unset($_SESSION['complete_email'], $_SESSION['pending_user_id'], $_SESSION['pending_since']);
                if ($blocked !== null) {
                    $_SESSION['error'] = $blocked;
                    redirect('login.php');
                }
                unset($user['password']);
                login_user($user);
                redirect('feed.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title>Complete Your Profile</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <style>
        body {
            background: #f0f0f0;
            font-family: Arial, sans-serif;
        }
        .box {
            width: 350px;
            max-width: calc(100% - 32px);
            margin: 80px auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0px 0px 10px #ccc;
            box-sizing: border-box;
        }
        input, select {
            width: 100%;
            padding: 12px;
            margin-top: 10px;
            border-radius: 8px;
            border: 1px solid #aaa;
            font-size: 15px;
            box-sizing: border-box;
        }
        .phone-row {
            display: flex;
            gap: 8px;
        }
        .phone-row select {
            width: 110px;
            flex: 0 0 110px;
        }
        label {
            display: block;
            margin-top: 12px;
        }
        .hint {
            font-size: 12px;
            color: #666;
            margin-top: 4px;
        }
        button {
            width: 100%;
            padding: 12px;
            margin-top: 15px;
            border-radius: 8px;
            border: none;
            background: #4CAF50;
            color: white;
            font-size: 17px;
            cursor: pointer;
        }
        button:hover {
            background: #45a049;
        }
        h2 {
            text-align: center;
            margin-bottom: 10px;
        }
        .sub {
            text-align: center;
            color: #555;
            font-size: 14px;
            margin-bottom: 10px;
            word-break: break-all;
        }
        .error {
            background: #ffdddd;
            padding: 10px;
            margin-bottom: 10px;
            border-left: 4px solid red;
        }
    </style>
</head>
<body>

<div class="box">

    <h2>Complete Profile</h2>
    <p class="sub">Signed in with Google as <strong><?= e($email) ?></strong></p>

    <?php if ($error !== null): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form action="complete_profile.php" method="POST">
        <?= csrf_field() ?>
        <label>Phone Number</label>
        <div class="phone-row">
            <select name="country_code" required>
                <?php foreach ($countryCodes as $code => $label): ?>
                    <option value="<?= e($code) ?>" <?= $code === $oldCode ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="phone" required placeholder="9876543210" value="<?= e($oldPhone) ?>"
                inputmode="numeric" pattern="[0-9]{7,15}" maxlength="15" autocomplete="tel-national">
        </div>

        <label>Create Password</label>
        <input type="password" name="password" required placeholder="Enter password"
            minlength="8" maxlength="72" autocomplete="new-password">
        <div class="hint">At least 8 characters, with letters and numbers. You can use it to log in without Google.</div>

        <label>Confirm Password</label>
        <input type="password" name="confirm_password" required placeholder="Confirm password"
            minlength="8" maxlength="72" autocomplete="new-password">

        <button type="submit" name="complete_profile" value="1">Continue</button>
    </form>
</div>

</body>
</html>
