<?php
/**
 * mail_helper.php — send email through SMTP (PHPMailer). Credentials come from config.php.
 */
require_once __DIR__ . '/app.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

function mail_configured(): bool
{
    return SMTP_USER !== '' && SMTP_PASS !== '';
}

/** Generic sender. $htmlBody must already be escaped. Returns true on success. */
function send_mail(string $toEmail, string $subject, string $htmlBody, string $altBody = ''): bool
{
    if (!mail_configured() || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log('[SocialFlow] Mail not sent: SMTP not configured or bad address.');
        return false;
    }
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = (int)SMTP_PORT === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)SMTP_PORT;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 15;

        $mail->setFrom(SMTP_FROM !== '' ? SMTP_FROM : SMTP_USER, SMTP_FROM_NAME);
        $mail->addAddress($toEmail);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody !== '' ? $altBody : trim(strip_tags($htmlBody));
        $mail->send();
        return true;
    } catch (MailException $e) {
        error_log('[SocialFlow] Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

/** Send a password-reset OTP. */
function sendOTPEmail(string $toEmail, string $otp): bool
{
    $safe = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $body = "
        <p>Your SocialFlow password reset code is:</p>
        <h2 style='text-align:center;letter-spacing:4px;'>{$safe}</h2>
        <p>This code is valid for 10 minutes. If you did not request it, you can ignore this email.</p>
    ";
    return send_mail($toEmail, 'Your password reset code - SocialFlow', $body, "Your SocialFlow reset code: {$otp} (valid 10 minutes)");
}
