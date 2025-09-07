<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$user_id = $_SESSION['user_id'];

if ($group_id <= 0) {
    header('Location: groups.php');
    exit;
}

// Check if current user is the owner of the group
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$role = $stmt->fetchColumn();

if ($role !== 'owner') {
    echo "Access denied. Only the group owner can manage meals.";
    exit;
}

// Handle delete meal request
if (isset($_GET['delete_meal_id'])) {
    $delete_meal_id = (int)$_GET['delete_meal_id'];

    $stmt = $pdo->prepare("SELECT id FROM group_meals WHERE id = ? AND group_id = ?");
    $stmt->execute([$delete_meal_id, $group_id]);
    if ($stmt->fetch()) {
        $pdo->prepare("DELETE FROM group_meals WHERE id = ?")->execute([$delete_meal_id]);
        header("Location: meals.php?group_id=$group_id");
        exit;
    } else {
        echo "Meal not found or does not belong to this group.";
        exit;
    }
}

// Fetch group info
$stmt = $pdo->prepare("SELECT group_name FROM `groups` WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$group) {
    echo "Group not found.";
    exit;
}

// Pagination setup
$itemsPerPage = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $itemsPerPage;

// Count total meals for pagination
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM group_meals WHERE group_id = ?");
$countStmt->execute([$group_id]);
$totalMeals = $countStmt->fetchColumn();
$totalPages = ceil($totalMeals / $itemsPerPage);

// Fetch paginated meals
$stmt = $pdo->prepare("SELECT * FROM group_meals WHERE group_id = ? ORDER BY id DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $group_id, PDO::PARAM_INT);
$stmt->bindValue(2, $itemsPerPage, PDO::PARAM_INT);
$stmt->bindValue(3, $offset, PDO::PARAM_INT);
$stmt->execute();
$meals = $stmt->fetchAll(PDO::FETCH_ASSOC);

$dishCountStmt = $pdo->prepare("SELECT COUNT(*) FROM group_menu_items WHERE group_meal_id = ?");
$ordersCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM group_orders go
    INNER JOIN group_menu_items gmi ON go.group_menu_item_id = gmi.id
    WHERE gmi.group_meal_id = ?
");

// Prepare check member count query
$memberCountStmt = $pdo->prepare("SELECT COUNT(*) FROM group_members WHERE group_id = ?");

// Prepare unpaid orders query joining with group_menu_items
$unpaidOrdersStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM group_orders go
    INNER JOIN group_menu_items gmi ON go.group_menu_item_id = gmi.id
    WHERE gmi.group_meal_id = ? AND go.status != 'Paid'
");

$statusOptions = [
    '' => 'All',
    'no_dishes' => 'No dishes added',
    'no_members' => 'No members added',
    'pending_payment' => 'Pending Payment',
    'all_paid' => 'All Paid',
    'incomplete_orders' => 'Incomplete Orders',
];

// Get filter status from GET request (or other source)
$filterStatus = isset($_GET['status']) ? $_GET['status'] : '';

// Prepare count queries once
$dishCountStmt = $pdo->prepare("SELECT COUNT(*) FROM group_menu_items WHERE group_meal_id = ?");
$ordersCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM group_orders go
    INNER JOIN group_menu_items gmi ON go.group_menu_item_id = gmi.id
    WHERE gmi.group_meal_id = ?
");
$zeroOrderDishStmt = $pdo->prepare("
    SELECT COUNT(*) FROM group_menu_items gmi
    LEFT JOIN group_orders go ON go.group_menu_item_id = gmi.id
    WHERE gmi.group_meal_id = ? AND go.id IS NULL
");
$unpaidOrdersStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM group_orders go
    INNER JOIN group_menu_items gmi ON go.group_menu_item_id = gmi.id
    WHERE gmi.group_meal_id = ? AND go.status != 'Paid'
");

// Filter meals by status
$filteredMeals = [];
foreach ($meals as $meal) {
    $mealId = $meal['id'];

    $dishCountStmt->execute([$mealId]);
    $dishCount = $dishCountStmt->fetchColumn();

    $ordersCountStmt->execute([$mealId]);
    $ordersCount = $ordersCountStmt->fetchColumn();

    $zeroOrderDishStmt->execute([$mealId]);
    $dishesWithNoOrders = $zeroOrderDishStmt->fetchColumn();

    $unpaidOrdersStmt->execute([$mealId]);
    $unpaidCount = $unpaidOrdersStmt->fetchColumn();

    // Determine meal status key
    if ($dishCount == 0) {
        $mealStatusKey = 'no_dishes';
    } elseif ($ordersCount == 0) {
        $mealStatusKey = 'no_members';
    } elseif ($dishesWithNoOrders > 0) {
        $mealStatusKey = 'incomplete_orders';
    } elseif ($unpaidCount > 0) {
        $mealStatusKey = 'pending_payment';
    } else {
        $mealStatusKey = 'all_paid';
    }

    // Add meal if filter matches or filter is empty (all)
    if ($filterStatus === '' || $filterStatus === $mealStatusKey) {
        // You can add these keys back to the meal array if needed
        $meal['mealStatusKey'] = $mealStatusKey;
        $filteredMeals[] = $meal;
    }
}

$pageTitle = "Manage Meals - " . htmlspecialchars($group['group_name']);
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
    /* Keep table layout on larger screens */
    @media (min-width: 577px) {

        .meal-table td,
        .meal-table th {
            white-space: nowrap;
        }
    }

    /* Mobile: Convert table to card view */
    @media (max-width: 576px) {
        table.meal-table thead {
            display: none;
        }

        table.meal-table tbody tr {
            display: block;
            margin-bottom: 1rem;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 0.5rem;
        }

        table.meal-table tbody td {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.4rem 0;
            border-bottom: 1px solid #eee;
        }

        table.meal-table tbody td:last-child {
            border-bottom: none;
        }

        table.meal-table tbody td::before {
            content: attr(data-label);
            font-weight: bold;
            flex: 1;
            margin-right: 0.5rem;
            color: #555;
        }

        /* Make buttons stack */
        .btn-group-sm.flex-wrap .btn {
            flex: 1 0 48%;
            margin-bottom: 0.4rem;
        }
    }

    /* Badge styles */
    .badge-no-members {
        background-color: #e25822;
        color: white;
        font-size: 0.75rem;
        padding: 0.3em 0.6em;
    }

    /* Pagination touch size */
    .pagination .page-link {
        min-width: 36px;
        text-align: center;
    }
</style>

<div class="container py-4">
    <h2 class="mb-4 text-center text-md-start">Meals for <?= htmlspecialchars($group['group_name']) ?></h2>

    <a href="create_meal.php?group_id=<?= $group_id ?>" class="btn btn-primary mb-3 w-100 w-md-auto">
        Create New Meal
    </a>

    <!-- Status Filter Form -->
    <form method="get" class="mb-3 d-flex flex-wrap align-items-center gap-2">
        <input type="hidden" name="group_id" value="<?= htmlspecialchars($group_id) ?>">
        <label for="statusFilter" class="form-label mb-0">Filter by Status:</label>
        <select name="status" id="statusFilter" class="form-select w-auto">
            <?php foreach ($statusOptions as $key => $label): ?>
                <option value="<?= $key ?>" <?= $key === $filterStatus ? 'selected' : '' ?>>
                    <?= htmlspecialchars($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
    </form>

    <?php if ($filteredMeals): ?>
        <div class="table-responsive">
            <table class="table table-striped align-middle table-sm meal-table">
                <thead class="table-dark">
                    <tr>
                        <th>Meal Date & Time</th>
                        <th>Status</th>
                        <th class="text-center" style="min-width: 260px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filteredMeals as $meal):
                        $dishCountStmt->execute([$meal['id']]);
                        $dishCount = $dishCountStmt->fetchColumn();

                        $ordersCountStmt->execute([$meal['id']]);
                        $ordersCount = $ordersCountStmt->fetchColumn();

                        // New: Count dishes with zero orders
                        $zeroOrderDishStmt = $pdo->prepare("
                            SELECT COUNT(*) FROM group_menu_items gmi
                            LEFT JOIN group_orders go ON go.group_menu_item_id = gmi.id
                            WHERE gmi.group_meal_id = ? AND go.id IS NULL
                        ");
                        $zeroOrderDishStmt->execute([$meal['id']]);
                        $dishesWithNoOrders = $zeroOrderDishStmt->fetchColumn();

                        if ($dishCount == 0) {
                            $mealStatus = 'No dishes added';
                            $badgeClass = 'bg-danger';
                        } elseif ($ordersCount == 0) {
                            $mealStatus = 'No members added';
                            $badgeClass = 'badge-no-members';
                        } else {
                            $unpaidOrdersStmt->execute([$meal['id']]);
                            $unpaidCount = $unpaidOrdersStmt->fetchColumn();
                            if ($unpaidCount > 0) {
                                $mealStatus = 'Pending Payment';
                                $badgeClass = 'bg-warning text-dark';
                            } else {
                                $mealStatus = 'All Paid';
                                $badgeClass = 'bg-success';
                            }
                        }
                    ?>
                        <tr>
                            <td data-label="Meal Date & Time">
                                <?= date('Y-m-d H:i', strtotime($meal['meal_datetime'])) ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge <?= $badgeClass ?>"><?= $mealStatus ?></span>
                                <?php if ($dishesWithNoOrders > 0): ?>
                                    <span class="ms-2" title="Some dishes have no members added yet">⚠️</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Actions" class="text-center">
                                <div class="btn-group btn-group-sm flex-wrap" role="group">
                                    <a href="edit_meal.php?group_id=<?= $group_id ?>&meal_id=<?= $meal['id'] ?>"
                                        class="btn btn-warning btn-action">Edit</a>
                                    <a href="meals.php?group_id=<?= $group_id ?>&delete_meal_id=<?= $meal['id'] ?>"
                                        class="btn btn-danger btn-action"
                                        onclick="return confirm('Delete this meal?')">Delete</a>
                                    <a href="manage_menu.php?group_id=<?= $group_id ?>&meal_id=<?= $meal['id'] ?>"
                                        class="btn btn-primary btn-action">Menu</a>
                                    <a href="view_owes.php?group_id=<?= $group_id ?>&meal_id=<?= $meal['id'] ?>"
                                        class="btn btn-info btn-action text-white">Owes</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <nav>
                <ul class="pagination justify-content-center">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                            <a class="page-link" href="?group_id=<?= $group_id ?>&page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        <?php endif; ?>

    <?php else: ?>
        <p class="text-center">No meals created yet.</p>
    <?php endif; ?>

    <div class="mt-3 text-center text-md-start">
        <a href="group_detail.php?group_id=<?= $group_id ?>" class="btn btn-secondary w-100 w-md-auto">
            Back to Group Details
        </a>
    </div>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>