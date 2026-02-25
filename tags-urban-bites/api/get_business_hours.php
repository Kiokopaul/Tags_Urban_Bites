<?php
// api/get_business_hours.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

try {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'business_hours'");
    $stmt->execute();
    $hours = $stmt->fetchColumn();
    
    if (!$hours) {
        $hours = 'Mon-Fri: 8AM-10PM, Sat: 9AM-11PM, Sun: 10AM-9PM';
    }
    
    echo json_encode([
        'success' => true,
        'hours' => $hours
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'hours' => 'Contact us for business hours'
    ]);
}
?>