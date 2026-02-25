<?php
// mpesa/stk_push.php
require_once '../config/app_config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid method']);
    exit;
}

if (!is_logged_in()) {
    echo json_encode(['success' => false, 'error' => 'User not logged in']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$phone = $data['phone'] ?? '';
$cart = $data['cart'] ?? [];

if (empty($phone) || empty($cart)) {
    echo json_encode(['success' => false, 'error' => 'Invalid payment details']);
    exit;
}

// Calculate totals
$subtotal = array_sum(array_map(fn($item) => $item['price'] * $item['quantity'], $cart));
$tax = $subtotal * TAX_RATE;
$total = $subtotal + $tax;

// M-Pesa Configuration
$shortCode = '174379'; // Lipa Na M-Pesa Online
$passkey = 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919';
$callbackUrl = 'https://yourdomain.com/mpesa/callback.php';

// Get credentials from environment or config
$consumerKey = getenv('MPESA_CONSUMER_KEY') ?: 'YOUR_CONSUMER_KEY';
$consumerSecret = getenv('MPESA_CONSUMER_SECRET') ?: 'YOUR_CONSUMER_SECRET';

// Get Access Token
$credentials = base64_encode($consumerKey . ':' . $consumerSecret);
$tokenUrl = 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';

$ch = curl_init($tokenUrl);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . $credentials]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$tokenResponse = curl_exec($ch);
curl_close($ch);

$tokenData = json_decode($tokenResponse, true);
$accessToken = $tokenData['access_token'] ?? '';

if (empty($accessToken)) {
    echo json_encode(['success' => false, 'error' => 'Failed to get access token']);
    exit;
}

// Generate timestamp and password
$timestamp = date('YmdHis');
$password = base64_encode($shortCode . $passkey . $timestamp);

// Generate order number
$orderNumber = 'ORD-' . time() . '-' . rand(1000, 9999);

// STK Push Request
$stkUrl = 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest';
$stkData = [
    'BusinessShortCode' => $shortCode,
    'Password' => $password,
    'Timestamp' => $timestamp,
    'TransactionType' => 'CustomerPayBillOnline',
    'Amount' => round($total),
    'PartyA' => $phone,
    'PartyB' => $shortCode,
    'PhoneNumber' => $phone,
    'CallBackURL' => $callbackUrl,
    'AccountReference' => $orderNumber,
    'TransactionDesc' => 'Payment for Tag\'s Urban Bites'
];

$ch = curl_init($stkUrl);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'Content-Type: application/json'
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($stkData));
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$responseData = json_decode($response, true);

if ($httpCode === 200 && isset($responseData['ResponseCode']) && $responseData['ResponseCode'] === '0') {
    try {
        $userId = $_SESSION['user_id'];
        
        // Create order in database
        $orderStmt = $pdo->prepare("INSERT INTO orders 
            (user_id, order_number, total_amount, subtotal, tax_amount, status, payment_method, mpesa_phone, mpesa_checkout_id) 
            VALUES (?, ?, ?, ?, ?, 'pending', 'mpesa', ?, ?)");
        $orderStmt->execute([$userId, $orderNumber, $total, $subtotal, $tax, $phone, $responseData['CheckoutRequestID']]);
        
        $orderId = $pdo->lastInsertId();
        
        // Insert order items
        $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id, menu_item_id, item_name, quantity, price, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($cart as $item) {
            $itemSubtotal = $item['price'] * $item['quantity'];
            $itemStmt->execute([$orderId, $item['id'], $item['name'], $item['quantity'], $item['price'], $itemSubtotal]);
        }
        
        // Clear cart
        $clearStmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
        $clearStmt->execute([$userId]);
        
        echo json_encode([
            'success' => true,
            'message' => 'STK Push sent. Check your phone.',
            'order_number' => $orderNumber,
            'order_id' => $orderId,
            'amount' => $total
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Failed to create order: ' . $e->getMessage()]);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'STK Push failed',
        'message' => $responseData['errorMessage'] ?? 'Unknown error'
    ]);
}
?>