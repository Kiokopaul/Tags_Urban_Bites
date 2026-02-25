<?php
// manager/api/get_transactions.php
header('Content-Type: application/json');
require_once '../../config/app_config.php';

// Check if user is logged in and has manager role
if (!is_logged_in() || !has_role('manager')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = getDB();

// Get last 20 transactions
try {
    $stmt = $conn->query("
        SELECT 
            o.id,
            o.order_number,
            o.total_amount,
            o.payment_status,
            o.payment_method,
            o.mpesa_receipt,
            o.created_at,
            c.full_name as customer_name,
            c.phone as customer_phone,
            COUNT(oi.id) as item_count,
            GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR ', ') as items_summary
        FROM orders o
        LEFT JOIN customers c ON o.customer_id = c.id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        WHERE o.payment_status IN ('completed', 'pending', 'failed')
        GROUP BY o.id
        ORDER BY o.created_at DESC
        LIMIT 20
    ");
    
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format data for display
    foreach ($transactions as &$t) {
        $t['time_formatted'] = date('h:i A', strtotime($t['created_at']));
        $t['date_formatted'] = date('M d', strtotime($t['created_at']));
        $t['amount_formatted'] = 'KES ' . number_format($t['total_amount'], 2);
        $t['status_badge'] = $t['payment_status'];
        $t['items_short'] = strlen($t['items_summary'] ?? '') > 30 
            ? substr($t['items_summary'], 0, 30) . '...' 
            : ($t['items_summary'] ?? 'N/A');
    }
    
    echo json_encode([
        'success' => true,
        'transactions' => $transactions,
        'count' => count($transactions),
        'timestamp' => time()
    ]);
    
} catch (PDOException $e) {
    error_log("Get transactions error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load transactions'
    ]);
}
?>