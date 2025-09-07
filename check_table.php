<?php
require_once 'config/database.php';
try {
    echo "group_meal_bills table structure:\n";
    $stmt = $pdo->query('DESCRIBE group_meal_bills');
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach($columns as $col) {
        echo $col['Field'] . ' - ' . $col['Type'] . ' - ' . $col['Null'] . ' - ' . $col['Default'] . "\n";
    }
} catch(Exception $e) {
    echo 'Error: ' . $e->getMessage();
}
?>
