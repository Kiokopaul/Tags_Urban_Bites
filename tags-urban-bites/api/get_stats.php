<?php
// api/get_stats.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

try {
    // Get menu items count
    $menuCount = $pdo->query("SELECT COUNT(*) FROM menu_items WHERE available = 1")->fetchColumn();
    
    // Get today's orders count
    $orderCount = $pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    
    // Get average rating from reviews
    $avgStmt = $pdo->query("SELECT AVG(rating), COUNT(*) FROM reviews WHERE status = 'approved'");
    $avgData = $avgStmt->fetch(PDO::FETCH_NUM);
    $avgRating = $avgData[0] ? number_format($avgData[0], 1) : '4.8';
    $totalReviews = $avgData[1] ?? 0;
    
    // Get total customers
    $customerCount = $pdo->query("SELECT COUNT(*) FROM customers WHERE status = 'active'")->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'menu_items' => $menuCount,
        'daily_orders' => $orderCount,
        'avg_rating' => $avgRating . '★',
        'total_reviews' => $totalReviews,
        'total_customers' => $customerCount
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'menu_items' => 12,
        'daily_orders' => 0,
        'avg_rating' => '4.8★',
        'total_reviews' => 0,
        'total_customers' => 0
    ]);
}
?>