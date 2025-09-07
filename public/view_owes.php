<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$meal_id = isset($_GET['meal_id']) ? (int)$_GET['meal_id'] : 0; // optional, can ignore if not filtering by meal
$user_id = $_SESSION['user_id'];

if ($group_id <= 0) {
    echo "Invalid group.";
    exit;
}

// Fetch group info
$stmt = $pdo->prepare("SELECT group_name FROM `groups` WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$group) {
    echo "Group not found.";
    exit;
}

// Fetch user info for all members in group
$stmt = $pdo->prepare("
    SELECT u.id, u.username
    FROM group_members gm
    JOIN users u ON gm.user_id = u.id
    WHERE gm.group_id = ?
    ORDER BY u.username ASC
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch orders with dish info and user info, optionally filtered by meal
$sql = "
    SELECT go.user_id, u.username, gmi.dish_name, gmi.price, go.status
    FROM group_orders go
    JOIN group_menu_items gmi ON go.group_menu_item_id = gmi.id
    JOIN users u ON go.user_id = u.id
    WHERE gmi.group_id = ?
";

$params = [$group_id];

if ($meal_id > 0) {
    $sql .= " AND gmi.group_meal_id = ?";
    $params[] = $meal_id;
}

$sql .= " ORDER BY u.username, gmi.dish_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate total owed per user (only unpaid or pending orders)
$totals = [];
foreach ($orders as $order) {
    // Customize which statuses count as owing money
    if (strtolower($order['status']) !== 'paid') {
        if (!isset($totals[$order['user_id']])) {
            $totals[$order['user_id']] = 0;
        }
        $totals[$order['user_id']] += $order['price'];
    }
}

// Calculate total price of all orders regardless of status
$totalPrice = 0;
foreach ($orders as $order) {
    $totalPrice += $order['price'];
}

$meal_datetime = null;
if ($meal_id > 0) {
    $stmt = $pdo->prepare("SELECT meal_datetime FROM group_meals WHERE id = ? AND group_id = ?");
    $stmt->execute([$meal_id, $group_id]);
    $meal = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($meal) {
        $meal_datetime = $meal['meal_datetime'];
    }
}

function getStatusBadgeClass($status)
{
    return match (strtolower($status)) {
        'paid' => 'bg-success',
        'cancelled' => 'bg-danger',
        'pending' => 'bg-warning text-dark',
        default => 'bg-secondary',
    };
}

$pageTitle = "Who Owes What - " . htmlspecialchars($group['group_name']);
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <h2 class="mb-3">Who Owes What in <?= htmlspecialchars($group['group_name']) ?></h2>

    <?php if ($meal_datetime): ?>
        <p>For Meal on: <?= date('Y-m-d H:i', strtotime($meal_datetime)) ?></p>
    <?php endif; ?>

    <?php if (empty($orders)): ?>
        <p>No orders found.</p>
    <?php else: ?>

        <p><strong>Total Price of All Orders:</strong> <?= number_format($totalPrice, 2) ?> ฿</p>

        <div class="table-responsive mb-4">
            <table class="table table-bordered table-hover">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th>Dish</th>
                        <th>Price (฿)</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><?= htmlspecialchars($order['username']) ?></td>
                            <td><?= htmlspecialchars($order['dish_name']) ?></td>
                            <td><?= number_format($order['price'], 2) ?></td>
                            <td>
                                <span class="badge <?= getStatusBadgeClass($order['status']) ?>">
                                    <?= htmlspecialchars($order['status']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h4>Total Amount Owed</h4>
        <ul class="list-group mb-3">
            <?php foreach ($totals as $userId => $amount): ?>
                <?php
                $username = '';
                foreach ($members as $m) {
                    if ($m['id'] == $userId) {
                        $username = $m['username'];
                        break;
                    }
                }
                ?>
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <strong><?= htmlspecialchars($username) ?></strong>
                    <span><?= number_format($amount, 2) ?> ฿</span>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php $grandTotal = array_sum($totals); ?>

        <h4>Grand Total Amount Owed</h4>
        <p class="fs-5 fw-bold"><?= number_format($grandTotal, 2) ?> ฿</p>

    <?php endif; ?>

    <div class="mt-3 d-flex flex-column flex-sm-row gap-2">
        <a href="meals.php?group_id=<?= $group_id ?>" class="btn btn-secondary flex-fill flex-sm-grow-0">Meal List</a>
        <a href="show_groups.php" class="btn btn-secondary flex-fill flex-sm-grow-0">View Groups</a>
    </div>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
