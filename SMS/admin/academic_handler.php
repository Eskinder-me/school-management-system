<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // --- Fetch All Classes ---
        if ($action === 'fetch_classes') {
            $stmt = $pdo->query("
                SELECT c.id, c.class_name, c.section, c.academic_year,
                       COUNT(DISTINCT s.id) as subject_count,
                       COUNT(DISTINCT st.id) as student_count
                FROM classes c
                LEFT JOIN subjects s ON c.id = s.class_id
                LEFT JOIN students st ON c.id = st.class_id
                GROUP BY c.id
                ORDER BY c.class_name, c.section
            ");
            $classes = $stmt->fetchAll();
            $response = ['success' => true, 'classes' => $classes];
        }

        // --- Add Class ---
        else if ($action === 'add_class') {
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');

            if (empty($class_name) || empty($section)) {
                $response['message'] = 'Class name and section are required.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO classes (class_name, section) VALUES (?, ?)");
                $stmt->execute([$class_name, $section]);
                $response = ['success' => true, 'message' => 'Class added successfully.'];
            }
        }

        // --- Delete Class ---
        else if ($action === 'delete_class') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            if ($class_id > 0) {
                $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
                $stmt->execute([$class_id]);
                $response = ['success' => true, 'message' => 'Class deleted.'];
            }
        }

        // --- Fetch Subjects ---
        else if ($action === 'fetch_subjects') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $sql = "SELECT s.*, c.class_name, c.section 
                    FROM subjects s 
                    JOIN classes c ON s.class_id = c.id";
            if ($class_id > 0) {
                $sql .= " WHERE s.class_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$class_id]);
            } else {
                $stmt = $pdo->query($sql . " ORDER BY c.class_name, s.subject_name");
            }
            $subjects = $stmt->fetchAll();
            $response = ['success' => true, 'subjects' => $subjects];
        }

        // --- Add Subject ---
        else if ($action === 'add_subject') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $subject_name = trim($_POST['subject_name'] ?? '');
            $subject_code = trim($_POST['subject_code'] ?? '');

            if ($class_id > 0 && !empty($subject_name)) {
                $stmt = $pdo->prepare("INSERT INTO subjects (class_id, subject_name, subject_code) VALUES (?, ?, ?)");
                $stmt->execute([$class_id, $subject_name, $subject_code]);
                $response = ['success' => true, 'message' => 'Subject added successfully.'];
            } else {
                $response['message'] = 'Class and subject name are required.';
            }
        }

        // --- Delete Subject ---
        else if ($action === 'delete_subject') {
            $subject_id = (int) ($_POST['subject_id'] ?? 0);
            if ($subject_id > 0) {
                $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
                $stmt->execute([$subject_id]);
                $response = ['success' => true, 'message' => 'Subject deleted.'];
            }
        }

        // --- Assign Teacher to Subject ---
        else if ($action === 'assign_teacher') {
            $teacher_id = (int) ($_POST['teacher_id'] ?? 0);
            $subject_id = (int) ($_POST['subject_id'] ?? 0);
            $class_id = (int) ($_POST['class_id'] ?? 0);

            if ($teacher_id > 0 && $subject_id > 0 && $class_id > 0) {
                $stmt = $pdo->prepare("INSERT INTO teacher_subjects (teacher_id, subject_id, class_id) VALUES (?, ?, ?) 
                                       ON DUPLICATE KEY UPDATE teacher_id = ?");
                $stmt->execute([$teacher_id, $subject_id, $class_id, $teacher_id]);
                $response = ['success' => true, 'message' => 'Teacher assigned successfully.'];
            }
        }

        // --- Fetch Teachers for dropdown ---
        else if ($action === 'fetch_teachers') {
            $stmt = $pdo->query("SELECT t.id, t.full_name, u.username 
                                 FROM teachers t 
                                 JOIN users u ON t.user_id = u.id 
                                 ORDER BY t.full_name");
            $teachers = $stmt->fetchAll();
            $response = ['success' => true, 'teachers' => $teachers];
        }

        // --- Fetch Students ---
        else if ($action === 'fetch_students') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $sql = "SELECT s.*, u.username, u.email, c.class_name, c.section 
                    FROM students s 
                    JOIN users u ON s.user_id = u.id 
                    LEFT JOIN classes c ON s.class_id = c.id";
            if ($class_id > 0) {
                $sql .= " WHERE s.class_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$class_id]);
            } else {
                $stmt = $pdo->query($sql . " ORDER BY c.class_name, s.full_name");
            }
            $students = $stmt->fetchAll();
            $response = ['success' => true, 'students' => $students];
        }

        // --- Assign Student to Class ---
        else if ($action === 'assign_student_class') {
            $student_id = (int) ($_POST['student_id'] ?? 0);
            $class_id = (int) ($_POST['class_id'] ?? 0);

            if ($student_id > 0 && $class_id > 0) {
                $stmt = $pdo->prepare("UPDATE students SET class_id = ? WHERE id = ?");
                $stmt->execute([$class_id, $student_id]);
                $response = ['success' => true, 'message' => 'Student assigned to class.'];
            }
        }

        // --- Fetch Teacher-Subject Assignments ---
        else if ($action === 'fetch_teacher_assignments') {
            $stmt = $pdo->query("
                SELECT ts.*, t.full_name as teacher_name, s.subject_name, c.class_name, c.section
                FROM teacher_subjects ts
                JOIN teachers t ON ts.teacher_id = t.id
                JOIN subjects s ON ts.subject_id = s.id
                JOIN classes c ON ts.class_id = c.id
                ORDER BY c.class_name, s.subject_name
            ");
            $assignments = $stmt->fetchAll();
            $response = ['success' => true, 'assignments' => $assignments];
        }

        // --- Remove Teacher Assignment ---
        else if ($action === 'remove_teacher_assignment') {
            $assignment_id = (int) ($_POST['assignment_id'] ?? 0);
            if ($assignment_id > 0) {
                $stmt = $pdo->prepare("DELETE FROM teacher_subjects WHERE id = ?");
                $stmt->execute([$assignment_id]);
                $response = ['success' => true, 'message' => 'Assignment removed.'];
            }
        }

        // --- Add Timetable Entry ---
        else if ($action === 'add_timetable') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $subject_id = (int) ($_POST['subject_id'] ?? 0);
            $teacher_id = (int) ($_POST['teacher_id'] ?? 0);
            $day_of_week = $_POST['day_of_week'] ?? '';
            $start_time = $_POST['start_time'] ?? '';
            $end_time = $_POST['end_time'] ?? '';
            $room_number = trim($_POST['room_number'] ?? '');

            if ($class_id > 0 && $subject_id > 0 && $teacher_id > 0 && $day_of_week && $start_time && $end_time) {
                $stmt = $pdo->prepare("INSERT INTO timetable (class_id, subject_id, teacher_id, day_of_week, start_time, end_time, room_number) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$class_id, $subject_id, $teacher_id, $day_of_week, $start_time, $end_time, $room_number]);
                $response = ['success' => true, 'message' => 'Timetable entry added successfully.'];
            } else {
                $response['message'] = 'All required fields must be filled.';
            }
        }

        // --- Fetch Timetable ---
        else if ($action === 'fetch_timetable') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            
            $sql = "SELECT t.*, c.class_name, c.section, s.subject_name, te.full_name as teacher_name
                    FROM timetable t
                    JOIN classes c ON t.class_id = c.id
                    JOIN subjects s ON t.subject_id = s.id
                    JOIN teachers te ON t.teacher_id = te.id";
            
            if ($class_id > 0) {
                $sql .= " WHERE t.class_id = ?";
                $stmt = $pdo->prepare($sql . " ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time");
                $stmt->execute([$class_id]);
            } else {
                $stmt = $pdo->query($sql . " ORDER BY c.class_name, FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time");
            }
            $timetable = $stmt->fetchAll();
            $response = ['success' => true, 'timetable' => $timetable];
        }

        // --- Delete Timetable Entry ---
        else if ($action === 'delete_timetable') {
            $timetable_id = (int) ($_POST['timetable_id'] ?? 0);
            if ($timetable_id > 0) {
                $stmt = $pdo->prepare("DELETE FROM timetable WHERE id = ?");
                $stmt->execute([$timetable_id]);
                $response = ['success' => true, 'message' => 'Timetable entry deleted.'];
            }
        }

        // --- Fetch Subjects by Class (for dropdowns) ---
        else if ($action === 'fetch_subjects_by_class') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            if ($class_id > 0) {
                $stmt = $pdo->prepare("SELECT id, subject_name, subject_code FROM subjects WHERE class_id = ? ORDER BY subject_name");
                $stmt->execute([$class_id]);
                $subjects = $stmt->fetchAll();
                $response = ['success' => true, 'subjects' => $subjects];
            }
        }

    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>