<?php
header('Content-Type: application/json');
require_once '../config/db.php';

$response = ['success' => false, 'message' => 'Invalid action.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        // --- Fetch Fee Structure ---
        if ($action === 'fetch_fee_structure') {
            $stmt = $pdo->query("
                SELECT fs.*, c.class_name, c.section 
                FROM fee_structure fs 
                JOIN classes c ON fs.class_id = c.id 
                ORDER BY c.class_name, fs.fee_type
            ");
            $fees = $stmt->fetchAll();
            $response = ['success' => true, 'fees' => $fees];
        }

        // --- Add/Update Fee Structure ---
        else if ($action === 'set_fee') {
            $class_id = (int) ($_POST['class_id'] ?? 0);
            $fee_type = trim($_POST['fee_type'] ?? 'tuition');
            $amount = (float) ($_POST['amount'] ?? 0);
            $description = trim($_POST['description'] ?? '');

            if ($class_id > 0 && $amount > 0) {
                $stmt = $pdo->prepare("
                    INSERT INTO fee_structure (class_id, fee_type, amount, description) 
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE amount = ?, description = ?
                ");
                $stmt->execute([$class_id, $fee_type, $amount, $description, $amount, $description]);
                $response = ['success' => true, 'message' => 'Fee structure updated.'];
            } else {
                $response['message'] = 'Class and amount are required.';
            }
        }

        // --- Fetch Pending Payments ---
        // --- Fetch Pending Payments (Modified for safety) ---
        else if ($action === 'fetch_pending_payments') {
            $stmt = $pdo->query("
        SELECT fp.*, s.full_name as student_name, fs.fee_type, fs.amount as total_amount,
               c.class_name, c.section
        FROM fee_payments fp
        LEFT JOIN students s ON fp.student_id = s.id
        LEFT JOIN fee_structure fs ON fp.fee_structure_id = fs.id
        LEFT JOIN classes c ON fs.class_id = c.id
        WHERE fp.status = 'pending'
        ORDER BY fp.created_at DESC
    ");
            $payments = $stmt->fetchAll();
            echo json_encode(['success' => true, 'payments' => $payments]);
            exit;
        }

        // --- Fetch All Payments ---
        else if ($action === 'fetch_all_payments') {
            $stmt = $pdo->query("
                SELECT fp.*, s.full_name as student_name, fs.fee_type, fs.amount as total_amount,
                       c.class_name, c.section
                FROM fee_payments fp
                JOIN students s ON fp.student_id = s.id
                JOIN fee_structure fs ON fp.fee_structure_id = fs.id
                JOIN classes c ON fs.class_id = c.id
                ORDER BY fp.created_at DESC
                LIMIT 100
            ");
            $payments = $stmt->fetchAll();
            $response = ['success' => true, 'payments' => $payments];
        }

        // --- Verify Payment ---
        else if ($action === 'verify_payment') {
            $payment_id = (int) ($_POST['payment_id'] ?? 0);
            $status = $_POST['status'] ?? 'verified';
            $verified_by = (int) ($_SESSION['user_id'] ?? 1);

            if ($payment_id > 0) {
                $stmt = $pdo->prepare("UPDATE fee_payments SET status = ?, verified_by = ? WHERE id = ?");
                $stmt->execute([$status, $verified_by, $payment_id]);
                $response = ['success' => true, 'message' => 'Payment ' . $status . '.'];
            }
        }

        // --- Get Financial Stats ---
        else if ($action === 'get_finance_stats') {
            $stats = [];

            // Total revenue (verified payments)
            $stmt = $pdo->query("SELECT COALESCE(SUM(amount_paid), 0) as total FROM fee_payments WHERE status = 'verified'");
            $stats['total_revenue'] = $stmt->fetch()['total'];

            // Pending fees amount
            $stmt = $pdo->query("SELECT COALESCE(SUM(amount_paid), 0) as total FROM fee_payments WHERE status = 'pending'");
            $stats['pending_fees'] = $stmt->fetch()['total'];

            // Pending payment count
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM fee_payments WHERE status = 'pending'");
            $stats['pending_count'] = $stmt->fetch()['count'];

            $response = ['success' => true, 'stats' => $stats];
        }

        // --- Fetch All Payments ---
        else if ($action === 'fetch_all_payments') {
            $stmt = $pdo->query("
                SELECT fp.*, s.full_name as student_name, fs.fee_type,
                       c.class_name, c.section
                FROM fee_payments fp
                JOIN students s ON fp.student_id = s.id
                JOIN fee_structure fs ON fp.fee_structure_id = fs.id
                JOIN classes c ON fs.class_id = c.id
                ORDER BY fp.created_at DESC
            ");
            $payments = $stmt->fetchAll();
            $response = ['success' => true, 'payments' => $payments];
        }

    } catch (PDOException $e) {
        $response['message'] = 'Database Error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>