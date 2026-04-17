<?php
require_once '../config/db.php';

function renderForm($message = '') {
    $msgHtml = $message ? "<p style='color:green'>".htmlspecialchars($message)."</p>" : '';
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Reset Password</title></head><body>';
    echo '<div style="max-width:520px;margin:30px auto;font-family:Arial,Helvetica,sans-serif">';
    echo '<h2>Reset Password</h2>' . $msgHtml;
    echo '<form method="POST">';
    echo '<input type="hidden" name="token" value="'.htmlspecialchars($_GET['token'] ?? ($_POST['token'] ?? '')).'" />';
    echo '<div><label>New Password</label><br><input type="password" name="new_password" required style="width:100%;padding:8px" /></div><br>';
    echo '<div><label>Confirm New Password</label><br><input type="password" name="confirm_password" required style="width:100%;padding:8px" /></div><br>';
    echo '<div style="text-align:right"><button type="submit">Change Password</button></div>';
    echo '</form></div></body></html>';
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Show form if token provided
    $token = $_GET['token'] ?? '';
    if (!$token) {
        echo 'Invalid or missing token.';
        exit;
    }
    // Validate token exists and not expired
    $stmt = $pdo->prepare('SELECT pr.id as pid, pr.user_id, pr.expires_at, pr.used, u.username FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token = ? AND pr.type = "email"');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if (!$row) { echo 'Invalid token.'; exit; }
    if ($row['used']) { echo 'This reset link has already been used.'; exit; }
    if (strtotime($row['expires_at']) < time()) { echo 'Reset link expired.'; exit; }
    renderForm();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!$token || !$new || !$confirm) { renderForm('All fields required.'); exit; }
    if ($new !== $confirm) { renderForm('Passwords do not match.'); exit; }

    $stmt = $pdo->prepare('SELECT id, user_id, expires_at, used FROM password_resets WHERE token = ? AND type = "email"');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if (!$row) { echo 'Invalid token.'; exit; }
    if ($row['used']) { echo 'This reset link has already been used.'; exit; }
    if (strtotime($row['expires_at']) < time()) { echo 'Reset link expired.'; exit; }

    // Update user's password
    $hash = password_hash($new, PASSWORD_DEFAULT);
    $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
    $upd->execute([$hash, $row['user_id']]);

    // Mark token used
    $m = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE id = ?');
    $m->execute([$row['id']]);

    echo '<!doctype html><html><head><meta charset="utf-8"><title>Password Changed</title></head><body>';
    echo '<div style="max-width:520px;margin:30px auto;font-family:Arial,Helvetica,sans-serif">';
    echo '<h2>Password Changed</h2><p>Your password has been updated. You can now <a href="login.html">login</a>.</p>';
    echo '</div></body></html>';
    exit;
}

?>