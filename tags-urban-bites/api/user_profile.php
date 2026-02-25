<?php
// api/user_profile.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

if (!is_customer_logged_in()) {
    echo json_encode(['error' => 'Customer not logged in']);
    exit;
}

$customerId = $_SESSION['customer_id'];

try {
    // Get customer info
    $stmt = $pdo->prepare("SELECT id, full_name, email, phone, loyalty_points, total_orders, total_reviews, average_rating, created_at FROM customers WHERE id = ?");
    $stmt->execute([$customerId]);
    $customer = $stmt->fetch();
    
    if (!$customer) {
        echo json_encode(['error' => 'Customer not found']);
        exit;
    }
    
    // Get order count
    $orderCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ?");
    $orderCount->execute([$customerId]);
    $totalOrders = $orderCount->fetchColumn();
    
    // Get review count
    $reviewCount = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE customer_id = ?");
    $reviewCount->execute([$customerId]);
    $totalReviews = $reviewCount->fetchColumn();
    
    // Calculate loyalty points (1 point per 100 KES spent)
    $pointsStmt = $pdo->prepare("SELECT SUM(total_amount) FROM orders WHERE customer_id = ? AND payment_status = 'completed'");
    $pointsStmt->execute([$customerId]);
    $totalSpent = $pointsStmt->fetchColumn() ?? 0;
    $loyaltyPoints = floor($totalSpent / 100);
    
    echo json_encode([
        'success' => true,
        'full_name' => $customer['full_name'],
        'email' => $customer['email'],
        'phone' => $customer['phone'],
        'member_since' => date('M Y', strtotime($customer['created_at'])),
        'total_orders' => $totalOrders,
        'review_count' => $totalReviews,
        'loyalty_points' => $loyaltyPoints,
        'total_spent' => floatval($totalSpent),
        'average_rating' => number_format($customer['average_rating'] ?? 0, 1)
    ]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to load profile', 'message' => $e->getMessage()]);
}
?>