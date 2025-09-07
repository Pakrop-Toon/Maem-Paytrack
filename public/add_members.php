<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$group_id = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;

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
    echo "You are not authorized to add members to this group.";
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_users = $_POST['user_ids'] ?? [];

    if (empty($selected_users)) {
        $error = "Please select at least one user to add.";
    } else {
        try {
            $local_time = date('Y-m-d H:i:s'); // local time in 'YYYY-MM-DD HH:MM:SS' format

            $insert_stmt = $pdo->prepare("
                INSERT IGNORE INTO group_members
                (group_id, user_id, role, invited_at, status, joined_at)
                VALUES (?, ?, 'member', ?, 'accepted', ?)
            ");

            foreach ($selected_users as $uid) {
                $uid = intval($uid);
                if ($uid !== $user_id) { // skip owner
                    $insert_stmt->execute([$group_id, $uid, $local_time, $local_time]);
                }
            }

            $success = "Selected users have been added successfully!";
        } catch (Exception $e) {
            $error = "Error adding members: " . htmlspecialchars($e->getMessage());
        }
    }
}

// Fetch users NOT in the group (except current user)
$stmt = $pdo->prepare("
    SELECT id, username FROM users
    WHERE id != ? AND id NOT IN (
        SELECT user_id FROM group_members WHERE group_id = ?
    )
    ORDER BY username
");
$stmt->execute([$user_id, $group_id]);
$users = $stmt->fetchAll();

$pageTitle = "Add Members - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-5">
    <h2 class="mb-4">Add Members to Group</h2>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (empty($users)): ?>
        <p>All users are already members of this group.</p>
        <a href="group_detail.php?group_id=<?= $group_id ?>" class="btn btn-secondary mt-3">Back to Group</a>
    <?php else: ?>
        <form method="post" action="">
            <input type="hidden" name="group_id" value="<?= $group_id ?>" />
            <div class="border rounded p-3 mb-3" style="max-height: 300px; overflow-y: auto;">
                <?php foreach ($users as $user): ?>
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            name="user_ids[]"
                            value="<?= $user['id'] ?>"
                            id="user_<?= $user['id'] ?>" />
                        <label class="form-check-label" for="user_<?= $user['id'] ?>">
                            <?= htmlspecialchars($user['username']) ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-primary flex-grow-1 flex-md-grow-0">Add Selected Members</button>
                <a href="group_detail.php?group_id=<?= $group_id ?>" class="btn btn-secondary flex-grow-1 flex-md-grow-0 text-center">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>