<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$itemsPerPage = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0
    ? (int)$_GET['page']
    : 1;
$offset = ($page - 1) * $itemsPerPage;

// ====== Fetch groups the user belongs to for filter dropdown ======
$groupStmt = $pdo->prepare("
    SELECT g.id, g.group_name
    FROM `groups` g
    JOIN group_members gm ON gm.group_id = g.id
    WHERE gm.user_id = ?
    ORDER BY g.group_name
");
$groupStmt->execute([$user_id]);
$userGroups = $groupStmt->fetchAll(PDO::FETCH_ASSOC);

// ====== Retrieve filters from GET ======
$filterGroupId = isset($_GET['filter_group_id']) && is_numeric($_GET['filter_group_id']) ? (int)$_GET['filter_group_id'] : null;
$filterMealDate = !empty($_GET['filter_meal_date']) ? $_GET['filter_meal_date'] : null;

// ====== Build WHERE clause dynamically ======
$whereConditions = "o.user_id = ? AND (o.status IS NULL OR o.status != 'Paid')";
$params = [$user_id];

if ($filterGroupId) {
    $whereConditions .= " AND g.id = ?";
    $params[] = $filterGroupId;
}

if ($filterMealDate) {
    $whereConditions .= " AND DATE(m.meal_datetime) = ?";
    $params[] = $filterMealDate;
}

// ====== Get total count of pending orders for pagination ======
$countSql = "
    SELECT COUNT(*)
    FROM group_orders o
    JOIN group_menu_items mi ON o.group_menu_item_id = mi.id
    JOIN `groups` g ON mi.group_id = g.id
    JOIN group_meals m ON mi.group_meal_id = m.id
    WHERE $whereConditions
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();
$totalPages = ceil($totalItems / $itemsPerPage);

// ====== Fetch pending orders with filters, group info, meal date, payment info, and pagination ======
$selectSql = "
    SELECT 
        o.id AS order_id,
        o.status,
        mi.dish_name,
        mi.price,
        g.id AS group_id,
        g.group_name,
        m.id AS meal_id,
        m.meal_datetime,
        p.id AS payment_id,
        p.verified,
        p.rejected
    FROM group_orders o
    JOIN group_menu_items mi ON o.group_menu_item_id = mi.id
    JOIN `groups` g ON mi.group_id = g.id
    JOIN group_meals m ON mi.group_meal_id = m.id
    LEFT JOIN payments p ON p.group_menu_item_id = o.group_menu_item_id
    WHERE $whereConditions
    ORDER BY o.id DESC
    LIMIT ? OFFSET ?
";
$paramsForSelect = array_merge($params, [$itemsPerPage, $offset]);
$stmt = $pdo->prepare($selectSql);
$stmt->execute($paramsForSelect);
$pendingOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$mealDateQuery = "
    SELECT DISTINCT DATE(m.meal_datetime) AS meal_date
    FROM group_orders o
    JOIN group_menu_items mi ON o.group_menu_item_id = mi.id
    JOIN group_meals m ON mi.group_meal_id = m.id
    WHERE o.user_id = ?
";

$mealParams = [$user_id];
if ($filterGroupId) {
    $mealDateQuery .= " AND mi.group_id = ?";
    $mealParams[] = $filterGroupId;
}

$mealDateQuery .= " ORDER BY meal_date DESC";

$mealDateStmt = $pdo->prepare($mealDateQuery);
$mealDateStmt->execute($mealParams);
$mealDates = $mealDateStmt->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = "Pending Orders";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <h2 class="mb-4 text-center">Your Pending Orders</h2>

    <?php if (isset($_GET['cash_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <strong>Cash payment recorded successfully!</strong> 
            Your payment is now waiting for confirmation from the group owner.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['already_paid'])): ?>
        <div class="alert alert-info alert-dismissible fade show">
            <i class="fas fa-info-circle me-2"></i>
            <strong>This order has already been paid.</strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filter Form -->
    <form method="get" class="row g-2 mb-4">
        <div class="col-12 col-md-4">
            <label class="form-label fw-semibold">Filter by Group</label>
            <select name="filter_group_id" class="form-select">
                <option value="">All Groups</option>
                <?php foreach ($userGroups as $group): ?>
                    <option value="<?= htmlspecialchars($group['id']) ?>" <?= ($filterGroupId === (int)$group['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($group['group_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12 col-md-4">
            <label class="form-label fw-semibold">Filter by Meal Date</label>
            <select name="filter_meal_date" class="form-select">
                <option value="">All Dates</option>
                <?php foreach ($mealDates as $mealDate): ?>
                    <option value="<?= htmlspecialchars($mealDate) ?>" <?= ($filterMealDate === $mealDate) ? 'selected' : '' ?>>
                        <?= date('Y-m-d', strtotime($mealDate)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12 col-md-4 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-primary w-100">Apply</button>
        </div>
    </form>

    <?php if ($pendingOrders): ?>
        <div class="row g-3">
            <?php foreach ($pendingOrders as $order): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="card shadow-sm h-100 border-0">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between">
                                <h5 class="card-title fw-bold mb-2">
                                    <?= htmlspecialchars($order['dish_name']) ?>
                                </h5>
                                <span class="fw-bold text-success">
                                    <?= number_format($order['price'], 2) ?> ฿
                                </span>
                            </div>
                            <p class="mb-1 small">
                                <strong>Group:</strong>
                                <a href="group_detail.php?group_id=<?= htmlspecialchars($order['group_id']) ?>" class="text-decoration-none">
                                    <?= htmlspecialchars($order['group_name']) ?>
                                </a>
                            </p>
                            <?php if (!empty($order['meal_datetime'])): ?>
                                <p class="mb-2 small">
                                    <strong>Meal Date:</strong> <?= date('Y-m-d H:i', strtotime($order['meal_datetime'])) ?>
                                </p>
                                <p class="mb-3 small">
                                    <a href="view_meal_bills.php?group_id=<?= $order['group_id'] ?>&meal_id=<?= $order['meal_id'] ?>" 
                                       class="text-decoration-none">
                                        <i class="fas fa-receipt me-1"></i>View Bill Images
                                    </a>
                                </p>
                            <?php endif; ?>

                            <?php
                            if (!empty($order['payment_id'])) {
                                if ((int)$order['verified'] === 1) {
                                    echo '<span class="badge bg-success mb-3">Paid</span>';
                                } elseif ((int)$order['rejected'] === 1) {
                                    echo '<span class="badge bg-danger mb-3">Payment Rejected - Please Retry</span>';
                            ?>
                                    <a href="payment_method.php?order_id=<?= urlencode($order['order_id']) ?>" class="btn btn-success w-100 mt-auto">
                                        💳 Pay Now
                                    </a>
                                <?php
                                } else {
                                    echo '<span class="badge bg-info text-dark mb-3">Awaiting Confirmation</span>';
                                }
                            } else {
                                echo '<span class="badge bg-warning text-dark mb-3">Pending Payment</span>';
                                ?>
                                <a href="payment_method.php?order_id=<?= urlencode($order['order_id']) ?>" class="btn btn-success w-100 mt-auto">
                                    💳 Pay Now
                                </a>
                            <?php
                            }
                            ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center mt-4 flex-wrap">
                    <?php
                    $queryParams = $_GET;
                    foreach (range(1, $totalPages) as $i):
                        $queryParams['page'] = $i;
                        $link = htmlspecialchars($_SERVER['PHP_SELF']) . '?' . http_build_query($queryParams);
                    ?>
                        <li class="page-item <?= $page === $i ? 'active' : '' ?>">
                            <a class="page-link" href="<?= $link ?>"><?= $i ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>

    <?php else: ?>
        <p class="alert alert-info text-center">
            You have no pending orders at this time. All paid or no orders made.
        </p>
    <?php endif; ?>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>