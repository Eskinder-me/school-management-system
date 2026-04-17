<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

// Check if student is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    $response['message'] = 'Unauthorized access.';
    echo json_encode($response);
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // Get student info
        $stmt = $pdo->prepare("SELECT s.*, c.class_name, c.section FROM students s LEFT JOIN classes c ON s.class_id = c.id WHERE s.user_id = ?");
        $stmt->execute([$user_id]);
        $student = $stmt->fetch();
        $student_id = $student ? $student['id'] : 0;
        $class_id = $student ? $student['class_id'] : 0;

        // --- Get Profile ---
        if ($action === 'get_profile') {
            $stmt = $pdo->prepare("
                SELECT s.*, u.username, u.email, c.class_name, c.section
                FROM students s
                JOIN users u ON s.user_id = u.id
                LEFT JOIN classes c ON s.class_id = c.id
                WHERE s.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $profile = $stmt->fetch();
            $response = ['success' => true, 'profile' => $profile];
        }

        // --- Get Dashboard Stats ---
        else if ($action === 'get_stats') {
            $stats = [];
            
            // Attendance rate
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present
                FROM attendance WHERE student_id = ?
            ");
            $stmt->execute([$student_id]);
            $att = $stmt->fetch();
            $stats['attendance'] = $att['total'] > 0 ? round(($att['present'] / $att['total']) * 100) : 0;
            
            // Average grade
            $stmt = $pdo->prepare("
                SELECT AVG((marks_obtained / e.total_marks) * 100) as avg_percentage
                FROM results r
                JOIN exams e ON r.exam_id = e.id
                WHERE r.student_id = ? AND r.status = 'published'
            ");
            $stmt->execute([$student_id]);
            $result = $stmt->fetch();
            $avg = $result['avg_percentage'];
            if ($avg >= 90) $stats['avg_grade'] = 'A+';
            else if ($avg >= 80) $stats['avg_grade'] = 'A';
            else if ($avg >= 70) $stats['avg_grade'] = 'B+';
            else if ($avg >= 60) $stats['avg_grade'] = 'B';
            else if ($avg >= 50) $stats['avg_grade'] = 'C';
            else if ($avg >= 40) $stats['avg_grade'] = 'D';
            else if ($avg) $stats['avg_grade'] = 'F';
            else $stats['avg_grade'] = '-';
            
            // Pending fees
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(fs.amount), 0) - COALESCE(
                    (SELECT SUM(amount_paid) FROM fee_payments WHERE student_id = ? AND status = 'verified'), 0
                ) as pending
                FROM fee_structure fs WHERE fs.class_id = ?
            ");
            $stmt->execute([$student_id, $class_id]);
            $stats['pending_fees'] = max(0, $stmt->fetch()['pending']);
            
            // Subjects count
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM subjects WHERE class_id = ?");
            $stmt->execute([$class_id]);
            $stats['subjects'] = $stmt->fetch()['count'];
            
            $response = ['success' => true, 'stats' => $stats];
        }

        // --- Get Results ---
        else if ($action === 'get_results') {
            $subject_id = (int) ($_POST['subject_id'] ?? 0);
            
            $sql = "
                SELECT r.*, e.exam_name, e.exam_type, e.exam_date, e.total_marks, s.subject_name
                FROM results r
                JOIN exams e ON r.exam_id = e.id
                JOIN subjects s ON e.subject_id = s.id
                WHERE r.student_id = ? AND r.status = 'published'
            ";
            $params = [$student_id];
            
            if ($subject_id > 0) {
                $sql .= " AND e.subject_id = ?";
                $params[] = $subject_id;
            }
            
            $sql .= " ORDER BY e.exam_date DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $results = $stmt->fetchAll();
            $response = ['success' => true, 'results' => $results];
        }

        // --- Get Subjects for Filter ---
        else if ($action === 'get_subjects') {
            $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE class_id = ? ORDER BY subject_name");
            $stmt->execute([$class_id]);
            $subjects = $stmt->fetchAll();
            $response = ['success' => true, 'subjects' => $subjects];
        }

        // --- Get Attendance (Only Approved) ---
        else if ($action === 'get_attendance') {
            $month = (int) ($_POST['month'] ?? date('n'));
            $year = (int) ($_POST['year'] ?? date('Y'));
            
            // Check if approval_status column exists
            try {
                $stmt = $pdo->prepare("
                    SELECT * FROM attendance 
                    WHERE student_id = ? AND MONTH(date) = ? AND YEAR(date) = ?
                    AND (approval_status = 'approved' OR approval_status IS NULL)
                    ORDER BY date DESC
                ");
                $stmt->execute([$student_id, $month, $year]);
            } catch (PDOException $e) {
                // Fallback if approval_status doesn't exist
                $stmt = $pdo->prepare("
                    SELECT * FROM attendance 
                    WHERE student_id = ? AND MONTH(date) = ? AND YEAR(date) = ?
                    ORDER BY date DESC
                ");
                $stmt->execute([$student_id, $month, $year]);
            }
            $attendance = $stmt->fetchAll();
            
            // Calculate stats
            $total = count($attendance);
            $present = 0;
            $absent = 0;
            foreach ($attendance as $a) {
                if ($a['status'] === 'present' || $a['status'] === 'late') $present++;
                else $absent++;
            }
            
            $response = [
                'success' => true,
                'attendance' => $attendance,
                'stats' => [
                    'total' => $total,
                    'present' => $present,
                    'absent' => $absent,
                    'rate' => $total > 0 ? round(($present / $total) * 100) : 0
                ]
            ];
        }

        // --- Get Timetable ---
        else if ($action === 'get_timetable') {
            $stmt = $pdo->prepare("
                SELECT t.*, s.subject_name, te.full_name as teacher_name
                FROM timetable t
                JOIN subjects s ON t.subject_id = s.id
                JOIN teachers te ON t.teacher_id = te.id
                WHERE t.class_id = ?
                ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time
            ");
            $stmt->execute([$class_id]);
            $timetable = $stmt->fetchAll();
            $response = ['success' => true, 'timetable' => $timetable];
        }

        // --- Get Fees ---
        else if ($action === 'get_fees') {
            // Fee structure
            $stmt = $pdo->prepare("SELECT * FROM fee_structure WHERE class_id = ?");
            $stmt->execute([$class_id]);
            $structure = $stmt->fetchAll();
            
            // Payments
            $stmt = $pdo->prepare("
                SELECT fp.*, fs.fee_type, fs.amount as total_amount
                FROM fee_payments fp
                JOIN fee_structure fs ON fp.fee_structure_id = fs.id
                WHERE fp.student_id = ?
                ORDER BY fp.payment_date DESC
            ");
            $stmt->execute([$student_id]);
            $payments = $stmt->fetchAll();
            
            // Calculate totals
            $total_fees = array_sum(array_column($structure, 'amount'));
            $total_paid = 0;
            foreach ($payments as $p) {
                if ($p['status'] === 'verified') $total_paid += $p['amount_paid'];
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

        // --- Get Notices ---
        else if ($action === 'get_notices') {
            $stmt = $pdo->prepare("
                SELECT n.*, u.username as published_by_name
                FROM notices n
                JOIN users u ON n.published_by = u.id
                WHERE n.is_active = 1 
                AND (n.target_audience IN ('all', 'students') OR (n.target_audience = 'specific_class' AND n.target_class_id = ?))
                ORDER BY n.publish_date DESC
                LIMIT 20
            ");
            $stmt->execute([$class_id]);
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

