<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

// 6 digits, cryptographically random, keeps leading zeros
function generate_otp(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function send_otp_email(string $to, string $username, string $otp): bool
{
    $cfg  = require __DIR__ . '/mail.php';
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['username'];
        $mail->Password   = $cfg['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $cfg['port'];

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = 'Your verification code';
        $mail->Body    = '<p>Hi ' . htmlspecialchars($username) . ',</p>'
            . '<p>Your verification code is:</p>'
            . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px;">' . $otp . '</p>'
            . '<p>It expires in 10 minutes. If you did not sign up, ignore this email.</p>';
        $mail->AltBody = "Hi $username, your verification code is $otp. It expires in 10 minutes.";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

function send_reset_email(string $to, string $otp): bool
{
    $cfg  = require __DIR__ . '/mail.php';
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['username'];
        $mail->Password   = $cfg['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $cfg['port'];

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = 'Your password reset code';
        $mail->Body    = '<p>We received a request to reset your password.</p>'
            . '<p>Your code is:</p>'
            . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px;">' . $otp . '</p>'
            . '<p>It expires in 10 minutes. If you did not ask for this, you can ignore this email.</p>';
        $mail->AltBody = "Your password reset code is $otp. It expires in 10 minutes.";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

function send_login_code_email(string $to, string $username, string $otp): bool
{
    $cfg  = require __DIR__ . '/mail.php';
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['username'];
        $mail->Password   = $cfg['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $cfg['port'];

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = 'Your login code';
        $mail->Body    = '<p>Hi ' . htmlspecialchars($username) . ',</p>'
            . '<p>Your login code is:</p>'
            . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px;">' . $otp . '</p>'
            . '<p>It expires in 10 minutes. If this was not you, change your password.</p>';
        $mail->AltBody = "Hi $username, your login code is $otp. It expires in 10 minutes.";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

function send_mail(string $to, string $subject, string $html, string $text): bool
{
    $cfg  = require __DIR__ . '/mail.php';
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['username'];
        $mail->Password   = $cfg['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $cfg['port'];

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $text;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

function send_profile_code_email(string $to, string $username, string $otp, string $field): bool
{
    $labels = ['username' => 'username', 'email' => 'email address', 'password' => 'password'];
    $what   = $labels[$field] ?? 'profile';

    $html = '<p>Hi ' . htmlspecialchars($username) . ',</p>'
        . '<p>We received a request to change your ' . $what . '. Your code is:</p>'
        . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px;">' . $otp . '</p>'
        . '<p>It expires in 10 minutes. If this was not you, change your password right away.</p>';
    $text = "Hi $username, your code to change your $what is $otp. It expires in 10 minutes.";

    return send_mail($to, 'Confirm your profile change', $html, $text);
}
