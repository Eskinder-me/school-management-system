<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    $response['message'] = 'Unauthorized access.';
    echo json_encode($response);
    exit;
}

$admin_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // --- Fetch Pending Results ---
        if ($action === 'fetch_pending_results') {
            $stmt = $pdo->query("
                SELECT e.id as exam_id, e.exam_name, e.exam_type, e.exam_date, e.total_marks,
                       s.subject_name, c.class_name, c.section,
                       u.username as teacher_name,
                       COUNT(DISTINCT r.student_id) as student_count
                FROM results r
                JOIN exams e ON r.exam_id = e.id
                JOIN subjects s ON e.subject_id = s.id
                JOIN classes c ON e.class_id = c.id
                JOIN users u ON e.created_by = u.id
                WHERE r.status = 'pending'
                GROUP BY e.id
                ORDER BY e.exam_date DESC
            ");
            $results = $stmt->fetchAll();
            $response = ['success' => true, 'results' => $results];
        }

        // --- Approve Results ---
        else if ($action === 'approve_results') {
            $exam_id = (int) ($_POST['exam_id'] ?? 0);
            
            if ($exam_id > 0) {
                // Update results and set approved_date; use transaction for safety
                $stmt = $pdo->prepare("UPDATE results SET status = 'published', approved_by = ?, approved_date = NOW() WHERE exam_id = ? AND status = 'pending'");
                $stmt->execute([$admin_id, $exam_id]);
                $updated = $stmt->rowCount();
                
                if ($stmt->rowCount() > 0) {
                    $response = ['success' => true, 'message' => 'Results approved and published successfully.'];
                } else {
                    $response['message'] = 'No pending results found for this exam.';
                }
            }
        }

        // --- Reject Results ---
        else if ($action === 'reject_results') {
            $exam_id = (int) ($_POST['exam_id'] ?? 0);
            
            if ($exam_id > 0) {
                $stmt = $pdo->prepare("UPDATE results SET status = 'rejected', approved_by = ? WHERE exam_id = ? AND status = 'pending'");
                $stmt->execute([$admin_id, $exam_id]);
                $response = ['success' => true, 'message' => 'Results rejected.'];
            }
        }

        // --- Fetch Approved Results ---
        else if ($action === 'fetch_approved_results') {
            // Check if approved_date column exists in results
            $colCheck = $pdo->query("SHOW COLUMNS FROM results LIKE 'approved_date'");
            $hasApprovedDate = $colCheck->rowCount() > 0;

            if ($hasApprovedDate) {
                $dateExpr = 'MAX(r.approved_date) as approved_date';
                $orderBy = 'approved_date DESC';
            } else {
                // Fallback to created_at when approved_date is not available
                $dateExpr = 'MAX(r.created_at) as approved_date';
                $orderBy = 'approved_date DESC';
            }

            $sql = "
                SELECT e.id as exam_id, e.exam_name, e.exam_type, e.exam_date,
                       s.subject_name, c.class_name, c.section,
                       COUNT(DISTINCT r.student_id) as student_count,
                       " . $dateExpr . "
                FROM results r
                JOIN exams e ON r.exam_id = e.id
                JOIN subjects s ON e.subject_id = s.id
                JOIN classes c ON e.class_id = c.id
                WHERE r.status = 'published'
                GROUP BY e.id
                ORDER BY " . $orderBy . "
                LIMIT 50
            ";

            $stmt = $pdo->query($sql);
            $results = $stmt->fetchAll();
            $response = ['success' => true, 'results' => $results];
        }

        // --- Fetch Pending Attendance ---
        else if ($action === 'fetch_pending_attendance') {
            $date = $_POST['date'] ?? date('Y-m-d');
            
            // Check if approval_status column exists by trying a query
            $stmt_test = $pdo->query("SHOW COLUMNS FROM attendance LIKE 'approval_status'");
            $has_approval_column = $stmt_test->rowCount() > 0;
            
            if ($has_approval_column) {
                // Use approval_status column
                $stmt = $pdo->prepare("
                    SELECT a.date, a.class_id, c.class_name, c.section,
                           u.username as teacher_name,
                           COUNT(CASE WHEN a.status = 'present' OR a.status = 'late' THEN 1 END) as present_count,
                           COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_count,
                           COUNT(*) as total_count
                    FROM attendance a
                    JOIN classes c ON a.class_id = c.id
                    JOIN users u ON a.marked_by = u.id
                    WHERE a.date = ? AND (a.approval_status = 'pending' OR a.approval_status IS NULL)
                    GROUP BY a.date, a.class_id, a.marked_by
                    ORDER BY a.date DESC
                ");
            } else {
                // Fallback: show all attendance for the date (backward compatibility)
                $stmt = $pdo->prepare("
                    SELECT a.date, a.class_id, c.class_name, c.section,
                           u.username as teacher_name,
                           COUNT(CASE WHEN a.status = 'present' OR a.status = 'late' THEN 1 END) as present_count,
                           COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_count,
                           COUNT(*) as total_count
                    FROM attendance a
                    JOIN classes c ON a.class_id = c.id
                    JOIN users u ON a.marked_by = u.id
                    WHERE a.date = ?
                    GROUP BY a.date, a.class_id, a.marked_by
                    ORDER BY a.date DESC
                ");
            }
            $stmt->execute([$date]);
            $attendance = $stmt->fetchAll();
            $response = ['success' => true, 'attendance' => $attendance];
        }

        // --- Approve Attendance ---
        else if ($action === 'approve_attendance') {
            $date = $_POST['date'] ?? '';
            $class_id = (int) ($_POST['class_id'] ?? 0);
            
            if ($date && $class_id > 0) {
                // Check if approval_status column exists
                $stmt_test = $pdo->query("SHOW COLUMNS FROM attendance LIKE 'approval_status'");
                $has_approval_column = $stmt_test->rowCount() > 0;
                
                if ($has_approval_column) {
                    $stmt = $pdo->prepare("UPDATE attendance SET approval_status = 'approved', approved_by = ?, approved_at = NOW() WHERE date = ? AND class_id = ? AND (approval_status = 'pending' OR approval_status IS NULL)");
                    $stmt->execute([$admin_id, $date, $class_id]);
                    if ($stmt->rowCount() > 0) {
                        $response = ['success' => true, 'message' => 'Attendance approved and visible to students/parents.'];
                    } else {
                        $response['message'] = 'No pending attendance found to approve.';
                    }
                } else {
                    // Without approval column, attendance is always visible
                    $response = ['success' => true, 'message' => 'Attendance is visible (approval column not available).'];
                }
            }
        }

        // --- View Result Details ---
        else if ($action === 'view_result_details') {
            $exam_id = (int) ($_POST['exam_id'] ?? 0);
            
            if ($exam_id > 0) {
                $stmt = $pdo->prepare("
                    SELECT r.*, s.full_name as student_name, s.roll_number, e.exam_name, e.total_marks
                    FROM results r
                    JOIN students s ON r.student_id = s.id
                    JOIN exams e ON r.exam_id = e.id
                    WHERE r.exam_id = ?
                    ORDER BY s.roll_number
                ");
                $stmt->execute([$exam_id]);
                $details = $stmt->fetchAll();
                $response = ['success' => true, 'details' => $details];
            }
        }

    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>

