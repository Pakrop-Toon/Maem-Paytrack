<?php
require_once __DIR__ . '/../config/database.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');

// Summary
$summaryStmt = $pdo->prepare("
    SELECT COUNT(o.id) AS total_orders, COALESCE(SUM(gmi.price), 0) AS total_amount
    FROM group_orders o
    JOIN group_menu_items gmi ON o.group_menu_item_id = gmi.id
    WHERE DATE(o.created_at) = ? AND o.user_id = ?
");
$summaryStmt->execute([$today, $user_id]);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

// Activity
$activityStmt = $pdo->prepare("
    SELECT o.id AS order_id, gmi.dish_name, gmi.price, o.created_at
    FROM group_orders o
    JOIN group_menu_items gmi ON o.group_menu_item_id = gmi.id
    WHERE o.user_id = ?
    ORDER BY o.created_at DESC
    LIMIT 10
");
$activityStmt->execute([$user_id]);
$activities = $activityStmt->fetchAll(PDO::FETCH_ASSOC);

// Outstanding
$outstandingStmt = $pdo->prepare("
    SELECT o.id AS order_id, gmi.dish_name, gmi.price, o.status
    FROM group_orders o
    JOIN group_menu_items gmi ON o.group_menu_item_id = gmi.id
    WHERE o.status != 'paid' AND o.user_id = ?
    ORDER BY o.created_at ASC
");
$outstandingStmt->execute([$user_id]);
$outstandingPayments = $outstandingStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Home - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container my-4">

    <!-- Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12">
            <h2 class="mb-3"><i class="bi bi-graph-up"></i> Today's Summary</h2>
        </div>

        <div class="col-6">
            <div class="card shadow-sm border-0 text-center p-3 h-100">
                <h6 class="text-muted mb-2">Total Orders</h6>
                <p class="fs-1 fw-bold text-primary mb-0"><?= htmlspecialchars($summary['total_orders']) ?></p>
            </div>
        </div>

        <div class="col-6">
            <div class="card shadow-sm border-0 text-center p-3 h-100">
                <h6 class="text-muted mb-2">Total Amount</h6>
                <p class="fs-1 fw-bold text-success mb-0">฿<?= number_format($summary['total_amount'], 2) ?></p>
            </div>
        </div>
    </div>

    <!-- Outstanding Payments -->
    <div class="mb-4">
        <h2 class="mb-3 text-danger"><i class="bi bi-exclamation-triangle"></i> Outstanding Payments</h2>

        <?php if (count($outstandingPayments) > 0): ?>
            <div class="d-none d-md-block table-responsive shadow-sm rounded">
                <table class="table table-bordered align-middle">
                    <thead class="table-danger">
                        <tr>
                            <th>Order ID</th>
                            <th>Dish</th>
                            <th>Amount (฿)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($outstandingPayments as $payment): ?>
                            <tr>
                                <td><?= htmlspecialchars($payment['order_id']) ?></td>
                                <td><?= htmlspecialchars($payment['dish_name']) ?></td>
                                <td class="fw-bold text-danger">฿<?= number_format($payment['price'], 2) ?></td>
                                <td><span class="badge bg-warning text-dark"><?= ucfirst($payment['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card View -->
            <div class="d-md-none">
                <?php foreach ($outstandingPayments as $payment): ?>
                    <div class="card shadow-sm border-danger border-start mb-3">
                        <div class="card-body">
                            <h6 class="card-title mb-1"><?= htmlspecialchars($payment['dish_name']) ?></h6>
                            <p class="mb-1"><small class="text-muted">Order #<?= $payment['order_id'] ?></small></p>
                            <p class="fw-bold text-danger mb-1">฿<?= number_format($payment['price'], 2) ?></p>
                            <span class="badge bg-warning text-dark"><?= ucfirst($payment['status']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-success">No outstanding payments 🎉</div>
        <?php endif; ?>
    </div>

    <!-- Recent Activity -->
    <div>
        <h2 class="mb-3"><i class="bi bi-clock-history"></i> Recent Activity</h2>

        <?php if (count($activities) > 0): ?>
            <div class="d-none d-md-block table-responsive shadow-sm rounded">
                <table class="table table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Order ID</th>
                            <th>Dish</th>
                            <th>Amount (฿)</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activities as $activity): ?>
                            <tr>
                                <td><?= htmlspecialchars($activity['order_id']) ?></td>
                                <td><?= htmlspecialchars($activity['dish_name']) ?></td>
                                <td class="text-success fw-bold">฿<?= number_format($activity['price'], 2) ?></td>
                                <td><?= htmlspecialchars($activity['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card View -->
            <div class="d-md-none">
                <?php foreach ($activities as $activity): ?>
                    <div class="card shadow-sm mb-3">
                        <div class="card-body">
                            <h6 class="card-title mb-1"><?= htmlspecialchars($activity['dish_name']) ?></h6>
                            <p class="mb-1"><small class="text-muted">Order #<?= $activity['order_id'] ?></small></p>
                            <p class="fw-bold text-success mb-1">฿<?= number_format($activity['price'], 2) ?></p>
                            <small class="text-muted"><?= htmlspecialchars($activity['created_at']) ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-info">No recent activity yet.</div>
        <?php endif; ?>
    </div>
</div>

<style>
@media (max-width: 576px) {
    h2 { font-size: 1.25rem; }
    .fs-1 { font-size: 1.8rem !important; }
    .card-title { font-size: 1rem; }
}
</style>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
