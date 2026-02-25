<?php
// api/orders_history.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

if (!is_customer_logged_in()) {
    echo json_encode(['success' => false, 'error' => 'Customer not logged in', 'orders' => []]);
    exit;
}

$customerId = $_SESSION['customer_id'];

try {
    $stmt = $pdo->prepare("
        SELECT 
            o.id, 
            o.order_number, 
            o.total_amount, 
            o.subtotal, 
            o.tax_amount,
            o.status, 
            o.payment_status, 
            o.payment_method, 
            o.mpesa_receipt, 
            o.created_at,
            o.completed_at,
            o.reviewed,
            (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count,
            (SELECT COUNT(*) FROM reviews WHERE order_id = o.id AND customer_id = ?) as has_review
        FROM orders o 
        WHERE o.customer_id = ? 
        ORDER BY o.created_at DESC 
        LIMIT 50
    ");
    $stmt->execute([$customerId, $customerId]);
    $orders = $stmt->fetchAll();
    
    // Get order items for each order
    foreach ($orders as &$order) {
        $itemsStmt = $pdo->prepare("
            SELECT item_name, quantity, price, subtotal 
            FROM order_items 
            WHERE order_id = ?
        ");
        $itemsStmt->execute([$order['id']]);
        $order['items'] = $itemsStmt->fetchAll();
        
        // Get review if exists
        $reviewStmt = $pdo->prepare("
            SELECT rating, comment, created_at 
            FROM reviews 
            WHERE order_id = ? AND customer_id = ?
        ");
        $reviewStmt->execute([$order['id'], $customerId]);
        $order['review'] = $reviewStmt->fetch();
        
        // Format dates
        $order['created_at_formatted'] = date('M d, Y H:i', strtotime($order['created_at']));
        $order['total_amount'] = floatval($order['total_amount']);
    }
    
    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'count' => count($orders)
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'error' => 'Failed to load orders', 
        'message' => $e->getMessage(),
        'orders' => []
    ]);
}
?>