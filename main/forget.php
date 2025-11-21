<?php
session_start();
include 'db_connect.php';
require_once 'mail_helper.php';

define('DEV_MODE', false);
define('OTP_EXPIRY', 600);

$verified = false;

// Step 1: Verify user identity
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['verify_user'])) {
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);

    $sql = "SELECT * FROM users WHERE first_name='$first_name' AND email='$email' AND phone='$phone'";
    $result = mysqli_query($conn, $sql);

    if (mysqli_num_rows($result) == 1) {

        // Generate OTP
        $otp = rand(100000, 999999);

        // Save in session
        $_SESSION['verified_user'] = $email;
        $_SESSION['verified_name'] = $first_name;
        $_SESSION['otp'] = $otp;
        $_SESSION['otp_time'] = time();

        // SEND OTP via PHPMailer
        if (sendOTPEmail($email, $otp)) {
            $_SESSION['success'] = "OTP sent to your email.";
        } else {
            $_SESSION['error'] = "Failed to send OTP. Check SMTP.";
        }

        $_SESSION['step'] = "otp";

    } else {
        $_SESSION['error'] = "User not found or details do not match.";
    }
}

// Step 2: Verify OTP
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['verify_otp'])) {
    $entered_otp = $_POST['otp'];

    if ($entered_otp == $_SESSION['otp']) {
        $_SESSION['step'] = "reset";
        $_SESSION['success'] = "OTP Verified! You can now reset password.";
    } else {
        $_SESSION['error'] = "Invalid OTP. Try again.";
    }
}

// Resend OTP
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['resend_otp'])) {

    if (!isset($_SESSION['verified_user'])) {
        $_SESSION['error'] = "Session expired. Please verify again.";
        unset($_SESSION['step']);
        header("Location: forget.php");
        exit;
    }

    // Generate a NEW OTP
    $otp = rand(100000, 999999);
    $_SESSION['otp'] = $otp;
    $_SESSION['otp_time'] = time();

    // Send using PHPMailer
    if (sendOTPEmail($_SESSION['verified_user'], $otp)) {
        $_SESSION['success'] = "New OTP sent to your email.";
    } else {
        $_SESSION['error'] = "Failed to send new OTP.";
    }

    $_SESSION['step'] = "otp"; // stay on OTP screen
    header("Location: forget.php");
    exit;
}

// Back button
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['back_step'])) {

    unset($_SESSION['verified_user']);
    unset($_SESSION['verified_name']);
    unset($_SESSION['otp']);
    unset($_SESSION['otp_time']);
    unset($_SESSION['step']);

    $_SESSION['success'] = "Please verify your details again.";

    header("Location: forget.php");
    exit;
}

// Step 3: Reset password
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reset_password'])) {
    if (isset($_SESSION['verified_user'])) {
        $email = $_SESSION['verified_user'];
        $new_password = mysqli_real_escape_string($conn, $_POST['new_password']);

        $sql = "UPDATE users SET password='$new_password' WHERE email='$email'";
        if (mysqli_query($conn, $sql)) {

            unset($_SESSION['verified_user']);
            unset($_SESSION['verified_name']);
            unset($_SESSION['otp']);
            unset($_SESSION['step']);

            $_SESSION['success'] = "Password reset successful! Please log in.";
            header("Location: login.php");
            exit;

        } else {
            $_SESSION['error'] = "Something went wrong. Try again.";
        }
    } else {
        $_SESSION['error'] = "Unauthorized access.";
    }
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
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

<body class="dark-mode d-flex flex-column vh-100">

    <div class="flex-grow-1 d-flex align-items-center">
        <div class="forgot-box shadow">
            <h4 class="mb-3 text-center">Forgot Password</h4>

            <!-- Alerts -->
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger text-center py-2"><?= htmlspecialchars($_SESSION['error']); ?></div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success text-center py-2"><?= htmlspecialchars($_SESSION['success']); ?></div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>


            <!-- Step 1: Verification Form -->
            <?php if (!isset($_SESSION['step'])): ?>
                <p class="text-center">Enter your details to verify your account.</p>
                <form method="POST">
                    <div class="mb-3"><input type="text" name="first_name" class="form-control"
                            placeholder="Enter your first name" required></div>
                    <div class="mb-3"><input type="email" name="email" class="form-control"
                            placeholder="Enter your email address" required></div>
                    <div class="mb-3"><input type="text" name="phone" class="form-control"
                            placeholder="Enter your phone number (+91...)" required></div>
                    <button type="submit" class="btn btn-primary w-100" name="verify_user">Verify</button>
                </form>
            <?php endif; ?>


            <!-- Step 2: OTP Form -->
            <?php if (isset($_SESSION['step']) && $_SESSION['step'] == "otp"): ?>
                <p class="text-center mt-3">OTP sent to your email. Please enter it below.</p>

                <!-- OTP VERIFY FORM -->
                <form method="POST">
                    <div class="mb-3">
                        <input type="text" name="otp" class="form-control" placeholder="Enter OTP" required>
                    </div>
                    <button class="btn btn-warning w-100 mb-2" name="verify_otp">Verify OTP</button>
                </form>

                <!-- RESEND OTP FORM -->
                <form method="POST">
                    <button class="btn btn-secondary w-100 mb-2" name="resend_otp">Resend OTP</button>
                </form>

                <!-- BACK BUTTON FORM -->
                <form method="POST">
                    <button class="btn btn-dark w-100" name="back_step">Back</button>
                </form>
            <?php endif; ?>



            <!-- Step 3: Reset Password Form -->
            <?php if (isset($_SESSION['step']) && $_SESSION['step'] == "reset"): ?>
                <p class="text-center mt-3">Hello, <?= htmlspecialchars($_SESSION['verified_name']); ?>! Set your new
                    password.</p>

                <form method="POST">
                    <div class="mb-3"><input type="password" name="new_password" class="form-control"
                            placeholder="Enter new password" required></div>
                    <button class="btn btn-success w-100" name="reset_password">Reset Password</button>
                </form>
            <?php endif; ?>

            <div class="text-center mt-3">
                <a href="login.php" style="color:#0d6efd;">← Back to Login</a>
            </div>

        </div>
    </div>

    <footer>
        &copy; 2025 SocialFlow.@DishankPrajapati.
    </footer>

</body>

</html>