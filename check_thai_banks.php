<?php
require_once 'config/database.php';

try {
    echo "Thai Banks Table Structure:\n";
    $stmt = $pdo->query('DESCRIBE thai_banks');
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $column) {
        echo $column['Field'] . ' - ' . $column['Type'] . "\n";
    }
    
    echo "\nSample Data:\n";
    $stmt = $pdo->query('SELECT * FROM thai_banks LIMIT 5');
    $banks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($banks as $bank) {
        print_r($bank);
    }
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage();
}
?>
