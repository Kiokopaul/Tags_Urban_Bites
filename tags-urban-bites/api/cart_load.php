<?php
// api/cart_load.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

if (!is_customer_logged_in()) {
    echo json_encode(['success' => false, 'items' => []]);
    exit;
}

$customerId = $_SESSION['customer_id'];

try {
    $stmt = $pdo->prepare("
        SELECT c.menu_item_id, c.quantity, m.name, m.price, m.image_url 
        FROM cart c 
        JOIN menu_items m ON c.menu_item_id = m.id 
        WHERE c.customer_id = ? AND m.available = 1
    ");
    $stmt->execute([$customerId]);
    $items = $stmt->fetchAll();
    
    $cartItems = [];
    foreach ($items as $item) {
        $cartItems[] = [
            'id' => $item['menu_item_id'],
            'name' => $item['name'],
            'price' => floatval($item['price']),
            'quantity' => intval($item['quantity']),
            'image_url' => $item['image_url']
        ];
    }
    
    echo json_encode(['success' => true, 'items' => $cartItems]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'items' => [], 'error' => $e->getMessage()]);
}
?>