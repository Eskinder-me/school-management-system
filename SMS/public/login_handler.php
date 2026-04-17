<?php
require_once '../config/db.php';

header('Content-Type: application/json');
$response = ['success' => false, 'message' => 'Invalid Credentials', 'role' => null];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $response['message'] = 'Username and password are required.';
        echo json_encode($response);
        exit;
    }

    try {
        // Check if user exists
        $stmt = $pdo->prepare("SELECT id, username, email, password, role, status FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        if (!$user) {
            $response['message'] = 'User not found. Please check your username.';
            echo json_encode($response);
            exit;
        }

        // Verify password
        if (password_verify($password, $user['password'])) {
            // Password is correct, check status
            if ($user['status'] === 'pending') {
                $response['message'] = 'Account pending approval. Please wait for admin activation.';
            } elseif ($user['status'] === 'rejected') {
                $response['message'] = 'Your account was rejected. Contact administration.';
            } elseif ($user['status'] === 'suspended') {
                $response['message'] = 'Your account is suspended. Contact administration.';
            } elseif ($user['status'] === 'approved') {
                // Start session
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                // Create a persistent remember token and set cookie (optional)
                try {
                    $token = bin2hex(random_bytes(16));
                    $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                    $stmt->execute([$token, $user['id']]);
                    // Set cookie for 30 days
                    setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', false, true);
                } catch (Exception $e) {
                    // ignore token creation errors
                }

                // Log login activity
                try {
                    $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'login', 'User logged in', ?)");
                    $stmt->execute([$user['id'], $_SERVER['REMOTE_ADDR'] ?? '']);
                } catch (PDOException $e) {
                    // Log error but don't fail login
                    error_log("Failed to log activity: " . $e->getMessage());
                }

                $response = [
                    'success' => true,
                    'message' => 'Login successful.',
                    'role' => $user['role'],
                    'username' => $user['username']
                ];
            } else {
                $response['message'] = 'Account status is invalid. Contact administration.';
            }
        } else {
            // Password incorrect
            $response['message'] = 'Invalid password. Please check your password.';

            // If admin user and password is admin123, suggest fixing password
            if ($user['username'] === 'admin' && $password === 'admin123') {
                $response['message'] = 'Password hash mismatch. Please run fix_admin_password.php to reset admin password.';
            }
        }
    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
        error_log("Login error: " . $e->getMessage());
    }
} else {
    $response['message'] = 'Invalid request method.';
}

echo json_encode($response);
?>