<?php
// staff/transactions.php
require_once '../config/app_config.php';

// Check if user is logged in and has staff role
if (!is_logged_in() || !has_role('staff')) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../index.php');
    exit;
}

$conn = getDB();

// Get filter parameters
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$dateTo = $_GET['date_to'] ?? date('Y-m-d');
$paymentStatus = $_GET['payment_status'] ?? '';

// Build query
$query = "
    SELECT 
        o.id,
        o.order_number,
        o.total_amount,
        o.payment_status,
        o.payment_method,
        o.mpesa_receipt,
        o.created_at,
        c.full_name as customer_name,
        c.phone as customer_phone,
        COUNT(oi.id) as item_count,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR ', ') as items_summary
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE DATE(o.created_at) BETWEEN ? AND ?
";

$params = [$dateFrom, $dateTo];

if ($paymentStatus) {
    $query .= " AND o.payment_status = ?";
    $params[] = $paymentStatus;
}

$query .= " GROUP BY o.id ORDER BY o.created_at DESC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get summary statistics
$summary = $conn->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
        COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as completed_count,
        COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed_count,
        COALESCE(AVG(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END), 0) as avg_transaction
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$summary->execute([$dateFrom, $dateTo]);
$stats = $summary->fetch(PDO::FETCH_ASSOC);

$staffName = $_SESSION['full_name'] ?? 'Staff';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transactions - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        body {
            background: #1e272e;
            color: #fff;
            font-family: 'Inter', sans-serif;
            padding: 20px;
        }
        .card {
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .btn-back {
            background: #ff4757;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            text-decoration: none;
            display: inline-block;
            margin-bottom: 20px;
        }
        .filter-card {
            background: rgba(255,255,255,0.02);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: rgba(255,255,255,0.02);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 10px;
            padding: 15px;
            height: 100%;
        }
        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
        }
        .table {
            color: #fff;
        }
        .payment-completed { color: #26de81; }
        .payment-pending { color: #ffa502; }
        .payment-failed { color: #ff4757; }
    </style>
</head>
<body>
    <a href="dashboard.php" class="btn-back">
        <i class="bi bi-arrow-left me-2"></i>Back to Dashboard
    </a>
    
    <h2 class="mb-4">
        <i class="bi bi-currency-exchange text-primary me-2"></i>
        Transaction History
    </h2>
    
    <!-- Summary Stats -->
    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="text-gray">Total Transactions</div>
                <div class="stat-value"><?php echo $stats['total_transactions']; ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="text-gray">Total Revenue</div>
                <div class="stat-value text-success">KES <?php echo number_format($stats['total_revenue'], 2); ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="text-gray">Average Transaction</div>
                <div class="stat-value text-info">KES <?php echo number_format($stats['avg_transaction'], 2); ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between">
                    <span class="text-gray">Completed</span>
                    <span class="text-success"><?php echo $stats['completed_count']; ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-gray">Pending</span>
                    <span class="text-warning"><?php echo $stats['pending_count']; ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-gray">Failed</span>
                    <span class="text-danger"><?php echo $stats['failed_count']; ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filter Card -->
    <div class="filter-card">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label">From Date</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo $dateFrom; ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">To Date</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo $dateTo; ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Payment Status</label>
                <select name="payment_status" class="form-control">
                    <option value="">All Status</option>
                    <option value="completed" <?php echo $paymentStatus == 'completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="pending" <?php echo $paymentStatus == 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="failed" <?php echo $paymentStatus == 'failed' ? 'selected' : ''; ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">Apply Filter</button>
            </div>
        </form>
    </div>
    
    <!-- Transactions Table -->
    <div class="card">
        <div class="table-responsive">
            <table class="table" id="transactionsTable">
                <thead>
                    <tr>
                        <th>Date & Time</th>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Status</th>
                        <th>Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td>
                            <?php echo date('M d, Y', strtotime($t['created_at'])); ?>
                            <br>
                            <small class="text-gray"><?php echo date('h:i A', strtotime($t['created_at'])); ?></small>
                        </td>
                        <td>#<?php echo $t['order_number']; ?></td>
                        <td>
                            <?php echo htmlspecialchars($t['customer_name'] ?? 'Guest'); ?>
                            <br>
                            <small class="text-gray"><?php echo htmlspecialchars($t['customer_phone'] ?? ''); ?></small>
                        </td>
                        <td>
                            <span class="badge bg-info"><?php echo $t['item_count']; ?> items</span>
                            <br>
                            <small class="text-gray"><?php echo $t['items_summary'] ?? ''; ?></small>
                        </td>
                        <td class="fw-bold text-success">KES <?php echo number_format($t['total_amount'], 2); ?></td>
                        <td>
                            <span class="badge bg-<?php echo $t['payment_method'] === 'mpesa' ? 'primary' : 'secondary'; ?>">
                                <?php echo strtoupper($t['payment_method'] ?? 'N/A'); ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-<?php 
                                echo $t['payment_status'] == 'completed' ? 'success' : 
                                    ($t['payment_status'] == 'pending' ? 'warning' : 'danger'); 
                            ?>">
                                <?php echo ucfirst($t['payment_status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($t['mpesa_receipt']): ?>
                                <small class="text-success"><?php echo $t['mpesa_receipt']; ?></small>
                            <?php else: ?>
                                <small class="text-gray">—</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#transactionsTable').DataTable({
                order: [[0, 'desc']],
                pageLength: 25
            });
        });
    </script>
</body>
</html>