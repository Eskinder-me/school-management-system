<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

// Check if teacher is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    $response['message'] = 'Unauthorized access.';
    echo json_encode($response);
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // Get teacher ID from user_id
        $stmt = $pdo->prepare("SELECT id FROM teachers WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $teacher = $stmt->fetch();
        $teacher_id = $teacher ? $teacher['id'] : 0;

        // --- Get Teacher Profile ---
        if ($action === 'get_profile') {
            $stmt = $pdo->prepare("
                SELECT t.*, u.username, u.email 
                FROM teachers t 
                JOIN users u ON t.user_id = u.id 
                WHERE t.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $profile = $stmt->fetch();
            $response = ['success' => true, 'profile' => $profile];
        }

        // --- Update Teacher Profile ---
        else if ($action === 'update_profile') {
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $qualification = trim($_POST['qualification'] ?? '');

            $stmt = $pdo->prepare("UPDATE teachers SET full_name = ?, phone = ?, address = ?, qualification = ? WHERE user_id = ?");
            $stmt->execute([$full_name, $phone, $address, $qualification, $user_id]);
            $response = ['success' => true, 'message' => 'Profile updated.'];
        }

        // --- Get Assigned Classes ---
        else if ($action === 'get_my_classes') {
            $stmt = $pdo->prepare("
                SELECT DISTINCT c.id, c.class_name, c.section,
                       (SELECT COUNT(*) FROM students WHERE class_id = c.id) as student_count
                FROM teacher_subjects ts
                JOIN classes c ON ts.class_id = c.id
                WHERE ts.teacher_id = ?
                ORDER BY c.class_name, c.section
            ");
            $stmt->execute([$teacher_id]);
            $classes = $stmt->fetchAll();
            $response = ['success' => true, 'classes' => $classes];
        }

        // --- Get Students by Class ---
        else if ($action === 'get_class_students') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT s.id, s.full_name, s.roll_number, s.phone, u.email
                FROM students s
                JOIN users u ON s.user_id = u.id
                WHERE s.class_id = ?
                ORDER BY s.roll_number, s.full_name
            ");
            $stmt->execute([$class_id]);
            $students = $stmt->fetchAll();
            $response = ['success' => true, 'students' => $students];
        }

        // --- Save Attendance ---
        else if ($action === 'save_attendance') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $date = $_POST['date'] ?? date('Y-m-d');
            $attendance_data = json_decode($_POST['attendance'] ?? '[]', true);

            if ($class_id > 0 && !empty($attendance_data)) {
                $pdo->beginTransaction();
                
                foreach ($attendance_data as $record) {
                    $student_id = (int) $record['student_id'];
                    $status = $record['status'];

                    // Check if approval_status column exists
                    $stmt_test = $pdo->query("SHOW COLUMNS FROM attendance LIKE 'approval_status'");
                    $has_approval_column = $stmt_test->rowCount() > 0;
                    
                    if ($has_approval_column) {
                        $stmt = $pdo->prepare("
                            INSERT INTO attendance (student_id, class_id, date, status, marked_by, approval_status)
                            VALUES (?, ?, ?, ?, ?, 'pending')
                            ON DUPLICATE KEY UPDATE status = ?, marked_by = ?, approval_status = 'pending'
                        ");
                        $stmt->execute([$student_id, $class_id, $date, $status, $user_id, $status, $user_id]);
                    } else {
                        // Fallback if approval_status column doesn't exist
                        $stmt = $pdo->prepare("
                            INSERT INTO attendance (student_id, class_id, date, status, marked_by)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE status = ?, marked_by = ?
                        ");
                        $stmt->execute([$student_id, $class_id, $date, $status, $user_id, $status, $user_id]);
                    }
                }
                
                $pdo->commit();
                $response = ['success' => true, 'message' => 'Attendance submitted for admin approval.'];
            } else {
                $response['message'] = 'Invalid attendance data.';
            }
        }

        // --- Get Attendance for Class/Date ---
        else if ($action === 'get_attendance') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $date = $_POST['date'] ?? date('Y-m-d');

            $stmt = $pdo->prepare("
                SELECT a.*, s.full_name, s.roll_number
                FROM attendance a
                JOIN students s ON a.student_id = s.id
                WHERE a.class_id = ? AND a.date = ?
            ");
            $stmt->execute([$class_id, $date]);
            $attendance = $stmt->fetchAll();
            $response = ['success' => true, 'attendance' => $attendance];
        }

        // --- Get My Subjects ---
        else if ($action === 'get_my_subjects') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $sql = "
                SELECT DISTINCT s.id, s.subject_name, s.subject_code, c.class_name, c.section, c.id as class_id
                FROM teacher_subjects ts
                JOIN subjects s ON ts.subject_id = s.id
                JOIN classes c ON ts.class_id = c.id
                WHERE ts.teacher_id = ?
            ";
            $params = [$teacher_id];
            
            if ($class_id > 0) {
                $sql .= " AND ts.class_id = ?";
                $params[] = $class_id;
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $subjects = $stmt->fetchAll();
            $response = ['success' => true, 'subjects' => $subjects];
        }

        // --- Create Exam ---
        else if ($action === 'create_exam') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $subject_id = (int) ($_POST['subject_id'] ?? 0);
            $exam_name = trim($_POST['exam_name'] ?? '');
            $exam_type = $_POST['exam_type'] ?? 'midterm';
            $exam_date = $_POST['exam_date'] ?? date('Y-m-d');
            $total_marks = (float) ($_POST['total_marks'] ?? 100);

            if ($class_id > 0 && $subject_id > 0 && !empty($exam_name)) {
                $stmt = $pdo->prepare("
                    INSERT INTO exams (exam_name, exam_type, class_id, subject_id, exam_date, total_marks, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$exam_name, $exam_type, $class_id, $subject_id, $exam_date, $total_marks, $user_id]);
                $response = ['success' => true, 'message' => 'Exam created successfully.', 'exam_id' => $pdo->lastInsertId()];
            } else {
                $response['message'] = 'All fields are required.';
            }
        }

        // --- Get My Exams ---
        else if ($action === 'get_my_exams') {
            $stmt = $pdo->prepare("
                SELECT e.*, s.subject_name, c.class_name, c.section
                FROM exams e
                JOIN subjects s ON e.subject_id = s.id
                JOIN classes c ON e.class_id = c.id
                WHERE e.created_by = ?
                ORDER BY e.exam_date DESC
            ");
            $stmt->execute([$user_id]);
            $exams = $stmt->fetchAll();
            $response = ['success' => true, 'exams' => $exams];
        }

        // --- Submit Marks ---
        else if ($action === 'submit_marks') {
            $exam_id = (int) ($_POST['exam_id'] ?? 0);
            $marks_data = json_decode($_POST['marks'] ?? '[]', true);

            if ($exam_id > 0 && !empty($marks_data)) {
                $pdo->beginTransaction();
                
                foreach ($marks_data as $record) {
                    $student_id = (int) $record['student_id'];
                    $marks = (float) $record['marks'];
                    $grade = $record['grade'] ?? '';

                    $stmt = $pdo->prepare("
                        INSERT INTO results (exam_id, student_id, marks_obtained, grade, entered_by, status)
                        VALUES (?, ?, ?, ?, ?, 'pending')
                        ON DUPLICATE KEY UPDATE marks_obtained = ?, grade = ?, entered_by = ?, status = 'pending'
                    ");
                    $stmt->execute([$exam_id, $student_id, $marks, $grade, $user_id, $marks, $grade, $user_id]);
                }
                
                $pdo->commit();
                $response = ['success' => true, 'message' => 'Marks submitted for approval.'];
            } else {
                $response['message'] = 'Invalid marks data.';
            }
        }

        // --- Get My Timetable ---
        else if ($action === 'get_timetable') {
            $stmt = $pdo->prepare("
                SELECT t.*, s.subject_name, c.class_name, c.section
                FROM timetable t
                JOIN subjects s ON t.subject_id = s.id
                JOIN classes c ON t.class_id = c.id
                WHERE t.teacher_id = ?
                ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time
            ");
            $stmt->execute([$teacher_id]);
            $timetable = $stmt->fetchAll();
            $response = ['success' => true, 'timetable' => $timetable];
        }

        // --- Get Notices ---
        else if ($action === 'get_notices') {
            $stmt = $pdo->query("
                SELECT n.*, u.username as published_by_name
                FROM notices n
                JOIN users u ON n.published_by = u.id
                WHERE n.is_active = 1 AND (n.target_audience IN ('all', 'teachers'))
                ORDER BY n.publish_date DESC
                LIMIT 20
            ");
            $notices = $stmt->fetchAll();
            $response = ['success' => true, 'notices' => $notices];
        }

        // --- Get Dashboard Stats ---
        else if ($action === 'get_stats') {
            $stats = [];
            
            // Assigned classes count
            $stmt = $pdo->prepare("SELECT COUNT(DISTINCT class_id) as count FROM teacher_subjects WHERE teacher_id = ?");
            $stmt->execute([$teacher_id]);
            $stats['classes'] = $stmt->fetch()['count'];
            
            // Total students in assigned classes
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT s.id) as count 
                FROM students s
                JOIN teacher_subjects ts ON s.class_id = ts.class_id
                WHERE ts.teacher_id = ?
            ");
            $stmt->execute([$teacher_id]);
            $stats['students'] = $stmt->fetch()['count'];
            
            // Pending results
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count FROM results r
                JOIN exams e ON r.exam_id = e.id
                WHERE e.created_by = ? AND r.status = 'pending'
            ");
            $stmt->execute([$user_id]);
            $stats['pending_results'] = $stmt->fetch()['count'];
            
            // Today's classes
            $today = date('l'); // Day name
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM timetable WHERE teacher_id = ? AND day_of_week = ?");
            $stmt->execute([$teacher_id, $today]);
            $stats['today_classes'] = $stmt->fetch()['count'];
            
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

