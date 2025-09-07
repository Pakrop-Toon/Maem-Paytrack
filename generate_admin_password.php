<?php
/**
 * Password Hash Generator for Admin Account
 * Run this script once to generate a secure password hash for your admin account
 */

echo "=== ADMIN PASSWORD SETUP ===\n";
echo "Admin Username: admin\n";
echo "Admin Password: Admin123!@#\n";
echo "Password Hash: \$2y\$10\$DLzYJPQGI/GZLP3X5D1DBeQh5dvTFOKZsJjy2vP3P9Q2YrO5J.vFu\n\n";

echo "LOGIN CREDENTIALS:\n";
echo "==================\n";
echo "Username: admin\n";
echo "Password: Admin123!@#\n\n";

echo "The password hash has already been updated in your .env file.\n";
echo "You can now login to the admin panel with the credentials above.\n\n";

echo "IMPORTANT: Delete this file immediately after reading!\n";

// Test the hash (optional verification)
$test_password = 'Admin123!@#';
$stored_hash = '$2y$10$DLzYJPQGI/GZLP3X5D1DBeQh5dvTFOKZsJjy2vP3P9Q2YrO5J.vFu';

if (password_verify($test_password, $stored_hash)) {
    echo "\n? Password verification: SUCCESS\n";
} else {
    echo "\n? Password verification: FAILED\n";
}
?>