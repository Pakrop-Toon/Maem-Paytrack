<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

// Configure and start session securely
SecurityHelper::configureSession();

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$meal_id = SecurityHelper::validateInput($_GET['meal_id'] ?? 0, 'int', ['options' => ['min_range' => 1]]);
$group_id = SecurityHelper::validateInput($_GET['group_id'] ?? 0, 'int', ['options' => ['min_range' => 1]]);
$user_id = $_SESSION['user_id'];

if (!$meal_id || !$group_id) {
    header('Location: pending_orders.php');
    exit;
}

// Check if user is a member of the group
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$user_role = $stmt->fetchColumn();

if (!$user_role) {
    echo "Access denied. You are not a member of this group.";
    exit;
}

// Fetch meal and group information
$stmt = $pdo->prepare("
    SELECT m.*, g.group_name 
    FROM group_meals m 
    JOIN `groups` g ON m.group_id = g.id 
    WHERE m.id = ? AND m.group_id = ?
");
$stmt->execute([$meal_id, $group_id]);
$meal = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$meal) {
    echo "Meal not found or does not belong to this group.";
    exit;
}

// Fetch bill images for this meal
$stmt = $pdo->prepare("SELECT * FROM group_meal_bills WHERE group_meal_id = ? ORDER BY uploaded_at ASC");
$stmt->execute([$meal_id]);
$bill_images = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Bill Images - " . SecurityHelper::sanitizeOutput($meal['group_name']);
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <div>
            <h2 class="mb-1 fw-bold">
                <i class="fas fa-receipt text-primary me-2"></i>Bill Images
            </h2>
            <p class="text-muted mb-0">
                <strong><?= SecurityHelper::sanitizeOutput($meal['group_name']) ?></strong> - 
                Meal on <?= date('Y-m-d H:i', strtotime($meal['meal_datetime'])) ?>
            </p>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0">
            <a href="pending_orders.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Back to Orders
            </a>
            <?php if ($user_role === 'owner'): ?>
                <a href="manage_menu.php?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>" class="btn btn-primary">
                    <i class="fas fa-edit me-1"></i>Manage Menu
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($bill_images)): ?>
        <div class="row g-4">
            <?php foreach ($bill_images as $index => $bill): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 fw-semibold">
                                <i class="fas fa-receipt me-1"></i>Bill <?= $index + 1 ?>
                            </h6>
                            <small class="text-muted">
                                <?= date('M j, Y H:i', strtotime($bill['uploaded_at'])) ?>
                            </small>
                        </div>
                        <div class="card-body p-0">
                            <img src="<?= SecurityHelper::sanitizeOutput($bill['file_path']) ?>" 
                                 class="img-fluid w-100 bill-thumbnail cursor-pointer" 
                                 data-bs-toggle="modal" data-bs-target="#billModal" 
                                 data-img="<?= SecurityHelper::sanitizeOutput($bill['file_path']) ?>"
                                 style="height: 300px; object-fit: cover;">
                        </div>
                        <div class="card-footer bg-white">
                            <button class="btn btn-outline-primary btn-sm w-100" 
                                    data-bs-toggle="modal" data-bs-target="#billModal" 
                                    data-img="<?= SecurityHelper::sanitizeOutput($bill['file_path']) ?>">
                                <i class="fas fa-search-plus me-1"></i>View Full Size
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Summary Card -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card bg-light">
                    <div class="card-body text-center">
                        <h5 class="card-title">
                            <i class="fas fa-info-circle text-info me-2"></i>Bill Summary
                        </h5>
                        <p class="card-text">
                            Total of <strong><?= count($bill_images) ?></strong> bill image(s) uploaded for this meal.
                        </p>
                        <?php if ($user_role === 'owner'): ?>
                            <p class="small text-muted mb-0">
                                As the group owner, you can manage these bills in the 
                                <a href="manage_menu.php?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>">Menu Management</a> page.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    <?php else: ?>
        <div class="text-center py-5">
            <i class="fas fa-receipt fa-4x text-muted mb-4"></i>
            <h4 class="text-muted mb-3">No Bill Images Available</h4>
            <p class="text-muted mb-4">
                No bill images have been uploaded for this meal yet.
            </p>
            <?php if ($user_role === 'owner'): ?>
                <a href="manage_menu.php?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>" class="btn btn-primary">
                    <i class="fas fa-plus me-1"></i>Upload Bill Images
                </a>
            <?php else: ?>
                <p class="small text-muted">
                    Only the group owner can upload bill images.
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Bill Image Modal -->
<div class="modal fade" id="billModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content bg-transparent border-0 position-relative">
            <button type="button" class="btn position-absolute top-0 end-0 m-3 p-0 bg-transparent border-0" data-bs-dismiss="modal" style="z-index: 1050;">
                <i class="fas fa-times fa-2x text-white" style="text-shadow: 2px 2px 4px rgba(0,0,0,0.5);"></i>
            </button>
            <img id="billModalImage" class="img-fluid rounded shadow">
        </div>
    </div>
</div>

<script>
// Handle bill image modal
document.addEventListener('DOMContentLoaded', function() {
    const billModal = document.getElementById('billModal');
    const billModalImage = document.getElementById('billModalImage');
    
    if (billModal && billModalImage) {
        billModal.addEventListener('show.bs.modal', function(event) {
            const trigger = event.relatedTarget;
            const imgSrc = trigger.getAttribute('data-img');
            billModalImage.src = imgSrc;
        });
    }
});
</script>

<style>
.bill-thumbnail {
    transition: transform 0.3s ease;
    cursor: pointer;
}

.bill-thumbnail:hover {
    transform: scale(1.02);
}

.cursor-pointer {
    cursor: pointer;
}

.card {
    transition: all 0.3s ease;
}

.card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.1) !important;
}

@media (max-width: 576px) {
    .card-body img {
        height: 200px !important;
    }
}
</style>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
