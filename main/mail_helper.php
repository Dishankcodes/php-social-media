<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// PHPMailer files
require __DIR__ . '/phpmailer/Exception.php';
require __DIR__ . '/phpmailer/PHPMailer.php';
require __DIR__ . '/phpmailer/SMTP.php';

// SMTP configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', '');        // ← your Gmail
define('SMTP_PASS', '');     // ← App Password
define('SMTP_FROM', '');        // Sender
define('SMTP_FROM_NAME', 'SocialFlow');            // Display name

/**
 * Send OTP email using SMTP (PHPMailer)
 */
function sendOTPEmail($toEmail, $otp)
{
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;

        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress($toEmail);

        $mail->isHTML(true);
        $mail->Subject = 'Your OTP Code - SocialFlow';
        $mail->Body = "
            <p>Your OTP for password reset is:</p>
            <h2 style='text-align:center;'>$otp</h2>
            <p>This OTP is valid for 10 minutes.</p>
        ";

        $mail->send();
        return true;

    } catch (Exception $e) {
        return false; 
    }
}
