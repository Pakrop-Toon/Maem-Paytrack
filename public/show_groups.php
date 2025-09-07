<?php
require_once __DIR__ . '/../config/database.php';
session_start();

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Pagination setup
$limit = 10;
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Count total groups
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM `groups` WHERE created_by = :user_id");
$countStmt->execute(['user_id' => $user_id]);
$totalGroups = (int) $countStmt->fetchColumn();

// Fetch paginated groups
$stmt = $pdo->prepare("
    SELECT id, group_name, created_at 
    FROM `groups` 
    WHERE created_by = :user_id
    ORDER BY created_at DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalPages = ceil($totalGroups / $limit);

$pageTitle = "My Created Groups - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
    /* Table tweaks */
    @media (max-width: 576px) {
        table.table {
            font-size: 0.85rem;
        }
        .btn {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
        }
    }
    /* Card layout for mobile */
    @media (max-width: 768px) {
        .group-table {
            display: none; /* Hide table */
        }
        .group-card {
            display: block;
        }
    }
    @media (min-width: 769px) {
        .group-card {
            display: none;
        }
    }
    /* Hover effect */
    .group-card .card {
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .group-card .card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 10px rgba(0,0,0,0.08);
    }
    /* Sticky button on mobile */
    @media (max-width: 576px) {
        .sticky-create-btn {
            position: fixed;
            bottom: 15px;
            right: 15px;
            z-index: 1050;
            border-radius: 50%;
            padding: 0.8rem 1rem;
            font-size: 1.4rem;
        }
    }
</style>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h2 class="mb-0">Groups I Created</h2>
        <a href="create_group.php" class="btn btn-success d-none d-sm-inline">+ Create New Group</a>
    </div>

    <!-- Desktop Table -->
    <?php if (count($groups) > 0): ?>
        <div class="table-responsive shadow-sm rounded group-table">
            <table class="table table-striped table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>Group Name</th>
                        <th>Created On</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($groups as $group): ?>
                        <tr>
                            <td><?= htmlspecialchars($group['group_name']) ?></td>
                            <td><?= date('M d, Y', strtotime($group['created_at'])) ?></td>
                            <td class="text-end">
                                <a href="group_detail.php?group_id=<?= $group['id'] ?>" class="btn btn-sm btn-primary">View</a>
                                <a href="delete_group.php?group_id=<?= $group['id'] ?>" 
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('Are you sure you want to delete this group?')">
                                   Delete
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="group-card">
            <div class="row g-3">
                <?php foreach ($groups as $group): ?>
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <h5 class="card-title mb-1"><?= htmlspecialchars($group['group_name']) ?></h5>
                                <p class="text-muted mb-2">Created: <?= date('M d, Y', strtotime($group['created_at'])) ?></p>
                                <div class="d-flex gap-2">
                                    <a href="group_detail.php?group_id=<?= $group['id'] ?>" class="btn btn-sm btn-primary flex-fill">View</a>
                                    <a href="delete_group.php?group_id=<?= $group['id'] ?>" 
                                       class="btn btn-sm btn-danger flex-fill"
                                       onclick="return confirm('Are you sure you want to delete this group?')">
                                       Delete
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center flex-wrap">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $page - 1 ?>" aria-label="Previous">&laquo;</a>
                    </li>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $page + 1 ?>" aria-label="Next">&raquo;</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>

    <?php else: ?>
        <div class="alert alert-info">
            You haven’t created any groups yet.  
            <a href="create_group.php" class="alert-link">Create your first group</a>.
        </div>
    <?php endif; ?>

    <!-- Floating button for mobile -->
    <a href="create_group.php" class="btn btn-success sticky-create-btn d-sm-none">+</a>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
