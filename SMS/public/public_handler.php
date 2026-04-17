<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    try {
        // --- Get Public Notices ---
        if ($action === 'get_notices') {
            $stmt = $pdo->query("
                SELECT title, content, publish_date, priority
                FROM notices 
                WHERE is_active = 1 AND target_audience = 'all'
                ORDER BY publish_date DESC
                LIMIT 5
            ");
            $notices = $stmt->fetchAll();
            $response = ['success' => true, 'notices' => $notices];
        }

        // --- Get Public Stats ---
        else if ($action === 'get_stats') {
            $stats = [];
            
            // Total students
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'student' AND status = 'approved'");
            $stats['students'] = $stmt->fetch()['count'];
            
            // Total teachers
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'teacher' AND status = 'approved'");
            $stats['teachers'] = $stmt->fetch()['count'];
            
            // Total classes
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM classes");
            $stats['classes'] = $stmt->fetch()['count'];
            
            $response = ['success' => true, 'stats' => $stats];
        }

        // --- Get Classes for Registration ---
        else if ($action === 'get_classes') {
            $stmt = $pdo->query("SELECT id, class_name, section FROM classes ORDER BY class_name, section");
            $classes = $stmt->fetchAll();
            $response = ['success' => true, 'classes' => $classes];
        }

        // --- Get School Settings ---
        else if ($action === 'get_settings') {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
            $settings = [];
            while ($row = $stmt->fetch()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            $response = ['success' => true, 'settings' => $settings];
        }

        // --- Check Session / Remember Token ---
        else if ($action === 'check_session') {
            if (isset($_SESSION['user_id'])) {
                $response = ['success' => true, 'logged_in' => true, 'user' => [
                    'id' => $_SESSION['user_id'],
                    'username' => $_SESSION['username'] ?? null,
                    'role' => $_SESSION['role'] ?? null
                ]];
            } else if (isset($_COOKIE['remember_token']) && !empty($_COOKIE['remember_token'])) {
                $token = $_COOKIE['remember_token'];
                $stmt = $pdo->prepare("SELECT id, username, role, status FROM users WHERE remember_token = ? LIMIT 1");
                $stmt->execute([$token]);
                $user = $stmt->fetch();
                if ($user && $user['status'] === 'approved') {
                    // restore session
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    $response = ['success' => true, 'logged_in' => true, 'user' => [
                        'id' => $user['id'], 'username' => $user['username'], 'role' => $user['role']
                    ]];
                } else {
                    $response = ['success' => true, 'logged_in' => false];
                }
            } else {
                $response = ['success' => true, 'logged_in' => false];
            }
        }

    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>

