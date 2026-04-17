<?php
/**
 * FIX ADMIN PASSWORD SCRIPT
 * Run this once via: http://localhost/SMS/public/fix_admin_password.php
 * This will update the admin password to "admin123"
 */

require_once '../config/db.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Fix Admin Password</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #f5f5f5; }
        .container { max-width: 600px; margin: 50px auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .success { color: #28a745; background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .info { color: #0c5460; background: #d1ecf1; padding: 15px; border-radius: 5px; margin: 10px 0; }
        button { background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; }
        button:hover { background: #0056b3; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Fix Admin Password</h1>
        
        <?php
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_password'])) {
            try {
                // Generate new password hash for "admin123"
                $new_password_hash = password_hash('admin123', PASSWORD_DEFAULT);
                
                // Update admin password
                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
                $stmt->execute([$new_password_hash]);
                
                if ($stmt->rowCount() > 0) {
                    echo '<div class="success">✅ <strong>Success!</strong> Admin password has been updated to: <code>admin123</code></div>';
                    echo '<div class="info">You can now login with:<br><strong>Username:</strong> admin<br><strong>Password:</strong> admin123</div>';
                    echo '<p><a href="login.html"><button>Go to Login</button></a></p>';
                } else {
                    echo '<div class="error">❌ Admin user not found. Make sure database is imported.</div>';
                }
            } catch (PDOException $e) {
                echo '<div class="error">❌ Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        } else {
            // Check if admin exists
            try {
                $stmt = $pdo->prepare("SELECT id, username, email, role, status FROM users WHERE username = 'admin'");
                $stmt->execute();
                $admin = $stmt->fetch();
                
                if ($admin) {
                    echo '<div class="info">';
                    echo '<strong>Current Admin Info:</strong><br>';
                    echo 'ID: ' . $admin['id'] . '<br>';
                    echo 'Username: ' . $admin['username'] . '<br>';
                    echo 'Email: ' . $admin['email'] . '<br>';
                    echo 'Role: ' . $admin['role'] . '<br>';
                    echo 'Status: ' . $admin['status'] . '<br>';
                    echo '</div>';
                    
                    echo '<form method="POST">';
                    echo '<p>Click the button below to reset admin password to: <strong>admin123</strong></p>';
                    echo '<button type="submit" name="fix_password">Fix Admin Password</button>';
                    echo '</form>';
                } else {
                    echo '<div class="error">❌ Admin user not found in database. Please import the database first.</div>';
                }
            } catch (PDOException $e) {
                echo '<div class="error">❌ Database Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
                echo '<p>Make sure:</p><ul><li>WAMP/XAMPP is running</li><li>Database "school_sms_db" exists</li><li>Tables are imported</li></ul>';
            }
        }
        ?>
        
        <hr style="margin: 30px 0;">
        <p><a href="index.html">← Back to Homepage</a> | <a href="login.html">Go to Login</a></p>
    </div>
</body>
</html>

