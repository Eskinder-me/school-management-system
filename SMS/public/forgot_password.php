<?php
require_once '../config/db.php';

// Hide errors from output and use buffering to ensure only JSON is returned
error_reporting(0);
ini_set('display_errors', 0);
ob_start();
header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Invalid request'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ob_end_clean();
    echo json_encode($response);
    exit;
}

$identifier = trim($_POST['identifier'] ?? '');
if (!$identifier) {
    $response['message'] = 'Please provide email or phone.';
    ob_end_clean();
    echo json_encode($response);
    exit;
}

try {
    // Ensure password_resets table exists (safe to run multiple times)
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(128) DEFAULT NULL,
        code VARCHAR(16) DEFAULT NULL,
        type ENUM('email','sms') NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // If identifier is email
    if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
        $stmt = $pdo->prepare('SELECT id, email, username FROM users WHERE email = ?');
        $stmt->execute([$identifier]);
        $user = $stmt->fetch();
        if (!$user) {
            $response['message'] = 'No account found with that email.';
            ob_end_clean(); echo json_encode($response); exit;
        }

        $token = bin2hex(random_bytes(20));
        $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
        $ins = $pdo->prepare('INSERT INTO password_resets (user_id, token, type, expires_at) VALUES (?, ?, ?, ?)');
        $ins->execute([$user['id'], $token, 'email', $expires]);

        // Build reset link
        $host = $_SERVER['HTTP_HOST'];
        $path = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
        $resetLink = "http://$host$path/reset_password.php?token=$token";

        $subject = 'Password reset request';
        $message = "Hello {$user['username']},\n\nWe received a request to reset your password. Click the link below to reset your password (valid for 1 hour):\n\n$resetLink\n\nIf you did not request a password reset, ignore this message.\n\nRegards,\nSchool SMS System";

        $sent = false;
        // If Composer autoload & PHPMailer present, use it for SMTP
        if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
            try {
                require __DIR__ . '/../vendor/autoload.php';
                $defaultEncryption = 'tls';
                if (class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
                    // Instantiate PHPMailer via a variable class name to avoid static analysis errors
                    $mailerClass = '\PHPMailer\PHPMailer\PHPMailer';
                    $mail = new $mailerClass(true);
                    // Load SMTP config from optional file
                    if (file_exists(__DIR__ . '/../config/mail_config.php')) {
                        require __DIR__ . '/../config/mail_config.php';
                    }
                    // Default to localhost sendmail if no SMTP configured
                    if (defined('SMTP_HOST') && SMTP_HOST) {
                        $mail->isSMTP();
                        $mail->Host = SMTP_HOST;
                        $mail->SMTPAuth = true;
                        $mail->Username = SMTP_USER ?? '';
                        $mail->Password = SMTP_PASS ?? '';
                        $mail->SMTPSecure = defined('SMTP_SECURE') ? SMTP_SECURE : $defaultEncryption;
                        $mail->Port = SMTP_PORT ?? 587;
                    }
                    $mail->setFrom(SMTP_FROM ?? 'no-reply@' . $host, SMTP_FROM_NAME ?? 'School SMS');
                    $mail->addAddress($user['email'], $user['username']);
                    $mail->Subject = $subject;
                    $mail->Body = $message;
                    $mail->send();
                    $sent = true;
                } else {
                    // PHPMailer not available despite autoload — fallback to mail()
                    $headers = 'From: no-reply@' . $host . "\r\n";
                    $sent = @mail($user['email'], $subject, $message, $headers);
                    if (!$sent) {
                        try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([$user['id'], 'password_reset_mail_failed', 'mail() returned false (fallback from missing PHPMailer)', $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $e) {}
                    }
                }
            } catch (Exception $e) {
                // Log PHPMailer error to activity_logs
                try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([$user['id'], 'password_reset_email_error', $e->getMessage(), $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $e) {}
                $sent = false;
            }
        } else {
            // Fallback to mail(); suppress warnings
            $headers = 'From: no-reply@' . $host . "\r\n";
            $sent = @mail($user['email'], $subject, $message, $headers);
            if (!$sent) {
                try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([$user['id'], 'password_reset_mail_failed', 'mail() returned false', $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $e) {}
            }
        }

        $response['success'] = true;
        $response['message'] = $sent ? 'Reset link sent to your email.' : 'Reset link created.';
        // Include the reset link in the JSON response so front-end can display it (useful for development/local testing)
        $response['reset_link'] = $resetLink;
        ob_end_clean(); echo json_encode($response); exit;
    }

    // Else assume phone number (SMS)
    $phone = preg_replace('/[^0-9+]/', '', $identifier);
    $stmt = $pdo->prepare('SELECT id, phone, username FROM users WHERE phone = ?');
    $stmt->execute([$phone]);
    $user = $stmt->fetch();
    if (!$user) { $response['message'] = 'No account found with that phone number.'; ob_end_clean(); echo json_encode($response); exit; }

    $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 900); // 15 minutes
    $ins = $pdo->prepare('INSERT INTO password_resets (user_id, code, type, expires_at) VALUES (?, ?, ?, ?)');
    $ins->execute([$user['id'], $code, 'sms', $expires]);

    // Attempt SMS via configured gateway if provided in config/sms_config.php (optional)
    $smsSent = false;
    if (file_exists(__DIR__ . '/../config/sms_config.php')) {
        try {
            require __DIR__ . '/../config/sms_config.php';

            if (!function_exists('send_sms_via_gateway')) {
                function send_sms_via_gateway($to, $message) {
                    // Expect SMS_API_URL, SMS_API_KEY, SMS_SENDER to be defined in config/sms_config.php
                    if (!defined('SMS_API_URL')) return false;
                    $payload = [
                        'api_key' => defined('SMS_API_KEY') ? SMS_API_KEY : '',
                        'to' => $to,
                        'from' => defined('SMS_SENDER') ? SMS_SENDER : '',
                        'message' => $message
                    ];

                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, SMS_API_URL);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
                    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                    $resp = curl_exec($ch);
                    $curlErr = curl_error($ch);
                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);

                    if ($resp === false || $httpCode < 200 || $httpCode >= 300) {
                        error_log("SMS gateway error: code={$httpCode} err={$curlErr} resp={$resp}");
                        return false;
                    }
                    return true;
                }
            }

            $smsSent = send_sms_via_gateway($phone, "Your reset code: $code");
            if (!$smsSent) {
                try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([$user['id'], 'password_reset_sms_failed', 'SMS gateway returned failure', $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $e) {}
            }
        } catch (Exception $e) {
            try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([$user['id'], 'password_reset_sms_error', $e->getMessage(), $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $ee) {}
        }
    }

    // Log code in activity_logs for local development (only)
    try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([$user['id'], 'password_reset_sms', "Reset code: $code", $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $e) {}

    $response['success'] = true;
    $response['message'] = $smsSent ? 'Short code sent to phone.' : 'Short code generated. Configure SMS gateway to send codes; for local dev the code is logged in activity_logs.';
    // Include short code in response for development convenience (only for local/dev use)
    $response['sms_code'] = $code;
    ob_end_clean(); echo json_encode($response); exit;

} catch (Exception $e) {
    // Log server error
    try { $log = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'); $log->execute([null, 'forgot_password_error', $e->getMessage(), $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Exception $ee) {}
    $response['message'] = 'Server error. Check logs.';
    ob_end_clean(); echo json_encode($response); exit;
}

?>