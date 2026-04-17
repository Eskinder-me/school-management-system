<?php
require_once '../config/db.php';

header('Content-Type: application/json');
$response = ['success' => false, 'message' => 'An error occurred.'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? $_POST['role_select'] ?? '';

    // Validation
    if (empty($full_name) || empty($username) || empty($email) || empty($password) || empty($role)) {
        $response['message'] = 'All fields are required.';
        echo json_encode($response);
        exit;
    }

    if ($password !== $confirm_password) {
        $response['message'] = 'Passwords do not match.';
        echo json_encode($response);
        exit;
    }

    if (strlen($password) < 6) {
        $response['message'] = 'Password must be at least 6 characters.';
        echo json_encode($response);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $response['message'] = 'Invalid email format.';
        echo json_encode($response);
        exit;
    }

    if (!in_array($role, ['student', 'teacher', 'parent'])) {
        $response['message'] = 'Invalid role selected.';
        echo json_encode($response);
        exit;
    }

    try {
        // Check if username or email exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $response['message'] = 'Username or email already exists.';
            echo json_encode($response);
            exit;
        }

        $pdo->beginTransaction();

        // Insert user with pending status
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        // Check if users table has a phone column
        $colCheck = $pdo->query("SHOW COLUMNS FROM users LIKE 'phone'");
        $hasPhone = $colCheck && $colCheck->rowCount() > 0;

        if ($hasPhone) {
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role, status, phone) VALUES (?, ?, ?, ?, 'pending', ?)");
            $stmt->execute([$username, $email, $hashed_password, $role, trim($_POST['phone'] ?? '')]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role, status) VALUES (?, ?, ?, ?, 'pending')");
            $stmt->execute([$username, $email, $hashed_password, $role]);
        }
        $user_id = $pdo->lastInsertId();

        // Role-specific data
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        switch ($role) {
            case 'student':
                $class_id = (int) ($_POST['class_id'] ?? 0) ?: null;
                $dob = $_POST['date_of_birth'] ?? '';
                $gender = $_POST['gender'] ?? null;
                $phone = trim($_POST['phone'] ?? '');

                if (!$class_id || $class_id <= 0) {
                    throw new Exception('Please select a Grade/Class for student registration.');
                }

                // Validate date of birth if provided
                if (!empty($dob) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
                    throw new Exception('Invalid date of birth format.');
                }

                $dob_value = !empty($dob) ? $dob : null;

                $stmt = $pdo->prepare("INSERT INTO students (user_id, full_name, class_id, date_of_birth, gender, phone) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $full_name, $class_id, $dob_value, $gender, $phone]);
                break;

            case 'teacher':
                $qualification = trim($_POST['qualification'] ?? '');
                $gender = $_POST['gender'] ?? null;

                $stmt = $pdo->prepare("INSERT INTO teachers (user_id, full_name, phone, address, qualification, gender) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $full_name, $phone, $address, $qualification, $gender]);
                break;

            case 'parent':
                $occupation = trim($_POST['occupation'] ?? '');
                $relationship = $_POST['relationship'] ?? 'guardian';

                $stmt = $pdo->prepare("INSERT INTO parents (user_id, full_name, phone, address, occupation, relationship) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $full_name, $phone, $address, $occupation, $relationship]);
                break;
        }

        $pdo->commit();

        $response = [
            'success' => true,
            'message' => 'Registration successful! Please wait for admin approval.'
        ];

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $response['message'] = 'Database Error: ' . $e->getMessage();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $response['message'] = $e->getMessage();
    }
}

echo json_encode($response);
?>