<?php
// api/get_reviews.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

try {
    // Get approved reviews with customer info
    $stmt = $pdo->prepare("
        SELECT 
            r.id,
            r.rating,
            r.comment,
            r.created_at,
            c.full_name,
            o.order_number
        FROM reviews r
        JOIN customers c ON r.customer_id = c.id
        JOIN orders o ON r.order_id = o.id
        WHERE r.status = 'approved'
        ORDER BY r.created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $reviews = $stmt->fetchAll();
    
    // Get average rating
    $avgStmt = $pdo->query("SELECT AVG(rating) as avg_rating, COUNT(*) as count FROM reviews WHERE status = 'approved'");
    $avgData = $avgStmt->fetch();
    
    // Get rating distribution
    $distStmt = $pdo->query("
        SELECT rating, COUNT(*) as count 
        FROM reviews 
        WHERE status = 'approved' 
        GROUP BY rating 
        ORDER BY rating DESC
    ");
    $distribution = $distStmt->fetchAll();
    
    // Format reviews
    foreach ($reviews as &$review) {
        $review['created_at_formatted'] = date('M d, Y', strtotime($review['created_at']));
        $review['full_name'] = substr($review['full_name'], 0, 1) . '***'; // Privacy
        $review['rating'] = intval($review['rating']);
    }
    
    echo json_encode([
        'success' => true,
        'reviews' => $reviews,
        'average_rating' => number_format($avgData['avg_rating'] ?? 4.8, 1),
        'total_reviews' => $avgData['count'] ?? 0,
        'distribution' => $distribution
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'reviews' => [],
        'average_rating' => '4.8',
        'total_reviews' => 0
    ]);
}
?>