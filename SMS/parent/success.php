<?php
// 1. Enable Error Reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 2. Database Connection (Ensure these match your school_sms_db)
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "school_sms_db";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$tx_ref = $_GET['ref'] ?? null;
$message = "";
$is_success = false;

if ($tx_ref) {
    // 3. Verify with Chapa API
    $secret_key = "CHASECK_TEST-vHiemE6FFDKfRGwc3LTgHTCPsNDQLdC9"; // REPLACE WITH YOUR ACTUAL KEY

    $url = "https://api.chapa.co/v1/transaction/verify/" . $tx_ref;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $secret_key"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (isset($res['status']) && $res['status'] == 'success') {
        // 4. Extract Student ID and Fee ID from the reference string
        // Format: fees_uniqueID_sid3_fid0
        preg_match('/_sid(\d+)_fid(\d+)/', $tx_ref, $matches);

        $student_id = $matches[1] ?? 0;
        $fee_id = $matches[2] ?? 0;
        $amount = $res['data']['amount'];

        // 5. Update your fee_payments table
        // We set status to 'pending' so Admin can verify it later
        $stmt = $conn->prepare("INSERT INTO fee_payments (student_id, fee_structure_id, amount_paid, payment_date, payment_method, transaction_id, status) VALUES (?, ?, ?, CURDATE(), 'online', ?, 'pending') ON DUPLICATE KEY UPDATE status=status");

        $stmt->bind_param("iids", $student_id, $fee_id, $amount, $tx_ref);

        if ($stmt->execute()) {
            $is_success = true;
            $message = "Payment of ETB " . number_format($amount, 2) . " received successfully!";
        } else {
            $message = "Error updating database: " . $conn->error;
        }
    } else {
        $message = "Transaction verification failed: " . ($res['message'] ?? 'Unknown Error');
    }
} else {
    $message = "No transaction reference found.";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Status</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background-color: #f4f7f6;
        display: flex;
        align-items: center;
        justify-content: center;
        height: 100vh;
        margin: 0;
    }

    .card {
        background: white;
        padding: 40px;
        border-radius: 15px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        text-align: center;
        max-width: 450px;
        width: 90%;
    }

    .icon {
        font-size: 60px;
        margin-bottom: 20px;
    }

    .success-icon {
        color: #28a745;
    }

    .error-icon {
        color: #dc3545;
    }

    h2 {
        margin-bottom: 10px;
        color: #333;
    }

    p {
        color: #666;
        margin-bottom: 30px;
        line-height: 1.5;
    }

    .btn {
        background-color: #00adb5;
        color: white;
        padding: 12px 25px;
        text-decoration: none;
        border-radius: 8px;
        font-weight: bold;
        transition: background 0.3s;
    }

    .btn:hover {
        background-color: #008c92;
    }
    </style>
</head>

<body>

    <div class="card">
        <?php if ($is_success): ?>
        <div class="icon success-icon"><i class="fas fa-check-circle"></i></div>
        <h2>Payment Successful!</h2>
        <p><?php echo $message; ?><br><small>Ref: <?php echo htmlspecialchars($tx_ref); ?></small></p>
        <p>Your payment has been logged and is <strong>awaiting admin verification</strong>. You can view this in your
            payment history.</p>
        <?php else: ?>
        <div class="icon error-icon"><i class="fas fa-times-circle"></i></div>
        <h2>Payment Failed</h2>
        <p><?php echo $message; ?></p>
        <?php endif; ?>

        <a href="dashboard.html" class="btn">Go to Parent Dashboard</a>
    </div>

</body>

</html>