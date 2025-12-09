<?php

$email_config = file_exists(__DIR__ . '/email_config.php') ? require __DIR__ . '/email_config.php' : [];

function sendEmail($to, $subject, $htmlMessage, $config)
{
    $composer_autoload = __DIR__ . '/vendor/autoload.php';
    if (!file_exists($composer_autoload)) {
        return false;
    }
    require_once $composer_autoload;

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        if ($config['debug'] ?? false) {
            $mail->SMTPDebug = \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
            $mail->Debugoutput = function ($str, $level) {
                error_log("PHPMailer: $str");
            };
        }

        $mail->isSMTP();
        $mail->SMTPAuth = true;
        $mail->Host = $config['smtp_host'] ?? 'smtp.gmail.com';
        $mail->SMTPSecure = $config['smtp_secure'] === 'SSL' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $config['smtp_port'] ?? 587;
        $mail->Username = $config['smtp_username'] ?? '';
        $mail->Password = $config['smtp_password'] ?? '';
        $mail->setFrom($config['from_email'] ?? 'noreply@todoapp.lv', $config['from_name'] ?? 'Todo App');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlMessage;
        $mail->CharSet = 'UTF-8';
        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log("PHPMailer Error: " . $mail->ErrorInfo);
        return false;
    }
}

function sendWelcomeEmail($email, $username)
{
    global $email_config;
    $subject = "Todo App";
    $htmlMessage = "<html><body><h2>Todo App</h2><p>Sveiki, {$username}!</p><p>Viss darbojas!</p></body></html>";
    return sendEmail($email, $subject, $htmlMessage, $email_config);
}

function sendVerificationEmail($email, $username, $token)
{
    global $email_config;

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $baseUrl = $protocol . $host;
    $verificationUrl = $baseUrl . '/todo-app/verify_email.php?token=' . urlencode($token);

    $subject = "E-pasta verifikācija - Todo App";
    $htmlMessage = "
    <html>
    <body style='font-family: Arial, sans-serif;'>
        <h2 style='color: #333;'>E-pasta verifikācija</h2>
        <p>Sveiki, <strong>{$username}</strong>!</p>
        <p>Lūdzu, apstiprini savu e-pasta adresi, noklikšķinot uz zemāk esošās pogas:</p>
        <p style='margin: 20px 0;'>
            <a href='{$verificationUrl}' style='background-color: #4CAF50; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Apstiprināt e-pastu</a>
        </p>
       
        
    </body>
    </html>";

    return sendEmail($email, $subject, $htmlMessage, $email_config);
}
