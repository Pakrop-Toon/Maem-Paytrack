<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$user_id_to_remove = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

if ($group_id <= 0 || $user_id_to_remove <= 0) {
    header("Location: show_groups.php");
    exit;
}

// Check if current user is owner of this group
$stmt = $pdo->prepare("
    SELECT role FROM group_members
    WHERE group_id = ? AND user_id = ?
");
$stmt->execute([$group_id, $_SESSION['user_id']]);
$role = $stmt->fetchColumn();

if ($role !== 'owner') {
    header("Location: group_detail.php?group_id={$group_id}&error=You are not authorized to remove members.");
    exit;
}

// Prevent removing another owner
$stmt = $pdo->prepare("
    SELECT role FROM group_members
    WHERE group_id = ? AND user_id = ?
");
$stmt->execute([$group_id, $user_id_to_remove]);
$target_role = $stmt->fetchColumn();

if (!$target_role) {
    header("Location: group_detail.php?group_id={$group_id}&error=Member not found.");
    exit;
}

if ($target_role === 'owner') {
    header("Location: group_detail.php?group_id={$group_id}&error=Cannot remove the owner.");
    exit;
}

// ---- Delete slip images and payment info ----

// 1. Get slip filenames for this user in this group
$stmt = $pdo->prepare("
    SELECT slip_filename 
    FROM payments
    WHERE user_id = ?
");
$stmt->execute([$user_id_to_remove]);
$slips = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 2. Delete each slip file if exists
foreach ($slips as $slip) {
    if (!empty($slip)) {
        $filePath = $slip;
        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }
}

$stmt = $pdo->prepare("DELETE FROM payments WHERE user_id = ?");
$stmt->execute([$user_id_to_remove]);

// 3. Delete orders (and payments)
$stmt = $pdo->prepare("
    DELETE FROM group_orders
    WHERE user_id = ?
");
$stmt->execute([$user_id_to_remove]);

// 4. Remove the member from group
$stmt = $pdo->prepare("
    DELETE FROM group_members
    WHERE group_id = ? AND user_id = ?
");
$stmt->execute([$group_id, $user_id_to_remove]);

header("Location: group_detail.php?group_id={$group_id}&success=Member removed successfully, along with their payment records.");
exit;
