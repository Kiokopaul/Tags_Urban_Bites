<?php
// config/database.php

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'tags_urban_bites');
define('DB_USER', 'kiokopaul');   
define('DB_PASS', 'Kiokop@2006!');           
define('DB_CHARSET', 'utf8mb4');

try {
    // First check if MySQL is available
    $testConn = @new PDO("mysql:host=" . DB_HOST, DB_USER, DB_PASS);
    
    // Check if database exists, if not create it
    $stmt = $testConn->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '" . DB_NAME . "'");
    if (!$stmt->fetch()) {
        // Create database
        $testConn->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET " . DB_CHARSET . " COLLATE " . DB_CHARSET . "_unicode_ci");
        error_log("Database " . DB_NAME . " created");
    }
    
    // Create PDO connection with database
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false
    ];
    
    $conn = new PDO($dsn, DB_USER, DB_PASS, $options);
    
    // Test connection
    $conn->query("SELECT 1");
    
} catch (PDOException $e) {
    // Log the full error
    error_log("Database connection failed: " . $e->getMessage());
    
    // Create a more user-friendly error message
    $error_message = "Database connection failed. ";
    
    switch ($e->getCode()) {
        case 1045:
            $error_message .= "Access denied. Check username/password.";
            break;
        case 1049:
            $error_message .= "Database doesn't exist. Run setup_database.php first.";
            break;
        case 2002:
            $error_message .= "Can't connect to MySQL. Make sure XAMPP MySQL is running.";
            break;
        default:
            $error_message .= $e->getMessage();
    }
    
    // Don't die in production, but show error in development
    if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
        die($error_message);
    } else {
        // In production, just log and show generic message
        die("Database connection error. Please try again later.");
    }
}
?>