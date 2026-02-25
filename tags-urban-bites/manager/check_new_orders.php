<?php
// manager/api/check_new_orders.php
header('Content-Type: application/json');
require_once '../../config/app_config.php';

if (!is_logged_in() || !has_role('manager')) {
    echo json_encode(['success' => false]);
    exit;
}

$conn = getDB();

// Get last order timestamp from request
$lastCheck = $_GET['last_check'] ?? 0;

try {
    // Count new orders since last check
    $stmt = $conn->prepare("
        SELECT COUNT(*) as new_count 
        FROM orders 
        WHERE UNIX_TIMESTAMP(created_at) > ?
    ");
    $stmt->execute([$lastCheck]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get total active orders
    $activeStmt = $conn->query("
        SELECT COUNT(*) as active_count 
        FROM orders 
        WHERE status IN ('pending', 'preparing', 'ready')
    ");
    $activeResult = $activeStmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'new_orders' => (int)$result['new_count'],
        'active_orders' => (int)$activeResult['active_count'],
        'timestamp' => time()
    ]);
    
} catch (PDOException $e) {
    error_log("Check new orders error: " . $e->getMessage());
    echo json_encode(['success' => false]);
}
?>