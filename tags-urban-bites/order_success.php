<?php
// order_success.php
require_once 'config/app_config.php';

$orderId = $_GET['order_id'] ?? 0;
$orderNumber = $_GET['order_number'] ?? '';

if (!$orderId) {
    header('Location: index.php');
    exit;
}

$conn = getDB();
$stmt = $conn->prepare("
    SELECT o.*, c.full_name, c.phone, c.email
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    WHERE o.id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: index.php');
    exit;
}

// Get order items
$itemsStmt = $conn->prepare("
    SELECT oi.*, mi.image_url
    FROM order_items oi
    LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
    WHERE oi.order_id = ?
");
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #ff4757;
            --accent: #ffa502;
            --dark: #2f3542;
            --darker: #1e272e;
            --light: #f1f2f6;
            --gradient: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
        }
        body {
            font-family: 'Inter', sans-serif;
            background: var(--darker);
            color: var(--light);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .success-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 30px;
            padding: 3rem;
            max-width: 600px;
            width: 100%;
            text-align: center;
        }
        .success-icon {
            width: 100px;
            height: 100px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            font-size: 3rem;
            color: white;
        }
        .order-number {
            background: rgba(255, 71, 87, 0.1);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            display: inline-block;
            margin: 1rem 0;
            border: 1px solid rgba(255, 71, 87, 0.2);
        }
        .payment-status {
            padding: 1rem;
            border-radius: 15px;
            margin: 2rem 0;
        }
        .status-pending {
            background: rgba(255, 165, 2, 0.1);
            border: 1px solid #ffa502;
        }
        .status-completed {
            background: rgba(38, 222, 129, 0.1);
            border: 1px solid #26de81;
        }
        .btn-home {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 50px;
            text-decoration: none;
            display: inline-block;
            margin-top: 1rem;
            transition: all 0.3s;
        }
        .btn-home:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 71, 87, 0.3);
            color: white;
        }
    </style>
</head>
<body>
    <div class="success-card">
        <div class="success-icon">
            <i class="bi bi-check-lg"></i>
        </div>
        
        <h2 class="mb-3">Order Placed Successfully!</h2>
        <p class="text-gray mb-4">Thank you for your order. We'll notify you when it's ready.</p>
        
        <div class="order-number">
            <i class="bi bi-receipt me-2"></i>
            Order #<?php echo htmlspecialchars($order['order_number']); ?>
        </div>
        
        <div class="payment-status status-<?php echo $order['payment_status']; ?>">
            <?php if ($order['payment_status'] === 'completed'): ?>
                <i class="bi bi-check-circle-fill text-success fs-1 mb-3"></i>
                <h4>Payment Successful!</h4>
                <p class="mb-0">MPESA Receipt: <?php echo htmlspecialchars($order['mpesa_receipt']); ?></p>
            <?php elseif ($order['payment_status'] === 'pending'): ?>
                <i class="bi bi-hourglass-split text-warning fs-1 mb-3"></i>
                <h4>Payment Pending</h4>
                <p class="mb-2">Please check your phone to complete the M-PESA payment.</p>
                <div class="spinner-border text-warning mt-2" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-3 small" id="statusMessage">Waiting for payment confirmation...</p>
            <?php else: ?>
                <i class="bi bi-exclamation-triangle-fill text-danger fs-1 mb-3"></i>
                <h4>Payment Failed</h4>
                <p class="mb-0">Please try again or contact support.</p>
            <?php endif; ?>
        </div>
        
        <div class="order-summary mt-4">
            <h5>Order Summary</h5>
            <div class="text-start mt-3">
                <?php foreach ($items as $item): ?>
                <div class="d-flex justify-content-between mb-2">
                    <span><?php echo $item['quantity']; ?>x <?php echo htmlspecialchars($item['item_name']); ?></span>
                    <span class="text-primary">KES <?php echo number_format($item['subtotal'], 2); ?></span>
                </div>
                <?php endforeach; ?>
                <hr class="border-secondary">
                <div class="d-flex justify-content-between fw-bold">
                    <span>Total</span>
                    <span class="text-primary">KES <?php echo number_format($order['total_amount'], 2); ?></span>
                </div>
            </div>
        </div>
        
        <a href="index.php" class="btn-home">
            <i class="bi bi-house me-2"></i>Back to Home
        </a>
    </div>
    
    <?php if ($order['payment_status'] === 'pending'): ?>
    <script>
        // Poll for payment status
        function checkPaymentStatus() {
            fetch('api/check_payment_status.php?order_id=<?php echo $orderId; ?>')
                .then(response => response.json())
                .then(data => {
                    if (data.completed) {
                        document.querySelector('.payment-status').className = 'payment-status status-completed';
                        document.querySelector('.payment-status').innerHTML = `
                            <i class="bi bi-check-circle-fill text-success fs-1 mb-3"></i>
                            <h4>Payment Successful!</h4>
                            <p class="mb-0">MPESA Receipt: ${data.mpesa_receipt}</p>
                        `;
                        document.getElementById('statusMessage').textContent = 'Payment confirmed!';
                    } else {
                        setTimeout(checkPaymentStatus, 3000);
                    }
                })
                .catch(() => {
                    setTimeout(checkPaymentStatus, 5000);
                });
        }
        
        // Start checking after 5 seconds
        setTimeout(checkPaymentStatus, 5000);
    </script>
    <?php endif; ?>
</body>
</html>