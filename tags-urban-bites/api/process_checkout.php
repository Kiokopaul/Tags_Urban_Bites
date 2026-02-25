<?php
// api/process_checkout.php
header('Content-Type: application/json');
require_once '../config/app_config.php';
require_once '../mpesa/MpesaAPI.php';

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['cart']) || empty($input['cart']) || !isset($input['phone'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request data']);
    exit;
}

$cart = $input['cart'];
$phone = $input['phone'];
$customerId = $_SESSION['customer_id'] ?? null;

if (!$customerId) {
    echo json_encode(['success' => false, 'message' => 'Please login to continue']);
    exit;
}

$conn = getDB();

try {
    $conn->beginTransaction();
    
    // Calculate totals
    $subtotal = 0;
    foreach ($cart as $item) {
        $subtotal += $item['price'] * $item['quantity'];
    }
    $tax = $subtotal * TAX_RATE;
    $total = $subtotal + $tax;
    
    // Generate unique order number
    $orderNumber = 'ORD-' . strtoupper(uniqid()) . '-' . date('Ymd');
    
    // Insert order
    $stmt = $conn->prepare("
        INSERT INTO orders (
            order_number, customer_id, total_amount, status, 
            payment_method, payment_status, created_at
        ) VALUES (?, ?, ?, 'pending', 'mpesa', 'pending', NOW())
    ");
    $stmt->execute([$orderNumber, $customerId, $total]);
    $orderId = $conn->lastInsertId();
    
    // Insert order items
    $itemStmt = $conn->prepare("
        INSERT INTO order_items (order_id, menu_item_id, item_name, quantity, price, subtotal)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    
    foreach ($cart as $item) {
        $itemSubtotal = $item['price'] * $item['quantity'];
        $itemStmt->execute([
            $orderId,
            $item['id'],
            $item['name'],
            $item['quantity'],
            $item['price'],
            $itemSubtotal
        ]);
    }
    
    // Log activity
    log_activity($customerId, 'order_placed', "Order #$orderNumber placed");
    
    $conn->commit();
    
    // Initialize M-Pesa STK Push
    $mpesa = new MpesaAPI();
    $accountRef = substr('ORDER ' . $orderNumber, 0, 12);
    
    $result = $mpesa->stkPush(
        $phone,
        $total,
        $accountRef,
        'Food Payment - ' . $orderNumber
    );
    
    if ($result['success']) {
        // Store transaction reference
        $updateStmt = $conn->prepare("
            UPDATE orders 
            SET mpesa_receipt = ?, notes = ? 
            WHERE id = ?
        ");
        $updateStmt->execute([
            $result['checkout_request_id'],
            json_encode(['merchant_request_id' => $result['merchant_request_id']]),
            $orderId
        ]);
        
        echo json_encode([
            'success' => true,
            'message' => 'STK Push sent to your phone. Please enter PIN to complete payment.',
            'order_id' => $orderId,
            'order_number' => $orderNumber,
            'checkout_request_id' => $result['checkout_request_id']
        ]);
    } else {
        // Order created but payment failed
        echo json_encode([
            'success' => false,
            'message' => 'Order created but payment failed: ' . $result['message'],
            'order_id' => $orderId,
            'order_number' => $orderNumber,
            'payment_failed' => true
        ]);
    }
    
} catch (Exception $e) {
    $conn->rollBack();
    error_log("Checkout error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to process order: ' . $e->getMessage()
    ]);
}
?>