<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

// Check if parent is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'parent') {
    $response['message'] = 'Unauthorized access.';
    echo json_encode($response);
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // Get parent info
        $stmt = $pdo->prepare("SELECT * FROM parents WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $parent = $stmt->fetch();
        $parent_id = $parent ? $parent['id'] : 0;

        // --- Get Profile ---
        if ($action === 'get_profile') {
            $stmt = $pdo->prepare("
                SELECT p.*, u.username, u.email
                FROM parents p
                JOIN users u ON p.user_id = u.id
                WHERE p.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $profile = $stmt->fetch();
            $response = ['success' => true, 'profile' => $profile];
        }

        // --- Update Profile ---
        else if ($action === 'update_profile') {
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $occupation = trim($_POST['occupation'] ?? '');
            $relationship = $_POST['relationship'] ?? 'guardian';

            $stmt = $pdo->prepare("UPDATE parents SET full_name = ?, phone = ?, address = ?, occupation = ?, relationship = ? WHERE user_id = ?");
            $stmt->execute([$full_name, $phone, $address, $occupation, $relationship, $user_id]);
            $response = ['success' => true, 'message' => 'Profile updated.'];
        }

        // --- Get Children ---
        else if ($action === 'get_children') {
            $stmt = $pdo->prepare("
                SELECT s.*, u.email, c.class_name, c.section,
                       (SELECT COUNT(*) FROM attendance WHERE student_id = s.id AND status = 'present') as present_days,
                       (SELECT COUNT(*) FROM attendance WHERE student_id = s.id) as total_days
                FROM students s
                JOIN users u ON s.user_id = u.id
                LEFT JOIN classes c ON s.class_id = c.id
                WHERE s.parent_id = ?
            ");
            $stmt->execute([$user_id]);
            $children = $stmt->fetchAll();
            $response = ['success' => true, 'children' => $children];
        }

        // --- Link Student to Parent ---
        else if ($action === 'link_student') {
            $student_identifier = trim($_POST['student_identifier'] ?? '');
            
            if (empty($student_identifier)) {
                $response['message'] = 'Please enter student username or email.';
                echo json_encode($response);
                exit;
            }

            // Find student by username or email
            $stmt = $pdo->prepare("
                SELECT u.id as user_id, s.id as student_id, u.status, s.parent_id, s.full_name
                FROM users u
                JOIN students s ON u.id = s.user_id
                WHERE (u.username = ? OR u.email = ?) AND u.role = 'student'
            ");
            $stmt->execute([$student_identifier, $student_identifier]);
            $student = $stmt->fetch();

            if (!$student) {
                $response['message'] = 'Student not found. Please check the username or email.';
                echo json_encode($response);
                exit;
            }

            if ($student['status'] !== 'approved') {
                $response['message'] = 'This student account is not yet approved by admin.';
                echo json_encode($response);
                exit;
            }

            if ($student['parent_id'] !== null && $student['parent_id'] != $user_id) {
                $response['message'] = 'This student is already linked to another parent account.';
                echo json_encode($response);
                exit;
            }

            if ($student['parent_id'] == $user_id) {
                $response['message'] = 'This student is already linked to your account.';
                echo json_encode($response);
                exit;
            }

            // Link student to this parent
            $stmt = $pdo->prepare("UPDATE students SET parent_id = ? WHERE id = ?");
            $stmt->execute([$user_id, $student['student_id']]);
            
            $response = ['success' => true, 'message' => 'Student "' . $student['full_name'] . '" linked successfully!'];
        }

        // --- Unlink Student ---
        else if ($action === 'unlink_student') {
            $student_id = (int) ($_POST['student_id'] ?? 0);
            
            // Verify this student belongs to this parent
            $stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND parent_id = ?");
            $stmt->execute([$student_id, $user_id]);
            if (!$stmt->fetch()) {
                $response['message'] = 'Invalid student or not linked to your account.';
                echo json_encode($response);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE students SET parent_id = NULL WHERE id = ?");
            $stmt->execute([$student_id]);
            $response = ['success' => true, 'message' => 'Student unlinked successfully.'];
        }

        // --- Get Child Results ---
        else if ($action === 'get_child_results') {
            $child_id = (int) ($_POST['child_id'] ?? 0);
            
            // Verify this child belongs to this parent
            $stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND parent_id = ?");
            $stmt->execute([$child_id, $user_id]);
            if (!$stmt->fetch()) {
                $response['message'] = 'Invalid child selection.';
                echo json_encode($response);
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT r.*, e.exam_name, e.exam_type, e.exam_date, e.total_marks, sub.subject_name
                FROM results r
                JOIN exams e ON r.exam_id = e.id
                JOIN subjects sub ON e.subject_id = sub.id
                WHERE r.student_id = ? AND r.status = 'published'
                ORDER BY e.exam_date DESC
            ");
            $stmt->execute([$child_id]);
            $results = $stmt->fetchAll();
            $response = ['success' => true, 'results' => $results];
        }

        // --- Get Child Attendance ---
        else if ($action === 'get_child_attendance') {
            $child_id = (int) ($_POST['child_id'] ?? 0);
            $month = (int) ($_POST['month'] ?? date('n'));
            $year = (int) ($_POST['year'] ?? date('Y'));

            // Verify child belongs to parent
            $stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND parent_id = ?");
            $stmt->execute([$child_id, $user_id]);
            if (!$stmt->fetch()) {
                $response['message'] = 'Invalid child selection.';
                echo json_encode($response);
                exit;
            }

            // Check if approval_status column exists
            try {
                $stmt = $pdo->prepare("
                    SELECT * FROM attendance 
                    WHERE student_id = ? AND MONTH(date) = ? AND YEAR(date) = ?
                    AND (approval_status = 'approved' OR approval_status IS NULL)
                    ORDER BY date DESC
                ");
                $stmt->execute([$child_id, $month, $year]);
            } catch (PDOException $e) {
                // Fallback if approval_status doesn't exist
                $stmt = $pdo->prepare("
                    SELECT * FROM attendance 
                    WHERE student_id = ? AND MONTH(date) = ? AND YEAR(date) = ?
                    ORDER BY date DESC
                ");
                $stmt->execute([$child_id, $month, $year]);
            }
            $attendance = $stmt->fetchAll();
            
            $total = count($attendance);
            $present = 0;
            foreach ($attendance as $a) {
                if ($a['status'] === 'present' || $a['status'] === 'late') $present++;
            }

            $response = [
                'success' => true,
                'attendance' => $attendance,
                'stats' => [
                    'total' => $total,
                    'present' => $present,
                    'absent' => $total - $present,
                    'rate' => $total > 0 ? round(($present / $total) * 100) : 0
                ]
            ];
        }

        // --- Get Child Fees ---
        else if ($action === 'get_child_fees') {
            $child_id = (int) ($_POST['child_id'] ?? 0);

            // Verify child belongs to parent
            $stmt = $pdo->prepare("SELECT id, class_id FROM students WHERE id = ? AND parent_id = ?");
            $stmt->execute([$child_id, $user_id]);
            $child = $stmt->fetch();
            if (!$child) {
                $response['message'] = 'Invalid child selection.';
                echo json_encode($response);
                exit;
            }

            // Fee structure
            $stmt = $pdo->prepare("SELECT * FROM fee_structure WHERE class_id = ?");
            $stmt->execute([$child['class_id']]);
            $structure = $stmt->fetchAll();

            // Payments
            $stmt = $pdo->prepare("
                SELECT fp.*, fs.fee_type, fs.amount as total_amount
                FROM fee_payments fp
                JOIN fee_structure fs ON fp.fee_structure_id = fs.id
                WHERE fp.student_id = ?
                ORDER BY fp.payment_date DESC
            ");
            $stmt->execute([$child_id]);
            $payments = $stmt->fetchAll();

            $total_fees = array_sum(array_column($structure, 'amount'));
            $total_paid = 0;
            foreach ($payments as $p) {
                if ($p['status'] === 'verified')
                    $total_paid += $p['amount_paid'];
            }

            $response = [
                'success' => true,
                'structure' => $structure,
                'payments' => $payments,
                'totals' => [
                    'total' => $total_fees,
                    'paid' => $total_paid,
                    'pending' => max(0, $total_fees - $total_paid)
                ]
            ];
        }

        // --- Submit Payment ---
        // --- inside parent_handler.php ---
        else if ($action === 'submit_payment') {
            $email = $_SESSION['user_email'] ?? '';

            if (empty($email)) {
                // Fallback: Get email from the users table using the user_id
                $stmtEmail = $pdo->prepare("SELECT email FROM users WHERE id = ?");
                $stmtEmail->execute([$user_id]);
                $userRow = $stmtEmail->fetch();
                $email = $userRow['email'] ?? 'parent@school.com'; // Default fallback
            }
            $child_id = (int) ($_POST['child_id'] ?? 0);
            $fee_structure_id = (int) ($_POST['fee_structure_id'] ?? 0);
            $amount = (float) ($_POST['amount'] ?? 0);
            // $email = $_SESSION['user_email']; // Assuming email is in session
            $user_id = $_SESSION['user_id'];

            // 1. Validate Child & Parent Relationship
            $stmt = $pdo->prepare("SELECT full_name FROM students WHERE id = ? AND parent_id = ?");
            $stmt->execute([$child_id, $user_id]);
            $student = $stmt->fetch();

            if (!$student) {
                echo json_encode(['success' => false, 'message' => 'Invalid student selection.']);
                exit;
            }

            // 2. Chapa Configuration
            $secret_key = "CHASECK_TEST-vHiemE6FFDKfRGwc3LTgHTCPsNDQLdC9";
            $tx_ref = "fees_" . uniqid() . "_sid" . $child_id . "_fid" . $fee_structure_id;

            $data = [
                "amount" => $amount,
                "currency" => "ETB",
                "email" => $email,
                "first_name" => $student['full_name'],
                "tx_ref" => $tx_ref,
                "callback_url" => "http://localhost/chapa-project/verify_hook.php",
                "return_url" => "http://localhost/SMS/parent/success.php?ref=" . $tx_ref,
                "customization" => [
                    "title" => "School Fees",
                    "description" => "Fee Payment for " . $student['full_name']
                ]
            ];

            // 3. Initialize Chapa
            $ch = curl_init("https://api.chapa.co/v1/transaction/initialize");
            curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $secret_key", "Content-Type: application/json"]);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $response = curl_exec($ch);
            $result = json_decode($response, true);
            curl_close($ch);

            if (isset($result['status']) && $result['status'] === 'success') {
                echo json_encode([
                    'success' => true,
                    'redirect_url' => $result['data']['checkout_url']
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Chapa Init Failed: ' . json_encode($result['message'])]);
            }
            exit;
        }

        // --- Get Teachers for Child ---
        else if ($action === 'get_child_teachers') {
            $child_id = (int) ($_POST['child_id'] ?? 0);

            // Verify and get child's class
            $stmt = $pdo->prepare("SELECT class_id FROM students WHERE id = ? AND parent_id = ?");
            $stmt->execute([$child_id, $user_id]);
            $child = $stmt->fetch();
            if (!$child) {
                $response['message'] = 'Invalid child selection.';
                echo json_encode($response);
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT DISTINCT t.id, t.full_name, u.id as user_id, s.subject_name
                FROM teacher_subjects ts
                JOIN teachers t ON ts.teacher_id = t.id
                JOIN users u ON t.user_id = u.id
                JOIN subjects s ON ts.subject_id = s.id
                WHERE ts.class_id = ?
            ");
            $stmt->execute([$child['class_id']]);
            $teachers = $stmt->fetchAll();
            $response = ['success' => true, 'teachers' => $teachers];
        }

        // --- Send Message ---
        else if ($action === 'send_message') {
            $receiver_id = (int) ($_POST['receiver_id'] ?? 0);
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');

            if ($receiver_id > 0 && !empty($message)) {
                $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, subject, message) VALUES (?, ?, ?, ?)");
                $stmt->execute([$user_id, $receiver_id, $subject, $message]);
                $response = ['success' => true, 'message' => 'Message sent successfully.'];
            } else {
                $response['message'] = 'Invalid message details.';
            }
        }

        // --- Get Admins (for recipient select) ---
        else if ($action === 'get_admins') {
            $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE role = 'admin'");
            $stmt->execute();
            $admins = $stmt->fetchAll();
            $response = ['success' => true, 'admins' => $admins];
        }

        // --- Get Messages ---
        else if ($action === 'get_messages') {
            $stmt = $pdo->prepare("
                SELECT m.*, u.username as sender_name
                FROM messages m
                JOIN users u ON m.sender_id = u.id
                WHERE m.receiver_id = ?
                ORDER BY m.created_at DESC
                LIMIT 50
            ");
            $stmt->execute([$user_id]);
            $messages = $stmt->fetchAll();
            $response = ['success' => true, 'messages' => $messages];
        }

        // --- Get Notices ---
        else if ($action === 'get_notices') {
            $stmt = $pdo->query("
                SELECT n.*, u.username as published_by_name
                FROM notices n
                JOIN users u ON n.published_by = u.id
                WHERE n.is_active = 1 AND n.target_audience IN ('all', 'parents')
                ORDER BY n.publish_date DESC
                LIMIT 20
            ");
            $notices = $stmt->fetchAll();
            $response = ['success' => true, 'notices' => $notices];
        }

        // --- Change Password ---
        else if ($action === 'change_password') {
            $new_password = $_POST['new_password'] ?? '';
            
            if (strlen($new_password) < 6) {
                $response['message'] = 'Password must be at least 6 characters.';
            } else {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed, $user_id]);
                $response = ['success' => true, 'message' => 'Password changed successfully.'];
            }
        }

    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>