<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$group_id = 0;

if (isset($_POST['group_id'])) {
    $group_id = intval($_POST['group_id']);
} elseif (isset($_GET['group_id'])) {
    $group_id = intval($_GET['group_id']);
}

if ($group_id <= 0) {
    header('Location: groups.php');
    exit;
}

// Check if current user is owner of the group
$stmt = $pdo->prepare("
    SELECT 1 FROM group_members 
    WHERE group_id = ? AND user_id = ? AND role = 'owner'
");
$stmt->execute([$group_id, $user_id]);
if (!$stmt->fetch()) {
    header('HTTP/1.1 403 Forbidden');
    echo "You are not authorized to delete this group.";
    exit;
}

// Fetch group name for display
$stmt = $pdo->prepare("SELECT group_name FROM `groups` WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch();

if (!$group) {
    echo "Group not found.";
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
        try {
            $pdo->beginTransaction();

            // Delete members first (foreign key might be restricted)
            $stmt = $pdo->prepare("DELETE FROM group_members WHERE group_id = ?");
            $stmt->execute([$group_id]);

            // Delete the group meals
            $stmt = $pdo->prepare("DELETE FROM group_meals WHERE group_id = ?");
            $stmt->execute([$group_id]);

            // Delete the group meals items
            $stmt = $pdo->prepare("DELETE FROM group_menu_items WHERE group_id = ?");
            $stmt->execute([$group_id]);

            // Delete the group
            $stmt = $pdo->prepare("DELETE FROM `groups` WHERE id = ?");
            $stmt->execute([$group_id]);

            $pdo->commit();

            // Redirect to groups list with success message (optional)
            header('Location: show_groups.php');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error deleting group: " . htmlspecialchars($e->getMessage());
        }
    } else {
        // Cancel pressed or not confirmed
        header('Location: show_groups.php');
        exit;
    }
}

$pageTitle = "Delete Group - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-5">
    <h2>Delete Group</h2>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <p>Are you sure you want to delete the group <strong><?= htmlspecialchars($group['group_name']) ?></strong>?</p>
    <p>This action <strong>cannot</strong> be undone.</p>

    <form method="post" action="">
        <button type="submit" name="confirm" value="yes" class="btn btn-danger">Yes, Delete Group</button>
        <a href="show_groups.php" class="btn btn-secondary ms-2">Cancel</a>
    </form>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
