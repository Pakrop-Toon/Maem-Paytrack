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

// Check if current user is owner of the group
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$role = $stmt->fetchColumn();

if ($role !== 'owner') {
    echo "Access denied. Only group owners can create meals.";
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $meal_datetime = $_POST['meal_datetime'] ?? '';

    if (!$meal_datetime || !strtotime($meal_datetime)) {
        $error = "Please provide a valid date and time.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO group_meals (group_id, meal_datetime) VALUES (?, ?)");
        $stmt->execute([$group_id, $meal_datetime]);
        $meal_id = $pdo->lastInsertId();

        header("Location: manage_menu.php?meal_id=$meal_id&group_id=$group_id");
        exit;
    }
}

// Default current datetime for input value
$default_datetime = date('Y-m-d\TH:i');

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <title>Create Meal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body>
    <div class="container py-4">
        <h2 class="mb-4">Create New Meal</h2>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" class="mb-3">
            <div class="mb-3">
                <label for="meal_datetime" class="form-label">Meal Date & Time</label>
                <input
                    type="datetime-local"
                    id="meal_datetime"
                    name="meal_datetime"
                    class="form-control"
                    value="<?= htmlspecialchars($default_datetime) ?>"
                    required>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-primary flex-grow-1 flex-md-grow-0">Create Meal</button>
                <a href="group_detail.php?group_id=<?= $group_id ?>" class="btn btn-secondary flex-grow-1 flex-md-grow-0 text-center">Cancel</a>
            </div>
        </form>
    </div>
</body>

</html>