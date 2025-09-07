<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$meal_id = isset($_GET['meal_id']) ? (int)$_GET['meal_id'] : 0;

if ($meal_id <= 0) {
    header('Location: meals_list.php'); // Adjust redirect
    exit;
}

// Fetch meal and group info
$stmt = $pdo->prepare("
    SELECT gm.*, g.id AS group_id, g.group_name 
    FROM group_meals gm 
    JOIN `groups` g ON gm.group_id = g.id
    WHERE gm.id = ?
");
$stmt->execute([$meal_id]);
$meal = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$meal) {
    echo "Meal not found.";
    exit;
}

// Check user is owner of the group for this meal
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$meal['group_id'], $user_id]);
$role = $stmt->fetchColumn();

if ($role !== 'owner') {
    echo "Access denied. Only the group owner can delete this meal.";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
        $pdo->beginTransaction();

        // Delete menu items linked to this meal first (assuming foreign keys)
        $delMenuItems = $pdo->prepare("DELETE FROM group_menu_items WHERE meal_id = ?");
        $delMenuItems->execute([$meal_id]);

        // Delete the meal
        $delMeal = $pdo->prepare("DELETE FROM group_meals WHERE id = ?");
        $delMeal->execute([$meal_id]);

        $pdo->commit();

        header("Location: meals_list.php?group_id={$meal['group_id']}&deleted=1");
        exit;
    } else {
        header("Location: meals_list.php?group_id={$meal['group_id']}");
        exit;
    }
}

?>

<?php include_once __DIR__ . '/../app/views/layouts/header.php'; ?>

<div class="container py-4">
    <h2>Delete Meal</h2>

    <p>Are you sure you want to delete the meal for group <strong><?= htmlspecialchars($meal['group_name']) ?></strong> scheduled at <strong><?= htmlspecialchars($meal['meal_date']) ?></strong>?</p>
    <p>This action <strong>cannot</strong> be undone.</p>

    <form method="post" action="">
        <button type="submit" name="confirm" value="yes" class="btn btn-danger">Yes, Delete Meal</button>
        <a href="meals_list.php?group_id=<?= $meal['group_id'] ?>" class="btn btn-secondary ms-2">Cancel</a>
    </form>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
