<?php
// staff/dashboard.php
require_once '../config/app_config.php';

// Check if user is logged in and has staff role
if (!is_logged_in()) {
    $_SESSION['error'] = 'Please login to continue';
    header('Location: ../index.php');
    exit;
}

if (!has_role('staff')) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../index.php');
    exit;
}

$conn = getDB();

if (!$conn) {
    die("Database connection failed. Please check your database settings.");
}

// Get staff information
$staffId = $_SESSION['user_id'];
$staffName = $_SESSION['full_name'] ?? 'Staff';
$firstName = explode(' ', $staffName)[0];

// ============================================
// STAFF'S TODAY PERFORMANCE
// ============================================
$myStats = $conn->prepare("
    SELECT 
        COUNT(DISTINCT o.id) as orders_processed,
        COUNT(DISTINCT CASE WHEN o.status = 'completed' THEN o.id END) as orders_completed,
        COUNT(DISTINCT CASE WHEN o.status = 'pending' THEN o.id END) as pending_orders,
        COUNT(DISTINCT CASE WHEN o.status = 'preparing' THEN o.id END) as preparing_orders,
        COUNT(DISTINCT CASE WHEN o.status = 'ready' THEN o.id END) as ready_orders,
        COALESCE(SUM(CASE WHEN o.payment_status = 'completed' THEN o.total_amount ELSE 0 END), 0) as revenue_handled,
        COALESCE(AVG(TIMESTAMPDIFF(MINUTE, o.created_at, o.updated_at)), 0) as avg_processing_time
    FROM orders o
    WHERE o.user_id = ? AND DATE(o.created_at) = CURDATE()
");
$myStats->execute([$staffId]);
$myToday = $myStats->fetch(PDO::FETCH_ASSOC);

// ============================================
// TODAY'S ORDERS (All orders staff can see)
// ============================================
$todayOrders = $conn->prepare("
    SELECT 
        o.id,
        o.order_number,
        o.status,
        o.payment_status,
        o.total_amount,
        o.created_at,
        c.full_name as customer_name,
        c.phone as customer_phone,
        COUNT(oi.id) as item_count,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR ', ') as items_summary
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE DATE(o.created_at) = CURDATE()
    GROUP BY o.id
    ORDER BY 
        CASE o.status
            WHEN 'pending' THEN 1
            WHEN 'preparing' THEN 2
            WHEN 'ready' THEN 3
            WHEN 'completed' THEN 4
            ELSE 5
        END,
        o.created_at ASC
");
$todayOrders->execute();
$orders = $todayOrders->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// MY ASSIGNED ORDERS
// ============================================
$myOrders = $conn->prepare("
    SELECT 
        o.id,
        o.order_number,
        o.status,
        o.payment_status,
        o.total_amount,
        o.created_at,
        c.full_name as customer_name,
        c.phone as customer_phone,
        COUNT(oi.id) as item_count,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR '<br>') as items
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id = ? AND o.status IN ('pending', 'preparing', 'ready')
    GROUP BY o.id
    ORDER BY 
        CASE o.status
            WHEN 'pending' THEN 1
            WHEN 'preparing' THEN 2
            WHEN 'ready' THEN 3
        END,
        o.created_at ASC
");
$myOrders->execute([$staffId]);
$assignedOrders = $myOrders->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// AVAILABLE ORDERS TO CLAIM
// ============================================
$availableOrders = $conn->prepare("
    SELECT 
        o.id,
        o.order_number,
        o.status,
        o.total_amount,
        o.created_at,
        c.full_name as customer_name,
        COUNT(oi.id) as item_count,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR ', ') as items_summary
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id IS NULL AND o.status = 'pending'
    GROUP BY o.id
    ORDER BY o.created_at ASC
    LIMIT 10
");
$availableOrders->execute();
$available = $availableOrders->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// RECENT TRANSACTIONS (Staff can view)
// ============================================
$recentTransactions = $conn->prepare("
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
        COUNT(oi.id) as item_count
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.payment_status IS NOT NULL
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 10
");
$recentTransactions->execute();
$transactions = $recentTransactions->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// PAYMENT SUMMARY
// ============================================
$paymentSummary = $conn->prepare("
    SELECT 
        COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as completed_payments,
        COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_payments,
        COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed_payments,
        COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_collected,
        COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN total_amount ELSE 0 END), 0) as total_pending
    FROM orders
    WHERE DATE(created_at) = CURDATE()
");
$paymentSummary->execute();
$payments = $paymentSummary->fetch(PDO::FETCH_ASSOC);

// ============================================
// QUICK STATS
// ============================================
$stats = $conn->prepare("
    SELECT 
        (SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()) as total_today,
        (SELECT COUNT(*) FROM orders WHERE status = 'pending') as total_pending,
        (SELECT COUNT(*) FROM orders WHERE status = 'preparing') as total_preparing,
        (SELECT COUNT(*) FROM orders WHERE status = 'ready') as total_ready,
        (SELECT COUNT(*) FROM orders WHERE payment_status = 'completed' AND DATE(created_at) = CURDATE()) as today_payments
");
$stats->execute();
$globalStats = $stats->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- DataTables -->
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary: #ff4757;
            --primary-light: #ff6b81;
            --primary-dark: #ff3838;
            --accent: #ffa502;
            --success: #26de81;
            --danger: #ff4757;
            --warning: #ffa502;
            --info: #70a1ff;
            --dark: #2f3542;
            --darker: #1e272e;
            --light: #f1f2f6;
            --gray: #a4b0be;
            --gradient: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--darker);
            color: var(--light);
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            width: 280px;
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(255, 71, 87, 0.1);
            padding: 2rem 1.5rem;
            overflow-y: auto;
            z-index: 1000;
        }

        .sidebar-brand {
            font-size: 1.5rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 2rem;
            display: block;
            text-decoration: none;
        }

        .sidebar .nav-link {
            color: var(--light) !important;
            border-radius: 12px;
            margin-bottom: 0.5rem;
            padding: 0.875rem 1rem !important;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            text-decoration: none;
        }

        .sidebar .nav-link i {
            margin-right: 1rem;
            font-size: 1.2rem;
            width: 24px;
        }

        .sidebar .nav-link:hover {
            background: rgba(255, 71, 87, 0.1);
            transform: translateX(5px);
        }

        .sidebar .nav-link.active {
            background: var(--gradient);
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 2rem;
        }

        /* Header */
        .header {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 20px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
        }

        .welcome-text h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .date-badge {
            background: rgba(255, 71, 87, 0.1);
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            border: 1px solid rgba(255, 71, 87, 0.2);
        }

        /* Stat Cards */
        .stat-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            transition: all 0.3s ease;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            background: rgba(255, 71, 87, 0.1);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
        }

        .stat-icon i {
            font-size: 1.8rem;
            color: var(--primary);
        }

        .stat-label {
            color: var(--gray);
            font-size: 0.9rem;
            text-transform: uppercase;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.2;
            margin-bottom: 0.5rem;
        }

        /* Status Badges */
        .badge-status {
            padding: 0.35rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }

        .badge-pending { background: rgba(255, 165, 2, 0.2); color: #ffa502; border: 1px solid #ffa502; }
        .badge-preparing { background: rgba(112, 161, 255, 0.2); color: #70a1ff; border: 1px solid #70a1ff; }
        .badge-ready { background: rgba(38, 222, 129, 0.2); color: #26de81; border: 1px solid #26de81; }
        .badge-completed { background: rgba(32, 191, 107, 0.2); color: #20bf6b; border: 1px solid #20bf6b; }
        
        /* Payment Badges */
        .payment-badge {
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .payment-completed { background: rgba(38, 222, 129, 0.2); color: #26de81; border: 1px solid #26de81; }
        .payment-pending { background: rgba(255, 165, 2, 0.2); color: #ffa502; border: 1px solid #ffa502; }
        .payment-failed { background: rgba(255, 71, 87, 0.2); color: #ff4757; border: 1px solid #ff4757; }

        /* Table Card */
        .table-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .table {
            color: var(--light);
            margin-bottom: 0;
        }

        .table thead th {
            border-bottom: 2px solid rgba(255, 71, 87, 0.2);
            color: var(--gray);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .table td {
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
            vertical-align: middle;
        }

        /* Action Buttons */
        .action-btn {
            width: 35px;
            height: 35px;
            border-radius: 8px;
            border: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 0 0.25rem;
            background: rgba(255, 255, 255, 0.05);
            color: var(--light);
            transition: all 0.3s;
        }

        .action-btn:hover {
            background: var(--primary);
            color: white;
            transform: scale(1.1);
        }

        .btn-claim {
            background: rgba(38, 222, 129, 0.1);
            color: #26de81;
            border: 1px solid #26de81;
            padding: 0.3rem 1rem;
            border-radius: 50px;
            font-size: 0.8rem;
            transition: all 0.3s;
        }

        .btn-claim:hover {
            background: #26de81;
            color: white;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }

        .action-btn-large {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 12px;
            padding: 1rem;
            text-align: center;
            transition: all 0.3s;
            color: var(--light);
            text-decoration: none;
        }

        .action-btn-large:hover {
            border-color: var(--primary);
            transform: translateY(-3px);
            color: var(--primary);
        }

        .action-btn-large i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            display: block;
        }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="../index.php" class="sidebar-brand">
            <i class="bi bi-fire me-2"></i><?php echo APP_NAME; ?>
        </a>
        
        <div class="user-info mb-4 px-3">
            <div class="d-flex align-items-center">
                <div style="width: 45px; height: 45px; background: var(--gradient); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 1rem;">
                    <i class="bi bi-person fs-4 text-white"></i>
                </div>
                <div>
                    <div class="fw-bold"><?php echo htmlspecialchars($staffName); ?></div>
                    <small><span class="badge bg-info text-dark">Staff</span></small>
                </div>
            </div>
        </div>
        
        <nav class="nav flex-column">
            <a class="nav-link active" href="dashboard.php">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
            <a class="nav-link" href="my_orders.php">
                <i class="bi bi-bag"></i>My Orders
            </a>
            <a class="nav-link" href="kitchen.php">
                <i class="bi bi-egg-fried"></i>Kitchen View
            </a>
            <a class="nav-link" href="all_orders.php">
                <i class="bi bi-list-check"></i>All Orders
            </a>
            <a class="nav-link" href="transactions.php">
                <i class="bi bi-currency-exchange"></i>Transactions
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

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header d-flex justify-content-between align-items-center">
            <div class="welcome-text">
                <h1>Welcome, <?php echo htmlspecialchars($firstName); ?>! 👋</h1>
                <p class="text-gray mb-0">Here's your task overview for today</p>
            </div>
            <div class="date-badge">
                <i class="bi bi-calendar3 me-2"></i><?php echo date('l, F d, Y'); ?>
                <span class="ms-3 text-primary"><?php echo date('h:i A'); ?></span>
            </div>
        </div>

        <!-- My Performance Stats -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-bag-check"></i>
                    </div>
                    <div class="stat-label">My Orders Today</div>
                    <div class="stat-value"><?php echo $myToday['orders_processed'] ?? 0; ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <div class="stat-label">Completed</div>
                    <div class="stat-value"><?php echo $myToday['orders_completed'] ?? 0; ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-clock"></i>
                    </div>
                    <div class="stat-label">Avg Processing Time</div>
                    <div class="stat-value"><?php echo round($myToday['avg_processing_time'] ?? 0); ?> min</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                    <div class="stat-label">Revenue Handled</div>
                    <div class="stat-value">KES <?php echo number_format($myToday['revenue_handled'] ?? 0, 2); ?></div>
                </div>
            </div>
        </div>

        <!-- Global Stats & Payment Summary -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card" style="border-left: 4px solid #ffa502;">
                    <div class="stat-label">Total Pending</div>
                    <div class="stat-value text-warning"><?php echo $globalStats['total_pending'] ?? 0; ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card" style="border-left: 4px solid #70a1ff;">
                    <div class="stat-label">Total Preparing</div>
                    <div class="stat-value text-info"><?php echo $globalStats['total_preparing'] ?? 0; ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card" style="border-left: 4px solid #26de81;">
                    <div class="stat-label">Total Ready</div>
                    <div class="stat-value text-success"><?php echo $globalStats['total_ready'] ?? 0; ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card" style="border-left: 4px solid #ff4757;">
                    <div class="stat-label">Today's Orders</div>
                    <div class="stat-value text-primary"><?php echo $globalStats['total_today'] ?? 0; ?></div>
                </div>
            </div>
        </div>

        <!-- Payment Summary Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="stat-card" style="background: rgba(38, 222, 129, 0.05);">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-label">Today's Collections</div>
                            <div class="stat-value text-success">KES <?php echo number_format($payments['total_collected'] ?? 0, 2); ?></div>
                            <span class="badge bg-success"><?php echo $payments['completed_payments'] ?? 0; ?> payments</span>
                        </div>
                        <i class="bi bi-cash-stack fs-1 text-success"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card" style="background: rgba(255, 165, 2, 0.05);">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-label">Pending Collections</div>
                            <div class="stat-value text-warning">KES <?php echo number_format($payments['total_pending'] ?? 0, 2); ?></div>
                            <span class="badge bg-warning"><?php echo $payments['pending_payments'] ?? 0; ?> pending</span>
                        </div>
                        <i class="bi bi-hourglass-split fs-1 text-warning"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card" style="background: rgba(112, 161, 255, 0.05);">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-label">Success Rate</div>
                            <?php 
                            $totalPayments = ($payments['completed_payments'] ?? 0) + ($payments['pending_payments'] ?? 0) + ($payments['failed_payments'] ?? 0);
                            $successRate = $totalPayments > 0 ? round(($payments['completed_payments'] / $totalPayments) * 100) : 0;
                            ?>
                            <div class="stat-value text-info"><?php echo $successRate; ?>%</div>
                            <span class="badge bg-info"><?php echo $payments['failed_payments'] ?? 0; ?> failed</span>
                        </div>
                        <i class="bi bi-graph-up fs-1 text-info"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- My Assigned Orders -->
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="bi bi-bag-check text-primary me-2"></i>
                    My Active Orders
                </h5>
                <span class="badge bg-primary"><?php echo count($assignedOrders); ?> orders</span>
            </div>
            
            <?php if (empty($assignedOrders)): ?>
                <p class="text-gray text-center py-4">You have no active orders assigned</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Items</th>
                                <th>Amount</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th>Time</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assignedOrders as $order): ?>
                            <tr>
                                <td>#<?php echo $order['order_number']; ?></td>
                                <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></td>
                                <td>
                                    <span class="badge bg-info"><?php echo $order['item_count']; ?> items</span>
                                </td>
                                <td>KES <?php echo number_format($order['total_amount'], 2); ?></td>
                                <td>
                                    <span class="payment-badge payment-<?php echo $order['payment_status']; ?>">
                                        <?php echo ucfirst($order['payment_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?php echo $order['status']; ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('h:i A', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <?php if ($order['status'] == 'pending'): ?>
                                        <button class="action-btn" onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'preparing')" title="Start Preparing">
                                            <i class="bi bi-play-fill"></i>
                                        </button>
                                    <?php elseif ($order['status'] == 'preparing'): ?>
                                        <button class="action-btn" onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'ready')" title="Mark Ready">
                                            <i class="bi bi-check-circle"></i>
                                        </button>
                                    <?php elseif ($order['status'] == 'ready'): ?>
                                        <button class="action-btn" onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'completed')" title="Complete">
                                            <i class="bi bi-check-all"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Available Orders to Claim -->
        <?php if (!empty($available)): ?>
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="bi bi-bag-plus text-success me-2"></i>
                    Available Orders
                </h5>
                <span class="badge bg-success"><?php echo count($available); ?> available</span>
            </div>
            
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Amount</th>
                            <th>Time</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($available as $order): ?>
                        <tr>
                            <td>#<?php echo $order['order_number']; ?></td>
                            <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></td>
                            <td>
                                <span class="badge bg-info"><?php echo $order['item_count']; ?> items</span>
                                <br>
                                <small class="text-gray"><?php echo $order['items_summary'] ?? ''; ?></small>
                            </td>
                            <td>KES <?php echo number_format($order['total_amount'], 2); ?></td>
                            <td><?php echo date('h:i A', strtotime($order['created_at'])); ?></td>
                            <td>
                                <button class="btn-claim" onclick="claimOrder(<?php echo $order['id']; ?>)">
                                    <i class="bi bi-hand-index-thumb me-1"></i>Claim
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent Transactions -->
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="bi bi-currency-exchange text-success me-2"></i>
                    Recent Transactions
                </h5>
                <a href="transactions.php" class="btn btn-sm btn-outline-success">View All</a>
            </div>
            
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Time</th>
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
                        <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-gray py-4">No transactions found</td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $t): ?>
                            <tr>
                                <td>
                                    <small><?php echo date('h:i A', strtotime($t['created_at'])); ?></small>
                                    <br>
                                    <small class="text-gray"><?php echo date('M d', strtotime($t['created_at'])); ?></small>
                                </td>
                                <td>
                                    <span class="text-primary fw-bold">#<?php echo htmlspecialchars($t['order_number']); ?></span>
                                </td>
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($t['customer_name'] ?? 'Guest'); ?></div>
                                    <small class="text-gray"><?php echo htmlspecialchars($t['customer_phone'] ?? ''); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo $t['item_count']; ?> items</span>
                                </td>
                                <td>
                                    <span class="fw-bold text-success">KES <?php echo number_format($t['total_amount'], 2); ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $t['payment_method'] === 'mpesa' ? 'primary' : 'secondary'; ?>">
                                        <?php echo strtoupper($t['payment_method'] ?? 'N/A'); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="payment-badge payment-<?php echo $t['payment_status']; ?>">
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
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Today's All Orders -->
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="bi bi-calendar-day text-info me-2"></i>
                    Today's Orders
                </h5>
                <a href="all_orders.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-gray py-4">No orders today</td>
                        </tr>
                        <?php else: ?>
                            <?php foreach (array_slice($orders, 0, 5) as $order): ?>
                            <tr>
                                <td>#<?php echo $order['order_number']; ?></td>
                                <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></td>
                                <td><?php echo $order['item_count']; ?> items</td>
                                <td>KES <?php echo number_format($order['total_amount'], 2); ?></td>
                                <td>
                                    <span class="payment-badge payment-<?php echo $order['payment_status']; ?>">
                                        <?php echo ucfirst($order['payment_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?php echo $order['status']; ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('h:i A', strtotime($order['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="my_orders.php" class="action-btn-large">
                <i class="bi bi-bag-check"></i>
                <span>My Orders</span>
            </a>
            <a href="kitchen.php" class="action-btn-large">
                <i class="bi bi-egg-fried"></i>
                <span>Kitchen View</span>
            </a>
            <a href="all_orders.php" class="action-btn-large">
                <i class="bi bi-list-check"></i>
                <span>All Orders</span>
            </a>
            <a href="transactions.php" class="action-btn-large">
                <i class="bi bi-currency-exchange"></i>
                <span>Transactions</span>
            </a>
            <a href="#" class="action-btn-large" onclick="window.location.reload()">
                <i class="bi bi-arrow-clockwise"></i>
                <span>Refresh</span>
            </a>
        </div>
    </div>

    <!-- Update Status Form -->
    <form id="updateStatusForm" method="POST" action="update_order_status.php" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="order_id" id="status_order_id">
        <input type="hidden" name="status" id="status_value">
    </form>

    <!-- Claim Order Form -->
    <form id="claimOrderForm" method="POST" action="claim_order.php" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="order_id" id="claim_order_id">
    </form>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        // Update order status
        function updateOrderStatus(orderId, status) {
            const statusText = {
                'preparing': 'Start Preparing',
                'ready': 'Mark as Ready',
                'completed': 'Complete Order'
            };
            
            Swal.fire({
                title: statusText[status] + '?',
                text: `Update order #${orderId} status?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#ff4757',
                confirmButtonText: 'Yes, update',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById('status_order_id').value = orderId;
                    document.getElementById('status_value').value = status;
                    
                    fetch('update_order_status.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: new URLSearchParams({
                            'csrf_token': '<?php echo $_SESSION['csrf_token']; ?>',
                            'order_id': orderId,
                            'status': status
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Updated!',
                                text: 'Order status has been updated.',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: data.message || 'Failed to update order'
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Failed to update order status'
                        });
                    });
                }
            });
        }

        // Claim order
        function claimOrder(orderId) {
            Swal.fire({
                title: 'Claim Order?',
                text: `Do you want to claim order #${orderId}?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#26de81',
                confirmButtonText: 'Yes, claim it',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById('claim_order_id').value = orderId;
                    
                    fetch('claim_order.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: new URLSearchParams({
                            'csrf_token': '<?php echo $_SESSION['csrf_token']; ?>',
                            'order_id': orderId
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Claimed!',
                                text: 'Order has been assigned to you.',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: data.message || 'Failed to claim order'
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Failed to claim order'
                        });
                    });
                }
            });
        }

        // Auto-refresh page every 5 minutes
        setInterval(() => {
            if (!document.hidden) {
                location.reload();
            }
        }, 300000);
    </script>
</body>
</html>