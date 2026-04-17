<?php
/**
 * DATABASE CONNECTION TEST
 * Access via: http://localhost/SMS/public/test_connection.php
 */

require_once '../config/db.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Database Connection Test</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 50px auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .success { color: #28a745; background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .error { color: #dc3545; background: #f8d7da; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .info { color: #0c5460; background: #d1ecf1; padding: 15px; border-radius: 5px; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #007bff; color: white; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔍 Database Connection Test</h1>
        
        <?php
        try {
            echo '<div class="success">✅ Database connection successful!</div>';
            
            // Test 1: Check if database exists
            echo '<h2>Database Info</h2>';
            echo '<div class="info">';
            echo '<strong>Database:</strong> ' . DB_NAME . '<br>';
            echo '<strong>Server:</strong> ' . DB_SERVER . '<br>';
            echo '<strong>Username:</strong> ' . DB_USERNAME . '<br>';
            echo '</div>';
            
            // Test 2: Check tables
            echo '<h2>Tables Check</h2>';
            $stmt = $pdo->query("SHOW TABLES");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (count($tables) > 0) {
                echo '<div class="success">✅ Found ' . count($tables) . ' tables</div>';
                echo '<ul>';
                foreach ($tables as $table) {
                    echo '<li>' . $table . '</li>';
                }
                echo '</ul>';
            } else {
                echo '<div class="error">❌ No tables found. Please import the database.</div>';
            }
            
            // Test 3: Check admin user
            echo '<h2>Admin User Check</h2>';
            $stmt = $pdo->prepare("SELECT id, username, email, role, status FROM users WHERE username = 'admin'");
            $stmt->execute();
            $admin = $stmt->fetch();
            
            if ($admin) {
                echo '<div class="success">✅ Admin user found!</div>';
                echo '<table>';
                echo '<tr><th>Field</th><th>Value</th></tr>';
                echo '<tr><td>ID</td><td>' . $admin['id'] . '</td></tr>';
                echo '<tr><td>Username</td><td>' . $admin['username'] . '</td></tr>';
                echo '<tr><td>Email</td><td>' . $admin['email'] . '</td></tr>';
                echo '<tr><td>Role</td><td>' . $admin['role'] . '</td></tr>';
                echo '<tr><td>Status</td><td>' . $admin['status'] . '</td></tr>';
                echo '</table>';
                
                // Test password
                $testPassword = 'admin123';
                $stmt = $pdo->prepare("SELECT password FROM users WHERE username = 'admin'");
                $stmt->execute();
                $pwdRow = $stmt->fetch();
                
                if ($pwdRow && password_verify($testPassword, $pwdRow['password'])) {
                    echo '<div class="success">✅ Password "admin123" is CORRECT!</div>';
                } else {
                    echo '<div class="error">❌ Password "admin123" is INCORRECT. Run fix_admin_password.php</div>';
                }
            } else {
                echo '<div class="error">❌ Admin user not found. Please import the database.</div>';
            }
            
            // Test 4: Count users
            echo '<h2>Users Count</h2>';
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
            $userCount = $stmt->fetch()['count'];
            echo '<div class="info">Total users in database: <strong>' . $userCount . '</strong></div>';
            
        } catch (PDOException $e) {
            echo '<div class="error">❌ Database Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
            echo '<p><strong>Common Issues:</strong></p>';
            echo '<ul>';
            echo '<li>Database "school_sms_db" does not exist - Create it in phpMyAdmin</li>';
            echo '<li>WAMP/XAMPP is not running - Start the server</li>';
            echo '<li>Wrong database credentials - Check config/db.php</li>';
            echo '</ul>';
        }
        ?>
        
        <hr style="margin: 30px 0;">
        <p>
            <a href="fix_admin_password.php">Fix Admin Password</a> | 
            <a href="login.html">Go to Login</a> | 
            <a href="index.html">Homepage</a>
        </p>
    </div>
</body>
</html>

