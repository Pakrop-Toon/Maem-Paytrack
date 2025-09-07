<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get group ID
$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
if ($group_id <= 0) {
    header('Location: groups.php');
    exit;
}

// Fetch group details and owner info
$stmt = $pdo->prepare("
    SELECT g.*, u.username AS owner_name, gm.user_id AS owner_id
    FROM `groups` g
    JOIN group_members gm ON gm.group_id = g.id AND gm.role = 'owner'
    JOIN users u ON gm.user_id = u.id
    WHERE g.id = ?
");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    echo "Group not found.";
    exit;
}

// Check if current user is a member of this group
$stmt = $pdo->prepare("
    SELECT role FROM group_members WHERE group_id = ? AND user_id = ?
");
$stmt->execute([$group_id, $_SESSION['user_id']]);
$current_user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$current_user) {
    header('Location: groups.php');
    exit;
}

// Update last_viewed_at to local time
$updateStmt = $pdo->prepare("
    UPDATE group_members 
    SET last_viewed_at = CONVERT_TZ(NOW(), '+00:00', '+07:00')
    WHERE group_id = ? AND user_id = ?
");
$updateStmt->execute([$group_id, $_SESSION['user_id']]);

// Fetch all members
$stmt = $pdo->prepare("
    SELECT u.id, u.username, gm.role, gm.joined_at
    FROM group_members gm
    JOIN users u ON gm.user_id = u.id
    WHERE gm.group_id = ?
    ORDER BY gm.role = 'owner' DESC, u.username ASC
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = htmlspecialchars($group['group_name']);
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
@media (max-width: 576px) {
    .table-responsive table {
        font-size: 0.85rem;
    }
    .action-buttons a {
        font-size: 0.8rem;
        padding: 0.4rem 0.6rem;
    }
    
    .card {
        border-radius: 12px;
        margin-bottom: 1rem;
    }
    
    .card-body {
        padding: 1rem;
    }
    
    .card-title {
        font-size: 1.25rem;
        line-height: 1.3;
        margin-bottom: 0.75rem;
    }
    
    .alert {
        padding: 0.75rem 1rem;
        font-size: 0.9rem;
        border-radius: 8px;
    }
    
    .action-buttons {
        gap: 0.5rem !important;
    }
    
    .action-buttons .btn {
        min-height: 44px;
        font-size: 0.9rem;
    }
    
    h4 {
        font-size: 1.2rem;
        margin-bottom: 1rem;
    }
    
    .table td, .table th {
        padding: 0.5rem 0.25rem;
        vertical-align: middle;
    }
    
    .table td:first-child, .table th:first-child {
        padding-left: 0.5rem;
    }
    
    .table td:last-child, .table th:last-child {
        padding-right: 0.5rem;
    }
}

.badge {
    font-size: 0.8rem;
}

.section-header {
    border-bottom: 2px solid #e5e7eb;
    padding-bottom: 0.5rem;
    margin-bottom: 1.5rem;
}

.badge {
    padding: 0.5rem 0.75rem;
    font-weight: 600;
    letter-spacing: 0.025em;
}

/* Enhanced mobile touch targets */
@media (hover: none) and (pointer: coarse) {
    .btn {
        min-height: 44px;
    }
}
</style>

<div class="container py-4">
    <div class="card shadow-sm">
        <div class="card-body">
            <h2 class="card-title mb-2"><?= htmlspecialchars($group['group_name']) ?></h2>
            <p class="mb-0 text-muted"><strong>Owner:</strong> <?= htmlspecialchars($group['owner_name']) ?></p>
        </div>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success mt-3"><?= htmlspecialchars($_GET['success']) ?></div>
    <?php elseif (isset($_GET['error'])): ?>
        <div class="alert alert-danger mt-3"><?= htmlspecialchars($_GET['error']) ?></div>
    <?php endif; ?>

    <h4 class="mt-4 mb-3 section-header">
        <i class="fas fa-users text-primary me-2"></i>
        Group Members (<?= count($members) ?>)
    </h4>
    
    <!-- Mobile-optimized members list -->
    <div class="d-block d-md-none">
        <?php foreach ($members as $member): ?>
            <?php $is_current_user = ($member['id'] == $_SESSION['user_id']); ?>
            <div class="card mb-3 <?= $is_current_user ? 'border-warning' : '' ?>">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div class="flex-grow-1">
                            <h6 class="card-title mb-1">
                                <?= htmlspecialchars($member['username']) ?>
                                <?php if ($is_current_user): ?>
                                    <span class="text-muted small">(You)</span>
                                <?php endif; ?>
                            </h6>
                            <span class="badge <?= $member['role'] === 'owner' ? 'bg-success' : 'bg-secondary' ?> mb-2">
                                <i class="fas <?= $member['role'] === 'owner' ? 'fa-crown' : 'fa-user' ?> me-1"></i>
                                <?= ucfirst($member['role']) ?>
                            </span>
                        </div>
                        <?php if ($current_user['role'] === 'owner' && $member['role'] !== 'owner'): ?>
                            <button class="btn btn-sm btn-outline-danger" 
                                    onclick="if(confirm('Remove <?= htmlspecialchars($member['username']) ?> from this group?')) { window.location.href='remove_member.php?group_id=<?= $group_id ?>&user_id=<?= $member['id'] ?>'; }"
                                    aria-label="Remove <?= htmlspecialchars($member['username']) ?> from group">
                                <i class="fas fa-user-minus"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                    <small class="text-muted">
                        <i class="fas fa-calendar-plus me-1"></i>
                        Joined: <?= date('M d, Y H:i', strtotime($member['joined_at'])) ?>
                    </small>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Desktop table view -->
    <div class="table-responsive shadow-sm rounded d-none d-md-block">
        <table class="table table-striped align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th><i class="fas fa-user me-2"></i>Username</th>
                    <th><i class="fas fa-shield-alt me-2"></i>Role</th>
                    <th><i class="fas fa-calendar-plus me-2"></i>Joined At</th>
                    <?php if ($current_user['role'] === 'owner'): ?>
                        <th class="text-center"><i class="fas fa-cog me-2"></i>Action</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $member): ?>
                    <?php $is_current_user = ($member['id'] == $_SESSION['user_id']); ?>
                    <tr class="<?= $is_current_user ? 'table-warning' : '' ?>">
                        <td>
                            <strong><?= htmlspecialchars($member['username']) ?></strong>
                            <?php if ($is_current_user): ?>
                                <span class="text-muted small ms-1">(You)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $member['role'] === 'owner' ? 'bg-success' : 'bg-secondary' ?>">
                                <i class="fas <?= $member['role'] === 'owner' ? 'fa-crown' : 'fa-user' ?> me-1"></i>
                                <?= ucfirst($member['role']) ?>
                            </span>
                        </td>
                        <td><?= date('Y-m-d H:i', strtotime($member['joined_at'])) ?></td>

                        <?php if ($current_user['role'] === 'owner'): ?>
                            <td class="text-center">
                                <?php if ($member['role'] !== 'owner'): ?>
                                    <a href="remove_member.php?group_id=<?= $group_id ?>&user_id=<?= $member['id'] ?>"
                                       class="btn btn-sm btn-outline-danger"
                                       onclick="return confirm('Remove <?= htmlspecialchars($member['username']) ?> from this group?');"
                                       title="Remove member">
                                        <i class="fas fa-user-minus me-1"></i>Remove
                                    </a>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="mt-4 d-flex flex-wrap gap-2 action-buttons">
        <?php if ($current_user['role'] === 'owner'): ?>
            <a href="add_members.php?group_id=<?= $group_id ?>" class="btn btn-primary flex-fill flex-sm-grow-0">Add Members</a>
            <a href="create_meal.php?group_id=<?= $group_id ?>" class="btn btn-primary flex-fill flex-sm-grow-0">Create Meal</a>
            <a href="meals.php?group_id=<?= $group_id ?>" class="btn btn-primary flex-fill flex-sm-grow-0">Meal List</a>
        <?php endif; ?>
        <a href="javascript:history.back()" class="btn btn-secondary flex-fill flex-sm-grow-0">Back</a>
    </div>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
