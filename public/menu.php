<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Fetch orders with user info
$stmt = $pdo->prepare("
    SELECT o.id AS order_id,
           o.dish_name,
           o.price,
           u.username,
           o.status
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    ORDER BY o.created_at DESC, u.username ASC
");
$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Menu / Orders";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <h2>Menu / Orders</h2>

    <?php if ($orders): ?>
        <table class="table table-bordered align-middle">
            <thead>
                <tr>
                    <th>Dish Name</th>
                    <th>Price</th>
                    <th>User</th>
                    <th>Payment Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td><?= htmlspecialchars($order['dish_name']) ?></td>
                        <td><?= number_format($order['price'], 2) ?></td>
                        <td><?= htmlspecialchars($order['username'] ?? '—') ?></td>
                        <td>
                            <?php
                                switch (strtolower($order['status'])) {
                                    case 'paid':
                                        echo '<span class="badge bg-success">Paid</span>';
                                        break;
                                    case 'pending':
                                        echo '<span class="badge bg-warning text-dark">Pending</span>';
                                        break;
                                    case 'cancelled':
                                        echo '<span class="badge bg-secondary">Cancelled</span>';
                                        break;
                                    default:
                                        echo '<span class="badge bg-secondary">Unknown</span>';
                                        break;
                                }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p class="text-muted">No orders found.</p>
    <?php endif; ?>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
