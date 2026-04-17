<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action or request method.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // --- Fetch Pending Users ---
        if ($action === 'fetch_pending_users') {
            $stmt = $pdo->query("SELECT id, username, email, role, created_at FROM users WHERE status = 'pending' ORDER BY created_at DESC");
            $users = $stmt->fetchAll();
            $response = ['success' => true, 'users' => $users];
        }

        // --- Approve User ---
        else if ($action === 'approve_user') {
            $user_id = (int) ($_POST['user_id'] ?? 0);
            if ($user_id > 0) {
                $pdo->beginTransaction();
                
                // Update user status
                $stmt = $pdo->prepare("UPDATE users SET status = 'approved' WHERE id = ? AND status = 'pending'");
                $stmt->execute([$user_id]);
                
                // Get user info
                $stmt = $pdo->prepare("SELECT role, username, email FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $role = $user['role'];
                    
                    // Check if profile already exists (from registration), if not create it
                    switch ($role) {
                        case 'student':
                            $stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
                            $stmt->execute([$user_id]);
                            if (!$stmt->fetch()) {
                                $stmt = $pdo->prepare("INSERT INTO students (user_id, full_name) VALUES (?, ?)");
                                $stmt->execute([$user_id, $user['username']]);
                            }
                            break;
                        case 'teacher':
                            $stmt = $pdo->prepare("SELECT id FROM teachers WHERE user_id = ?");
                            $stmt->execute([$user_id]);
                            if (!$stmt->fetch()) {
                                $stmt = $pdo->prepare("INSERT INTO teachers (user_id, full_name) VALUES (?, ?)");
                                $stmt->execute([$user_id, $user['username']]);
                            }
                            break;
                        case 'parent':
                            $stmt = $pdo->prepare("SELECT id FROM parents WHERE user_id = ?");
                            $stmt->execute([$user_id]);
                            if (!$stmt->fetch()) {
                                $stmt = $pdo->prepare("INSERT INTO parents (user_id, full_name) VALUES (?, ?)");
                                $stmt->execute([$user_id, $user['username']]);
                            }
                            break;
                    }
                    
                    $pdo->commit();
                    $response = ['success' => true, 'message' => ucfirst($role) . ' approved successfully.'];
                } else {
                    $pdo->rollBack();
                    $response['message'] = 'User not found.';
                }
            }
        }

        // --- Reject User ---
        else if ($action === 'reject_user') {
            $user_id = (int) ($_POST['user_id'] ?? 0);
            if ($user_id > 0) {
                $stmt = $pdo->prepare("UPDATE users SET status = 'rejected' WHERE id = ? AND status = 'pending'");
                $stmt->execute([$user_id]);
                $response = ['success' => true, 'message' => 'User rejected.'];
            }
        }

        // --- Fetch All Approved Users ---
        else if ($action === 'fetch_all_users') {
            $stmt = $pdo->query("SELECT id, username, email, role, status, created_at FROM users WHERE status = 'approved' ORDER BY id ASC");
            $users = $stmt->fetchAll();
            $response = ['success' => true, 'users' => $users];
        }

        // --- Add New User ---
        else if ($action === 'add_user') {
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = trim($_POST['role'] ?? '');

            if (empty($username) || empty($email) || empty($password) || empty($role)) {
                $response['message'] = 'All fields are required.';
            } else {
                $pdo->beginTransaction();
                
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role, status) VALUES (?, ?, ?, ?, 'approved')");
                $stmt->execute([$username, $email, $hashed_password, $role]);
                $user_id = $pdo->lastInsertId();
                
                // Create profile
                switch ($role) {
                    case 'student':
                        $stmt = $pdo->prepare("INSERT INTO students (user_id, full_name) VALUES (?, ?)");
                        $stmt->execute([$user_id, $username]);
                        break;
                    case 'teacher':
                        $stmt = $pdo->prepare("INSERT INTO teachers (user_id, full_name) VALUES (?, ?)");
                        $stmt->execute([$user_id, $username]);
                        break;
                    case 'parent':
                        $stmt = $pdo->prepare("INSERT INTO parents (user_id, full_name) VALUES (?, ?)");
                        $stmt->execute([$user_id, $username]);
                        break;
                }
                
                $pdo->commit();
                $response = ['success' => true, 'message' => 'User added successfully.'];
            }
        }

        // --- Edit User ---
        else if ($action === 'edit_user') {
            $user_id = (int) ($_POST['id'] ?? 0);
            $email = trim($_POST['email'] ?? '');
            $role = trim($_POST['role'] ?? '');
            $password = $_POST['password'] ?? '';

            if ($user_id > 0) {
                $sql = "UPDATE users SET email = ?, role = ?";
                $params = [$email, $role];

                if (!empty($password)) {
                    $sql .= ", password = ?";
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= " WHERE id = ?";
                $params[] = $user_id;

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $response = ['success' => true, 'message' => 'User updated successfully.'];
            }
        }

        // --- Delete User ---
        else if ($action === 'delete_user') {
            $user_id = (int) ($_POST['user_id'] ?? 0);
            if ($user_id > 0) {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $response = ['success' => true, 'message' => 'User deleted.'];
            }
        }

        // --- Get Dashboard Stats ---
        else if ($action === 'get_stats') {
            $stats = [];
            
            // Total students
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'student' AND status = 'approved'");
            $stats['total_students'] = $stmt->fetch()['count'];
            
            // Total teachers
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'teacher' AND status = 'approved'");
            $stats['total_teachers'] = $stmt->fetch()['count'];
            
            // Pending users
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE status = 'pending'");
            $stats['pending_users'] = $stmt->fetch()['count'];
            
            // Pending payments
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM fee_payments WHERE status = 'pending'");
            $stats['pending_payments'] = $stmt->fetch()['count'];
            
            $response = ['success' => true, 'stats' => $stats];
        }

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>