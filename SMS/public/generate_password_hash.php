<?php
// Quick script to generate password hash
$password = 'admin123';
$hash = password_hash($password, PASSWORD_DEFAULT);
echo "Password: " . $password . "\n";
echo "Hash: " . $hash . "\n";
echo "\nSQL Update Query:\n";
echo "UPDATE users SET password = '" . $hash . "' WHERE username = 'admin';\n";
?>

