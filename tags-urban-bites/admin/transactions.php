<?php
// admin/transactions.php
require_once '../config/app_config.php';
require_role('admin');

$conn = getDB();

// Get date filter
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

// Get all transactions with filters
$stmt = $conn->prepare("
    SELECT 
        o.*,
        c.full_name as customer_name,
        c.phone as customer_phone,
        c.email as customer_email,
        u.full_name as processed_by,
        COUNT(oi.id) as item_count
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE DATE(o.created_at) BETWEEN ? AND ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute([$dateFrom, $dateTo]);
$transactions = $stmt->fetchAll();

// Get summary statistics
$summary = $conn->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
        COALESCE(SUM(CASE WHEN payment_method = 'mpesa' AND payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as mpesa_revenue,
        COALESCE(SUM(CASE WHEN payment_method = 'cash' AND payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as cash_revenue,
        COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as completed_transactions,
        COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_transactions
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$summary->execute([$dateFrom, $dateTo]);
$stats = $summary->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transactions - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #ff4757;
            --accent: #ffa502;
            --dark: #2f3542;
            --darker: #1e272e;
            --light: #f1f2f6;
            --gray: #a4b0be;
            --gradient: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
        }
        body {
            background: var(--darker);
            color: var(--light);
            font-family: 'Inter', sans-serif;
        }
        .sidebar {
            min-height: 100vh;
            background: rgba(0,0,0,0.3);
            border-right: 1px solid rgba(255,71,87,0.1);
            padding: 1.5rem 1rem;
            position: fixed;
            width: 250px;
        }
        .main-content {
            margin-left: 250px;
            padding: 2rem;
        }
        .sidebar-brand {
            font-weight: 800;
            font-size: 1.25rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 2rem;
            display: block;
            text-decoration: none;
        }
        .sidebar .nav-link {
            color: var(--light) !important;
            border-radius: 10px;
            margin-bottom: 0.5rem;
            padding: 0.75rem 1rem !important;
            transition: all 0.3s;
            display: flex;
            align-items: center;
        }
        .sidebar .nav-link i {
            margin-right: 0.75rem;
            width: 20px;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: rgba(255,71,87,0.2);
            color: var(--primary) !important;
        }
        .content-card {
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 15px;
            padding: 1.5rem;
        }
        .stat-card {
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 15px;
            padding: 1.2rem;
        }
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .table-dark {
            --bs-table-bg: transparent;
            border-color: rgba(255,71,87,0.1);
        }
        .table-dark td, .table-dark th {
            border-color: rgba(255,71,87,0.1);
            padding: 1rem;
            vertical-align: middle;
        }
        .payment-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
        }
        .payment-completed { background: rgba(40, 167, 69, 0.2); color: #28a745; }
        .payment-pending { background: rgba(255, 193, 7, 0.2); color: #ffc107; }
        .payment-failed { background: rgba(220, 53, 69, 0.2); color: #dc3545; }
        .filter-card {
            background: rgba(255,255,255,0.02);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1.5rem;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <a href="../index.php" class="sidebar-brand">
            <i class="bi bi-fire me-2"></i>Admin Panel
        </a>
        
        <nav class="nav flex-column">
            <a class="nav-link" href="dashboard.php">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
            <a class="nav-link" href="customers.php">
                <i class="bi bi-people"></i>Customers
            </a>
            <a class="nav-link" href="menu_management.php">
                <i class="bi bi-menu-button-wide"></i>Menu Management
            </a>
            <a class="nav-link" href="staff_management.php">
                <i class="bi bi-person-badge"></i>Staff Management
            </a>
            <a class="nav-link" href="orders.php">
                <i class="bi bi-bag"></i>All Orders
            </a>
            <a class="nav-link active" href="transactions.php">
                <i class="bi bi-currency-exchange"></i>Transactions
            </a>
            <a class="nav-link" href="reports.php">
                <i class="bi bi-graph-up"></i>Reports
            </a>
            <a class="nav-link" href="activity_logs.php">
                <i class="bi bi-journal-text"></i>Activity Logs
            </a>
            <hr>
            <a class="nav-link" href="../index.php">
                <i class="bi bi-house"></i>Back to Site
            </a>
            <a class="nav-link text-danger" href="../auth/logout.php">
                <i class="bi bi-box-arrow-right"></i>Logout
            </a>
        </nav>
    </div>

    <div class="main-content">
        <h2 class="mb-4">Transaction History</h2>

        <!-- Date Filter -->
        <div class="filter-card">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo $dateFrom; ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo $dateTo; ?>" required>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn-urban w-100">Apply Filter</button>
                </div>
            </form>
        </div>

        <!-- Summary Stats -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($stats['total_transactions']); ?></div>
                    <div class="text-gray">Total Transactions</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value">KES <?php echo number_format($stats['total_revenue']); ?></div>
                    <div class="text-gray">Total Revenue</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($stats['completed_transactions']); ?></div>
                    <div class="text-gray">Completed</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($stats['pending_transactions']); ?></div>
                    <div class="text-gray">Pending</div>
                </div>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="content-card">
            <table id="transactionsTable" class="table table-dark table-hover">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Date & Time</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Amount</th>
                        <th>Payment Method</th>
                        <th>Status</th>
                        <th>MPESA Receipt</th>
                        <th>Processed By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td>
                            <span class="text-primary">#<?php echo htmlspecialchars($t['order_number']); ?></span>
                        </td>
                        <td>
                            <small><?php echo date('M d, Y H:i', strtotime($t['created_at'])); ?></small>
                        </td>
                        <td>
                            <div><?php echo htmlspecialchars($t['customer_name'] ?? 'Guest'); ?></div>
                            <small class="text-gray"><?php echo htmlspecialchars($t['customer_phone'] ?? ''); ?></small>
                        </td>
                        <td>
                            <span class="badge bg-info"><?php echo $t['item_count']; ?> items</span>
                        </td>
                        <td>
                            <span class="fw-bold text-primary">KES <?php echo number_format($t['total_amount'], 2); ?></span>
                        </td>
                        <td>
                            <span class="badge bg-secondary"><?php echo strtoupper($t['payment_method']); ?></span>
                        </td>
                        <td>
                            <span class="payment-badge payment-<?php echo $t['payment_status']; ?>">
                                <?php echo ucfirst($t['payment_status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($t['mpesa_receipt']): ?>
                                <span class="text-success"><?php echo $t['mpesa_receipt']; ?></span>
                            <?php else: ?>
                                <span class="text-gray">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small><?php echo htmlspecialchars($t['processed_by'] ?? 'System'); ?></small>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
        $(document).ready(function() {
            $('#transactionsTable').DataTable({
                pageLength: 25,
                order: [[1, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search transactions..."
                }
            });
        });
    </script>
</body>
</html>