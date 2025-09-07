<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_username = trim($_POST['username'] ?? '');
    $user_id = $_SESSION['user_id'];

    if ($new_username === '') {
        header('Location: profile.php?error=Username cannot be empty');
        exit;
    }

    try {
        // Check if username already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$new_username, $user_id]);
        if ($stmt->fetch()) {
            header('Location: profile.php?error=Username already taken');
            exit;
        }

        // Update in database
        $stmt = $pdo->prepare("UPDATE users SET username = ? WHERE id = ?");
        $stmt->execute([$new_username, $user_id]);

        // Update session
        $_SESSION['username'] = $new_username;

        header('Location: profile.php?success=Username updated successfully');
        exit;
    } catch (Exception $e) {
        header('Location: profile.php?error=' . urlencode($e->getMessage()));
        exit;
    }
} else {
    header('Location: profile.php');
    exit;
}
