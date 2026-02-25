<?php
// api/check_payment_status.php
header('Content-Type: application/json');
require_once '../config/app_config.php';

$orderId = $_GET['order_id'] ?? 0;

if (!$orderId) {
    echo json_encode(['success' => false, 'message' => 'Order ID required']);
    exit;
}

$conn = getDB();

$stmt = $conn->prepare("
    SELECT status, payment_status, mpesa_receipt 
    FROM orders 
    WHERE id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if ($order) {
    echo json_encode([
        'success' => true,
        'status' => $order['status'],
        'payment_status' => $order['payment_status'],
        'mpesa_receipt' => $order['mpesa_receipt'],
        'completed' => $order['payment_status'] === 'completed'
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Order not found']);
}
?>