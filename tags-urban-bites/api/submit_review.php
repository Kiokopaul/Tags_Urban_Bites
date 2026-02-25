<?php
// api/submit_review.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid method']);
    exit;
}

if (!is_customer_logged_in()) {
    echo json_encode(['success' => false, 'error' => 'Customer not logged in']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$orderId = intval($data['order_id'] ?? 0);
$rating = intval($data['rating'] ?? 0);
$comment = trim($data['comment'] ?? '');

if ($orderId <= 0 || $rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'error' => 'Invalid rating or order ID']);
    exit;
}

$customerId = $_SESSION['customer_id'];

try {
    // Verify order belongs to customer and is completed
    $stmt = $pdo->prepare("SELECT id, status, payment_status, reviewed FROM orders WHERE id = ? AND customer_id = ?");
    $stmt->execute([$orderId, $customerId]);
    $order = $stmt->fetch();
    
    if (!$order) {
        echo json_encode(['success' => false, 'error' => 'Order not found']);
        exit;
    }
    
    if ($order['status'] !== 'completed' || $order['payment_status'] !== 'completed') {
        echo json_encode(['success' => false, 'error' => 'Can only review completed and paid orders']);
        exit;
    }
    
    if ($order['reviewed']) {
        echo json_encode(['success' => false, 'error' => 'You have already reviewed this order']);
        exit;
    }
    
    // Insert review
    $insertStmt = $pdo->prepare("
        INSERT INTO reviews (order_id, customer_id, rating, comment, status, created_at) 
        VALUES (?, ?, ?, ?, 'approved', NOW())
    ");
    $insertStmt->execute([$orderId, $customerId, $rating, $comment]);
    
    // Mark order as reviewed
    $updateStmt = $pdo->prepare("UPDATE orders SET reviewed = 1 WHERE id = ?");
    $updateStmt->execute([$orderId]);
    
    // Update customer stats
    $statsStmt = $pdo->prepare("
        UPDATE customers 
        SET total_reviews = (SELECT COUNT(*) FROM reviews WHERE customer_id = ?),
            average_rating = (SELECT AVG(rating) FROM reviews WHERE customer_id = ?)
        WHERE id = ?
    ");
    $statsStmt->execute([$customerId, $customerId, $customerId]);
    
    // Log activity
    $logStmt = $pdo->prepare("INSERT INTO activity_logs (customer_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
    $logStmt->execute([$customerId, 'review_submit', "Submitted review for order #{$orderId}", $_SERVER['REMOTE_ADDR'] ?? '']);
    
    echo json_encode([
        'success' => true, 
        'message' => 'Review submitted successfully!',
        'review_id' => $pdo->lastInsertId()
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'error' => 'Failed to submit review', 
        'message' => $e->getMessage()
    ]);
}
?>