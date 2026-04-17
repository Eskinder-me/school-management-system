<?php
// FILE: api/verify_payment.php
require_once '../config/db.php';

$tx_ref = $_GET['trx_id'] ?? ''; // Chapa usually appends this or you get it from your return_url logic

if ($tx_ref) {
    $ch = curl_init("https://api.chapa.co/v1/transaction/verify/" . $tx_ref);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . CHAPA_SECRET_KEY
    ]);

    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if ($res['status'] === 'success') {
        // Update DB to 'approved' or 'paid'
        $stmt = $pdo->prepare("UPDATE fee_payments SET status = 'paid' WHERE transaction_id = ?");
        $stmt->execute([$tx_ref]);
        echo "Payment Verified Successfully!";
    }
}
?>