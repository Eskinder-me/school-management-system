<?php
session_start();
// Clear remember_token cookie and unset on server side
if (isset($_COOKIE['remember_token'])) {
	setcookie('remember_token', '', time() - 3600, '/', '', false, true);
	// Optionally clear from DB if session exists
	require_once '../config/db.php';
	if (isset($_SESSION['user_id'])) {
		try {
			$stmt = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = ?");
			$stmt->execute([$_SESSION['user_id']]);
		} catch (Exception $e) {
			// ignore
		}
	}
}

// Destroy session
session_unset();
session_destroy();
header('Location: login.html');
exit;
?>