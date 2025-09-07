<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$meal_id = isset($_GET['meal_id']) ? (int)$_GET['meal_id'] : 0;
$dish_id = isset($_GET['dish_id']) ? (int)$_GET['dish_id'] : 0;
$user_id = $_SESSION['user_id'];

if ($group_id <= 0 || $meal_id <= 0 || $dish_id <= 0) {
    header('Location: groups.php');
    exit;
}

// Check if current user is the owner of the group
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$role = $stmt->fetchColumn();

if ($role !== 'owner') {
    echo "Access denied. Only the group owner can edit menu items.";
    exit;
}

// Verify dish belongs to this group and meal
$stmt = $pdo->prepare("SELECT * FROM group_menu_items WHERE id = ? AND group_id = ? AND group_meal_id = ?");
$stmt->execute([$dish_id, $group_id, $meal_id]);
$dish = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$dish) {
    echo "Dish not found or does not belong to this group/meal.";
    exit;
}

// Fetch group info for title
$stmt = $pdo->prepare("SELECT group_name FROM `groups` WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    echo "Group not found.";
    exit;
}

// Fetch meal info for title
$stmt = $pdo->prepare("SELECT * FROM group_meals WHERE id = ? AND group_id = ?");
$stmt->execute([$meal_id, $group_id]);
$meal = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$meal) {
    echo "Meal not found.";
    exit;
}

// Fetch group members
$stmt = $pdo->prepare("
    SELECT u.id, u.username 
    FROM group_members gm 
    JOIN users u ON gm.user_id = u.id 
    WHERE gm.group_id = ? 
    ORDER BY u.username ASC
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch existing orders for this dish (user ids)
$stmt = $pdo->prepare("SELECT user_id FROM group_orders WHERE group_menu_item_id = ?");
$stmt->execute([$dish_id]);
$existing_orders = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch members who have already paid for this dish
$paidStmt = $pdo->prepare("
    SELECT user_id 
    FROM group_orders 
    WHERE group_menu_item_id = ? AND status = 'Paid'
");
$paidStmt->execute([$dish_id]);
$paid_members = $paidStmt->fetchAll(PDO::FETCH_COLUMN);

// Handle form submission (update dish and orders)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dish_name = trim($_POST['dish_name'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $member_ids = isset($_POST['member_ids']) && is_array($_POST['member_ids']) ? array_map('intval', $_POST['member_ids']) : [];

    $errors = [];

    if (!$dish_name) {
        $errors[] = "Dish name is required.";
    }
    if ($price <= 0) {
        $errors[] = "Price must be greater than zero.";
    }

    if (empty($errors)) {
        // Update dish details
        $stmt = $pdo->prepare("UPDATE group_menu_items SET dish_name = ?, price = ? WHERE id = ? AND group_id = ? AND group_meal_id = ?");
        $stmt->execute([$dish_name, $price, $dish_id, $group_id, $meal_id]);

        // Combine posted members and paid members to ensure paid members remain selected
        $final_member_ids = array_unique(array_merge($member_ids, $paid_members));

        // Find member_ids to remove (in existing_orders but NOT in final_member_ids)
        $to_remove = array_diff($existing_orders, $final_member_ids);
        if ($to_remove) {
            $placeholders = implode(',', array_fill(0, count($to_remove), '?'));
            $delete_stmt = $pdo->prepare("DELETE FROM group_orders WHERE group_menu_item_id = ? AND user_id IN ($placeholders)");
            $delete_stmt->execute(array_merge([$dish_id], $to_remove));
        }

        // Find member_ids to add (in final_member_ids but NOT in existing_orders)
        $to_add = array_diff($final_member_ids, $existing_orders);
        if ($to_add) {
            $insert_stmt = $pdo->prepare("INSERT INTO group_orders (group_menu_item_id, user_id) VALUES (?, ?)");
            foreach ($to_add as $uid) {
                $insert_stmt->execute([$dish_id, $uid]);
            }
        }

        header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id");
        exit;
    }
}

$pageTitle = "Edit Dish - " . htmlspecialchars($dish['dish_name']) . " - " . htmlspecialchars($group['group_name']);
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <h2>Edit Dish for <?= htmlspecialchars($group['group_name']) ?> (Meal on <?= date('Y-m-d H:i', strtotime($meal['meal_datetime'])) ?>)</h2>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" class="mb-4">
        <div class="mb-3">
            <label for="dish_name" class="form-label">Dish Name</label>
            <input type="text" id="dish_name" name="dish_name" class="form-control" required value="<?= htmlspecialchars($_POST['dish_name'] ?? $dish['dish_name']) ?>">
        </div>

        <div class="mb-3">
            <label for="price" class="form-label">Price (฿)</label>
            <input type="number" step="0.01" min="0" id="price" name="price" class="form-control" required value="<?= htmlspecialchars($_POST['price'] ?? $dish['price']) ?>">
        </div>

        <h5>Manage Orders (Select members who ordered this dish)</h5>
        <div style="max-height: 250px; overflow-y: auto; border: 1px solid #ddd; padding: 10px;">
            <?php foreach ($members as $member): 
                $is_checked = in_array($member['id'], $_POST['member_ids'] ?? $existing_orders) || in_array($member['id'], $paid_members);
                $is_disabled = in_array($member['id'], $paid_members);
            ?>
                <div class="form-check">
                    <input 
                        class="form-check-input" 
                        type="checkbox" 
                        name="member_ids[]" 
                        value="<?= $member['id'] ?>" 
                        id="member_<?= $member['id'] ?>" 
                        <?= $is_checked ? 'checked' : '' ?> 
                        <?= $is_disabled ? 'disabled' : '' ?>
                        title="<?= $is_disabled ? 'Member has already paid and cannot be unchecked' : '' ?>"
                    >
                    <label class="form-check-label" for="member_<?= $member['id'] ?>">
                        <?= htmlspecialchars($member['username']) ?>
                        <?php if ($is_disabled): ?>
                            <span class="text-success">(Paid)</span>
                        <?php endif; ?>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>

        <button type="submit" class="btn btn-primary mt-3">Save Changes</button>
        <a href="manage_menu.php?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>" class="btn btn-secondary mt-3 ms-2">Cancel</a>
    </form>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
