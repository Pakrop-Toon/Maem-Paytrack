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
    echo "Access denied. Only the group owner can edit this meal.";
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $meal_date = $_POST['meal_date'] ?? '';
    $meal_time = $_POST['meal_time'] ?? '';

    if ($meal_date && $meal_time) {
        $meal_datetime = date('Y-m-d H:i:s', strtotime("$meal_date $meal_time"));

        $update = $pdo->prepare("UPDATE group_meals SET meal_datetime = ? WHERE id = ?");
        $update->execute([$meal_datetime, $meal_id]);

        header("Location: meals.php?group_id={$meal['group_id']}&updated=1");
        exit;
    } else {
        $error = "Please provide both date and time.";
    }
}

// Extract date and time separately for form default values
$meal_date_val = date('Y-m-d', strtotime($meal['meal_datetime']));
$meal_time_val = date('H:i', strtotime($meal['meal_datetime']));

?>

<?php include_once __DIR__ . '/../app/views/layouts/header.php'; ?>

<div class="container py-4">
    <h2>Edit Meal for Group: <?= htmlspecialchars($meal['group_name']) ?></h2>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" class="row g-3">
        <div class="col-md-6">
            <label for="meal_date" class="form-label">Meal Date</label>
            <input type="date" id="meal_date" name="meal_date" value="<?= $meal_date_val ?>" class="form-control" required>
        </div>
        <div class="col-md-6">
            <label for="meal_time" class="form-label">Meal Time</label>
            <input type="time" id="meal_time" name="meal_time" value="<?= $meal_time_val ?>" class="form-control" required>
        </div>

        <div class="col-12">
            <button type="submit" class="btn btn-primary">Update Meal</button>
            <a href="meals.php?group_id=<?= $meal['group_id'] ?>" class="btn btn-secondary ms-2">Cancel</a>
        </div>
    </form>
</div>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
