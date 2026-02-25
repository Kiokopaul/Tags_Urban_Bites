<?php
// api/update_order_status.php
require_once '../config/app_config.php';
require_role(['staff', 'manager', 'admin']);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$orderId = intval($data['order_id'] ?? 0);
$status = $data['status'] ?? '';

if ($orderId <= 0 || empty($status)) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

$validStatuses = ['pending', 'processing', 'completed', 'cancelled'];
if (!in_array($status, $validStatuses)) {
    echo json_encode(['success' => false, 'error' => 'Invalid status']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW() 
                           " . ($status === 'completed' ? ", completed_at = NOW()" : "") . "
                           WHERE id = ?");
    $stmt->execute([$status, $orderId]);
    
    // Log activity
    $logStmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
    $logStmt->execute([$_SESSION['user_id'], 'order_status_update', "Order #{$orderId} status changed to {$status}", $_SERVER['REMOTE_ADDR'] ?? '']);
    
    echo json_encode(['success' => true, 'message' => 'Order status updated']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>