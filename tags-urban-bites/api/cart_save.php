<?php
// api/cart_save.php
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
$items = $data['items'] ?? [];
$customerId = $_SESSION['customer_id'];

try {
    $pdo->beginTransaction();
    
    // Clear existing cart
    $stmt = $pdo->prepare("DELETE FROM cart WHERE customer_id = ?");
    $stmt->execute([$customerId]);
    
    // Insert new cart items
    if (!empty($items)) {
        $stmt = $pdo->prepare("INSERT INTO cart (customer_id, menu_item_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)");
        foreach ($items as $item) {
            $stmt->execute([$customerId, $item['id'], $item['quantity']]);
        }
    }
    
    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Cart saved']);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>