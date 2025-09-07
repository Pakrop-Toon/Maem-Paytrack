<?php
require_once __DIR__ . '/../config/database.php';

// Helper function to sanitize input
function sanitize(string $data): string {
    return htmlspecialchars(trim($data));
}

// Helper function to get current UTC datetime string
function getLocalNow(): string {
    $dt = new DateTime('now', new DateTimeZone('Asia/Bangkok'));
    return $dt->format('Y-m-d H:i:s');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    // Basic validation
    if (!$username || !$email || !$password || !$password_confirm) {
        header('Location: register.php?error=' . urlencode('Please fill in all fields.'));
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header('Location: register.php?error=' . urlencode('Invalid email format.'));
        exit;
    }

    if ($password !== $password_confirm) {
        header('Location: register.php?error=' . urlencode('Passwords do not match.'));
        exit;
    }

    if (strlen($password) < 6) {
        header('Location: register.php?error=' . urlencode('Password must be at least 6 characters.'));
        exit;
    }

    try {
        // Check if username or email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            header('Location: register.php?error=' . urlencode('Username or email already taken.'));
            exit;
        }

        // Hash the password
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        // Get current local time for created_at
        $created_at = getLocalNow();

        // Insert new user with explicit created_at
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, created_at) VALUES (?, ?, ?, ?)");
        $stmt->execute([$username, $email, $password_hash, $created_at]);

        // Redirect to login page with success message
        header('Location: login.php?registered=1');
        exit;
    } catch (Exception $e) {
        // For debugging only; consider logging in production instead
        header('Location: register.php?error=' . urlencode('An error occurred: ' . $e->getMessage()));
        exit;
    }
} else {
    // Redirect if not POST request
    header('Location: register.php');
    exit;
}
