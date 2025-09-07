<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch groups that the user is a member of
$stmt = $pdo->prepare("
    SELECT g.id, g.group_name, g.created_at
    FROM `groups` g
    JOIN group_members gm ON g.id = gm.group_id
    WHERE gm.user_id = ?
    ORDER BY g.created_at DESC
");
$stmt->execute([$user_id]);
$groups = $stmt->fetchAll();

$pageTitle = "My Groups - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-5">
    <h2>My Groups</h2>

    <a href="create_group.php" class="btn btn-primary mb-4">Create New Group</a>

    <?php if (empty($groups)): ?>
        <p>You are not a member of any groups yet.</p>
    <?php else: ?>
        <div class="list-group">
            <?php foreach ($groups as $group): ?>
                <a href="group_detail.php?group_id=<?= $group['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <?= htmlspecialchars($group['group_name']) ?>
                    <small class="text-muted"><?= (new DateTime($group['created_at'], new DateTimeZone('UTC')))->format('Y-m-d') ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="mt-3">
        <a href="show_groups.php" class="btn btn-secondary">View Groups</a>
    </div>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>