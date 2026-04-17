<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // --- Publish Notice ---
        if ($action === 'publish_notice') {
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $target_audience = $_POST['target_audience'] ?? 'all';
            $priority = $_POST['priority'] ?? 'normal';
            $target_class_id = !empty($_POST['target_class_id']) ? (int)$_POST['target_class_id'] : null;
            $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
            $published_by = (int) ($_SESSION['user_id'] ?? 1);

            if (!empty($title) && !empty($content)) {
                $stmt = $pdo->prepare("
                    INSERT INTO notices (title, content, target_audience, priority, target_class_id, expiry_date, published_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$title, $content, $target_audience, $priority, $target_class_id, $expiry_date, $published_by]);
                $response = ['success' => true, 'message' => 'Notice published successfully.'];
            } else {
                $response['message'] = 'Title and content are required.';
            }
        }

        // --- Fetch Notices ---
        else if ($action === 'fetch_notices') {
            $limit = (int) ($_POST['limit'] ?? 0);
            $sql = "
                SELECT n.*, u.username as published_by_name, c.class_name, c.section
                FROM notices n 
                JOIN users u ON n.published_by = u.id 
                LEFT JOIN classes c ON n.target_class_id = c.id
                WHERE n.is_active = 1 
                ORDER BY n.publish_date DESC
            ";
            if ($limit > 0) {
                $sql .= " LIMIT " . $limit;
            }
            $stmt = $pdo->query($sql);
            $notices = $stmt->fetchAll();
            $response = ['success' => true, 'notices' => $notices];
        }

        // --- Fetch All Notices (Admin) ---
        else if ($action === 'fetch_all_notices') {
            $stmt = $pdo->query("
                SELECT n.*, u.username as published_by_name, c.class_name, c.section
                FROM notices n 
                JOIN users u ON n.published_by = u.id 
                LEFT JOIN classes c ON n.target_class_id = c.id
                ORDER BY n.publish_date DESC
                LIMIT 100
            ");
            $notices = $stmt->fetchAll();
            $response = ['success' => true, 'notices' => $notices];
        }

        // --- Delete Notice ---
        else if ($action === 'delete_notice') {
            $notice_id = (int) ($_POST['notice_id'] ?? 0);
            if ($notice_id > 0) {
                $stmt = $pdo->prepare("UPDATE notices SET is_active = 0 WHERE id = ?");
                $stmt->execute([$notice_id]);
                $response = ['success' => true, 'message' => 'Notice deleted successfully.'];
            } else {
                $response['message'] = 'Invalid notice ID.';
            }
        }

        // --- Delete Notice ---
        else if ($action === 'delete_notice') {
            $notice_id = (int) ($_POST['notice_id'] ?? 0);
            if ($notice_id > 0) {
                $stmt = $pdo->prepare("UPDATE notices SET is_active = 0 WHERE id = ?");
                $stmt->execute([$notice_id]);
                $response = ['success' => true, 'message' => 'Notice deleted.'];
            }
        }

        // --- Get System Settings ---
        else if ($action === 'get_settings' || $action === 'fetch_settings') {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
            $settings = [];
            while ($row = $stmt->fetch()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            $response = ['success' => true, 'settings' => $settings];
        }

        // --- Update System Settings ---
        else if ($action === 'update_settings') {
            $settings_to_update = [
                'school_name' => trim($_POST['school_name'] ?? ''),
                'academic_year' => trim($_POST['academic_year'] ?? ''),
                'school_email' => trim($_POST['school_email'] ?? ''),
                'school_phone' => trim($_POST['school_phone'] ?? ''),
                'school_address' => trim($_POST['school_address'] ?? '')
            ];

            foreach ($settings_to_update as $key => $value) {
                if (!empty($value)) {
                    $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                    $stmt->execute([$key, $value, $value]);
                }
            }

            $response = ['success' => true, 'message' => 'Settings updated successfully.'];
        }

        // --- Log Activity ---
        else if ($action === 'log_activity') {
            $user_id = (int) ($_SESSION['user_id'] ?? 0);
            $action_type = trim($_POST['action_type'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';

            $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
            $stmt->execute([$user_id ?: null, $action_type, $description, $ip]);
            $response = ['success' => true];
        }

        // --- Fetch Activity Logs ---
        else if ($action === 'fetch_logs') {
            $limit = (int) ($_POST['limit'] ?? 50);
            $stmt = $pdo->prepare("
                SELECT al.*, u.username 
                FROM activity_logs al 
                LEFT JOIN users u ON al.user_id = u.id 
                ORDER BY al.created_at DESC 
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            $logs = $stmt->fetchAll();
            $response = ['success' => true, 'logs' => $logs];
        }

        // --- Messaging: Fetch parent messages for admin ---
        else if ($action === 'fetch_parent_messages') {
            $admin_id = (int) ($_SESSION['user_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT m.*, u.username as from_username, u.email as from_email FROM messages m JOIN users u ON m.sender_id = u.id WHERE m.receiver_id = ? ORDER BY m.created_at DESC LIMIT 200");
            $stmt->execute([$admin_id]);
            $messages = $stmt->fetchAll();
            $response = ['success' => true, 'messages' => $messages];
        }

        // --- View a specific parent message ---
        else if ($action === 'view_parent_message') {
            $message_id = (int) ($_POST['message_id'] ?? 0);
            $admin_id = (int) ($_SESSION['user_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT m.*, u.username as from_username, u.email as from_email FROM messages m JOIN users u ON m.sender_id = u.id WHERE m.id = ? AND m.receiver_id = ? LIMIT 1");
            $stmt->execute([$message_id, $admin_id]);
            $msg = $stmt->fetch();
            if ($msg) {
                // mark as read
                $upd = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?");
                $upd->execute([$message_id, $admin_id]);
                $response = ['success' => true, 'message' => $msg];
            } else {
                $response['message'] = 'Message not found or unauthorized.';
            }
        }

        // --- Admin sends message to parents or all users ---
        else if ($action === 'send_admin_message') {
            $admin_id = (int) ($_SESSION['user_id'] ?? 0);
            $recipient = $_POST['recipient'] ?? 'parents';
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');

            if (empty($message)) {
                $response['message'] = 'Message content required.';
            } else {
                if ($recipient === 'parents') {
                    $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'parent'");
                } else if ($recipient === 'all') {
                    $stmt = $pdo->query("SELECT id FROM users");
                } else {
                    // allow sending to a specific user id
                    $rid = (int)$recipient;
                    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ?");
                    $stmt->execute([$rid]);
                }

                $targets = $stmt->fetchAll();
                if (!$targets) {
                    $response['message'] = 'No recipients found.';
                } else {
                    $insert = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, subject, message) VALUES (?, ?, ?, ?)");
                    foreach ($targets as $t) {
                        $insert->execute([$admin_id, $t['id'], $subject, $message]);
                    }
                    $response = ['success' => true, 'message' => 'Message sent to recipients.'];
                }
            }
        }

    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>