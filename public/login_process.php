<?php
session_start();
require_once __DIR__ . '/../config/database.php';  // Your DB connection script

// Helper function to save remember token in DB
function saveRememberToken($pdo, $userId, $token, $expiry) {
    $hashedToken = password_hash($token, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET remember_token = ?, remember_expiry = ? WHERE id = ?");
    return $stmt->execute([$hashedToken, $expiry, $userId]);
}

// Helper function to verify token against hashed token in DB
function verifyRememberToken($token, $hashedToken) {
    return password_verify($token, $hashedToken);
}

// Check POST data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember_me']);

    if (!$username || !$password) {
        header('Location: login.php?error=1');
        exit;
    }

    // Fetch user by username
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password_hash'])) {
        // Password correct, log in user
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];

        // Handle Remember Me
        if ($remember) {
            $token = bin2hex(random_bytes(16)); // 32 chars token
            $expiry = date('Y-m-d H:i:s', strtotime('+30 days'));

            if (saveRememberToken($pdo, $user['id'], $token, $expiry)) {
                // Set secure HttpOnly cookie for 30 days
                setcookie('remember_me_token', $token, time() + 86400 * 30, '/', '', isset($_SERVER['HTTPS']), true);
            }
        }

        // Redirect to homepage or dashboard
        header('Location: index.php');
        exit;
    } else {
        // Invalid login
        header('Location: login.php?error=1');
        exit;
    }
} else {
    // Not a POST request, redirect to login form
    header('Location: login.php');
    exit;
}
