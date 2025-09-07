<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $group_name = trim($_POST['group_name'] ?? '');

    if ($group_name === '') {
        $error = "Group name cannot be empty.";
    } else {
        // Check if group name already exists (unique globally)
        $stmt = $pdo->prepare("SELECT id FROM `groups` WHERE group_name = ?");
        $stmt->execute([$group_name]);
        if ($stmt->fetch()) {
            $error = "Group name already taken. Please choose a different name.";
        } else {
            try {
                $pdo->beginTransaction();

                // Insert new group
                $stmt = $pdo->prepare("INSERT INTO `groups` (group_name, created_by, created_at) VALUES (?, ?, UTC_TIMESTAMP())");
                $stmt->execute([$group_name, $user_id]);
                $group_id = $pdo->lastInsertId();

                // Add creator as owner
                $stmt = $pdo->prepare("INSERT INTO group_members (group_id, user_id, role, invited_at, status, joined_at) VALUES (?, ?, 'owner', UTC_TIMESTAMP(), 'accepted', UTC_TIMESTAMP())");
                $stmt->execute([$group_id, $user_id]);

                $pdo->commit();

                // Redirect to group detail page
                header("Location: group_detail.php?group_id=" . $group_id);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Error creating group: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

$pageTitle = "Create New Group - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-5">
    <h2>Create New Group</h2>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <form method="post" action="">
        <div class="mb-3">
            <label for="group_name" class="form-label">Group Name</label>
            <input
                type="text"
                name="group_name"
                id="group_name"
                class="form-control"
                placeholder="Enter group name"
                required
                maxlength="100"
                value="<?= isset($_POST['group_name']) ? htmlspecialchars($_POST['group_name']) : '' ?>"
            />
        </div>
        <button type="submit" class="btn btn-primary">Create Group</button>
        <a href="show_groups.php" class="btn btn-secondary flex-fill flex-sm-grow-0">Cancel</a>
    </form>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
