<?php
/**
 * Standalone Database Configuration
 * This file provides a direct database connection without dependencies
 * Use this as a backup if the main config fails
 */

// Direct production configuration for atwebpages.com
$isProduction = (
    strpos($_SERVER['HTTP_HOST'] ?? '', 'atwebpages.com') !== false ||
    strpos($_SERVER['HTTP_HOST'] ?? '', 'awardspace.') !== false ||
    strpos(__DIR__, '/srv/disk') !== false ||
    strpos($_SERVER['SERVER_NAME'] ?? '', 'maempaytrack') !== false
);

if ($isProduction) {
    // Production database settings
    $host = 'fdb1034.awardspace.net';
    $db = '4669016_khunmaem';
    $user = '4669016_khunmaem';
    $pass = 'fWtbU@-95EJYF+!3';
    $debug = false;
} else {
    // Local development settings
    $host = 'localhost';
    $db = 'khruakhunmaem_paytrack';
    $user = 'root';
    $pass = '';
    $debug = true;
}

$charset = 'utf8mb4';
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_TIMEOUT            => 30,
];

if ($isProduction) {
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
}

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    $errorMsg = "Database connection failed";
    
    if ($debug) {
        throw new \PDOException($errorMsg . ": " . $e->getMessage(), (int)$e->getCode());
    } else {
        error_log("DB Error: " . $e->getMessage() . " | Host: $host | DB: $db");
        throw new \PDOException($errorMsg . ". Please contact support.", 500);
    }
}