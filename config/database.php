<?php
// Enhanced environment loader with fallbacks
function loadEnv($path) {
    if (!file_exists($path)) {
        return false;
    }
    
    try {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return false;
        }
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0) {
                continue;
            }
            
            if (strpos($line, '=') !== false) {
                list($name, $value) = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value);
                
                if (!empty($name) && !array_key_exists($name, $_ENV)) {
                    $_ENV[$name] = $value;
                }
            }
        }
        return true;
    } catch (Exception $e) {
        error_log("Failed to load .env file: " . $e->getMessage());
        return false;
    }
}

// Try to load .env file, continue with defaults if it fails
$envLoaded = loadEnv(__DIR__ . '/.env');

// Database configuration with fallbacks for production
// Check if we're on production server (awardspace/atwebpages)
$isProduction = (
    strpos($_SERVER['HTTP_HOST'] ?? '', 'atwebpages.com') !== false ||
    strpos($_SERVER['HTTP_HOST'] ?? '', 'awardspace.') !== false ||
    strpos(__DIR__, '/srv/disk') !== false
);

if ($isProduction) {
    // Production database settings for awardspace
    $host = $_ENV['DB_HOST'] ?? 'fdb1034.awardspace.net';
    $db = $_ENV['DB_NAME'] ?? '4669016_khunmaem';
    $user = $_ENV['DB_USER'] ?? '4669016_khunmaem';
    $pass = $_ENV['DB_PASS'] ?? 'fWtbU@-95EJYF+!3';
} else {
    // Local development settings
    $host = $_ENV['DB_HOST'] ?? 'localhost';
    $db = $_ENV['DB_NAME'] ?? 'khruakhunmaem_paytrack';
    $user = $_ENV['DB_USER'] ?? 'root';
    $pass = $_ENV['DB_PASS'] ?? '';
}

$charset = 'utf8mb4';

// Data Source Name (DSN)
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

// PDO options for better error handling and security
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_TIMEOUT            => 30,
];

// Add SSL options for production if needed
if ($isProduction) {
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    $options[PDO::MYSQL_ATTR_SSL_CA] = null;
}

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    
    // Test the connection
    $pdo->query('SELECT 1');
    
} catch (\PDOException $e) {
    // Enhanced error logging
    $errorMsg = "Database connection failed";
    $debugInfo = "";
    
    if ($isProduction) {
        error_log("Production DB Error: " . $e->getMessage() . " | Host: $host | DB: $db | User: $user");
    } else {
        $debugInfo = " | Error: " . $e->getMessage() . " | Host: $host | DB: $db";
        error_log("Local DB Error: " . $e->getMessage());
    }
    
    // Show different messages based on environment
    $debug = ($_ENV['APP_DEBUG'] ?? 'false') === 'true' || !$isProduction;
    
    if ($debug) {
        throw new \PDOException($errorMsg . $debugInfo, (int)$e->getCode());
    } else {
        // In production, show generic error but log details
        throw new \PDOException($errorMsg . ". Please check server configuration.", 500);
    }
}
