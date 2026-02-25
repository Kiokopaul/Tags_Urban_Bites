<?php
// mpesa/callback.php
require_once __DIR__ . '/../config/app_config.php';

// Get callback data
$callbackData = json_decode(file_get_contents('php://input'), true);

// Log callback for debugging
$logFile = __DIR__ . '/../logs/mpesa_callback.log';
$logDir = dirname($logFile);
if (!is_dir($logDir)) {
    mkdir($logDir, 0777, true);
}
file_put_contents($logFile, date('Y-m-d H:i:s') . " - " . json_encode($callbackData) . PHP_EOL, FILE_APPEND);

// Process the callback
if (isset($callbackData['Body']['stkCallback'])) {
    $callback = $callbackData['Body']['stkCallback'];
    
    $checkoutRequestID = $callback['CheckoutRequestID'];
    $resultCode = $callback['ResultCode'];
    $resultDesc = $callback['ResultDesc'];
    
    $conn = getDB();
    
    // Find the order with this checkout request ID
    $stmt = $conn->prepare("SELECT id FROM orders WHERE mpesa_receipt = ?");
    $stmt->execute([$checkoutRequestID]);
    $order = $stmt->fetch();
    
    if ($order) {
        if ($resultCode == 0) {
            // Payment successful
            $metadata = $callback['CallbackMetadata']['Item'];
            $mpesaReceiptNumber = '';
            $transactionDate = '';
            $phoneNumber = '';
            
            foreach ($metadata as $item) {
                if ($item['Name'] == 'MpesaReceiptNumber') {
                    $mpesaReceiptNumber = $item['Value'];
                } elseif ($item['Name'] == 'TransactionDate') {
                    $transactionDate = $item['Value'];
                } elseif ($item['Name'] == 'PhoneNumber') {
                    $phoneNumber = $item['Value'];
                }
            }
            
            // Update order
            $updateStmt = $conn->prepare("
                UPDATE orders 
                SET payment_status = 'completed', 
                    status = 'confirmed',
                    mpesa_receipt = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $updateStmt->execute([$mpesaReceiptNumber, $order['id']]);
            
            // Log activity
            log_activity(null, 'payment_completed', "Payment received for order #{$order['id']}: $mpesaReceiptNumber");
            
        } else {
            // Payment failed
            $updateStmt = $conn->prepare("
                UPDATE orders 
                SET payment_status = 'failed',
                    notes = CONCAT(IFNULL(notes, ''), ' Payment failed: ', ?)
                WHERE id = ?
            ");
            $updateStmt->execute([$resultDesc, $order['id']]);
            
            log_activity(null, 'payment_failed', "Payment failed for order #{$order['id']}: $resultDesc");
        }
    }
}

// Respond to Safaricom
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Success']);
?>