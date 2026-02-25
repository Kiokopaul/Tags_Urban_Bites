<?php
// manager/dashboard.php
require_once '../config/app_config.php';

// Check if user is logged in and has manager role
if (!is_logged_in()) {
    $_SESSION['error'] = 'Please login to continue';
    header('Location: ../index.php');
    exit;
}

if (!has_role('manager')) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../index.php');
    exit;
}

$conn = getDB();

if (!$conn) {
    die("Database connection failed");
}

// Get current date for filters
$today = date('Y-m-d');
$startOfWeek = date('Y-m-d', strtotime('monday this week'));
$startOfMonth = date('Y-m-01');

// ============================================
// TODAY'S OPERATIONS SUMMARY
// ============================================
$todayStats = [
    'total_orders' => 0,
    'total_revenue' => 0,
    'pending_orders' => 0,
    'preparing_orders' => 0,
    'ready_orders' => 0,
    'completed_orders' => 0,
    'unique_customers' => 0
];

try {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_orders,
            COUNT(CASE WHEN status = 'preparing' THEN 1 END) as preparing_orders,
            COUNT(CASE WHEN status = 'ready' THEN 1 END) as ready_orders,
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_orders,
            COUNT(DISTINCT customer_id) as unique_customers
        FROM orders 
        WHERE DATE(created_at) = CURDATE()
    ");
    $stmt->execute();
    $todayStats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Today stats error: " . $e->getMessage());
}

// ============================================
// WEEKLY PERFORMANCE
// ============================================
$weeklyStats = [
    'total_orders' => 0,
    'total_revenue' => 0,
    'unique_customers' => 0,
    'peak_hour_orders' => 0
];

try {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
            COUNT(DISTINCT customer_id) as unique_customers
        FROM orders 
        WHERE DATE(created_at) BETWEEN ? AND CURDATE()
    ");
    $stmt->execute([$startOfWeek]);
    $weeklyStats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Weekly stats error: " . $e->getMessage());
}

// ============================================
// STAFF PERFORMANCE TODAY
// ============================================
$staffToday = [];

try {
    $stmt = $conn->prepare("
        SELECT 
            u.id,
            u.full_name,
            COALESCE(r.role_name, 'staff') as role_name,
            COUNT(DISTINCT o.id) as orders_processed,
            COUNT(DISTINCT CASE WHEN o.status = 'completed' THEN o.id END) as orders_completed,
            COALESCE(AVG(TIMESTAMPDIFF(MINUTE, o.created_at, o.updated_at)), 0) as avg_processing_time,
            MAX(o.created_at) as last_action
        FROM users u
        LEFT JOIN roles r ON u.role_id = r.id
        LEFT JOIN orders o ON u.id = o.user_id AND DATE(o.created_at) = CURDATE()
        WHERE u.status = 'active' 
        GROUP BY u.id
        HAVING orders_processed > 0
        ORDER BY orders_processed DESC
    ");
    $stmt->execute();
    $staffToday = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Staff performance error: " . $e->getMessage());
}

// ============================================
// ACTIVE ORDERS (KITCHEN DISPLAY)
// ============================================
$activeOrders = [];

try {
    $stmt = $conn->query("
        SELECT 
            o.id,
            o.order_number,
            o.status,
            o.created_at,
            o.total_amount,
            c.full_name as customer_name,
            COUNT(oi.id) as item_count,
            GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR '<br>') as items
        FROM orders o
        LEFT JOIN customers c ON o.customer_id = c.id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        WHERE o.status IN ('pending', 'preparing', 'ready')
        GROUP BY o.id
        ORDER BY 
            CASE o.status
                WHEN 'pending' THEN 1
                WHEN 'preparing' THEN 2
                WHEN 'ready' THEN 3
            END,
            o.created_at ASC
    ");
    $activeOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Active orders error: " . $e->getMessage());
}

// ============================================
// TOP ITEMS TODAY
// ============================================
$topItems = [];

try {
    $stmt = $conn->prepare("
        SELECT 
            mi.name,
            mi.category,
            SUM(oi.quantity) as total_quantity,
            COUNT(DISTINCT o.id) as order_count
        FROM order_items oi
        JOIN menu_items mi ON oi.menu_item_id = mi.id
        JOIN orders o ON oi.order_id = o.id
        WHERE DATE(o.created_at) = CURDATE()
        GROUP BY mi.id
        ORDER BY total_quantity DESC
        LIMIT 5
    ");
    $stmt->execute();
    $topItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Top items error: " . $e->getMessage());
}

// ============================================
// RECENT TRANSACTIONS
// ============================================
$recentTransactions = [];

try {
    $stmt = $conn->query("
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
        WHERE o.payment_status IS NOT NULL
        GROUP BY o.id
        ORDER BY o.created_at DESC
        LIMIT 10
    ");
    $recentTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Recent transactions error: " . $e->getMessage());
}

// Get manager name
$managerName = $_SESSION['full_name'] ?? 'Manager';
$firstName = explode(' ', $managerName)[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Dashboard - <?php echo APP_NAME; ?></title>
    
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
            position: relative;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200px;
            height: 200px;
            background: var(--gradient);
            opacity: 0.03;
            border-radius: 50%;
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
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.2;
            margin-bottom: 0.5rem;
        }

        /* Kitchen Display */
        .kitchen-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .kitchen-column {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
        }

        .kitchen-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid rgba(255, 71, 87, 0.1);
        }

        .kitchen-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
        }

        .kitchen-title i {
            margin-right: 0.75rem;
            font-size: 1.4rem;
        }

        .kitchen-badge {
            background: rgba(255, 71, 87, 0.1);
            padding: 0.3rem 1rem;
            border-radius: 50px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .kitchen-order {
            background: rgba(0, 0, 0, 0.2);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
        }

        .kitchen-order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }

        .order-time {
            font-size: 0.8rem;
            color: var(--gray);
        }

        .order-items {
            font-size: 0.9rem;
            margin: 0.75rem 0;
            padding: 0.75rem;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 8px;
        }

        .kitchen-btn {
            width: 100%;
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-start {
            background: rgba(255, 165, 2, 0.1);
            color: #ffa502;
            border: 1px solid #ffa502;
        }

        .btn-start:hover {
            background: #ffa502;
            color: white;
        }

        .btn-ready {
            background: rgba(38, 222, 129, 0.1);
            color: #26de81;
            border: 1px solid #26de81;
        }

        .btn-ready:hover {
            background: #26de81;
            color: white;
        }

        .btn-complete {
            background: rgba(32, 191, 107, 0.1);
            color: #20bf6b;
            border: 1px solid #20bf6b;
        }

        .btn-complete:hover {
            background: #20bf6b;
            color: white;
        }

        /* Staff Performance */
        .staff-list {
            margin-top: 1rem;
        }

        .staff-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem;
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
        }

        .staff-item:last-child {
            border-bottom: none;
        }

        .staff-info {
            display: flex;
            align-items: center;
        }

        .staff-avatar {
            width: 40px;
            height: 40px;
            background: rgba(255, 71, 87, 0.1);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
        }

        .staff-name {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .staff-role {
            font-size: 0.8rem;
            color: var(--gray);
        }

        .staff-stats {
            text-align: right;
        }

        .staff-orders {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--primary);
        }

        .staff-time {
            font-size: 0.8rem;
            color: var(--gray);
        }

        /* Table Styles */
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
            padding: 1rem 0.75rem;
        }

        .table td {
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
            vertical-align: middle;
            padding: 1rem 0.75rem;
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
        .badge-cancelled { background: rgba(255, 71, 87, 0.2); color: #ff4757; border: 1px solid #ff4757; }

        /* Payment Badges */
        .payment-badge {
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .payment-completed { background: rgba(38, 222, 129, 0.2); color: #26de81; }
        .payment-pending { background: rgba(255, 165, 2, 0.2); color: #ffa502; }
        .payment-failed { background: rgba(255, 71, 87, 0.2); color: #ff4757; }

        /* Live Indicator */
        #live-indicator {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }

        /* Transaction Row Animation */
        .transaction-new {
            animation: highlight 2s ease-out;
        }
        
        @keyframes highlight {
            0% { background: rgba(255, 71, 87, 0.2); }
            100% { background: transparent; }
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }

        .action-btn {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 12px;
            padding: 1rem;
            text-align: center;
            transition: all 0.3s;
            color: var(--light);
            text-decoration: none;
        }

        .action-btn:hover {
            border-color: var(--primary);
            transform: translateY(-3px);
            color: var(--primary);
        }

        .action-btn i {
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
            .kitchen-grid {
                grid-template-columns: 1fr;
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
                    <div class="fw-bold"><?php echo htmlspecialchars($managerName); ?></div>
                    <small><span class="badge bg-warning text-dark">Manager</span></small>
                </div>
            </div>
        </div>
        
        <nav class="nav flex-column">
            <a class="nav-link active" href="dashboard.php">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
            <a class="nav-link" href="orders.php">
                <i class="bi bi-bag"></i>Manage Orders
            </a>
            <a class="nav-link" href="kitchen.php">
                <i class="bi bi-egg-fried"></i>Kitchen View
            </a>
            <a class="nav-link" href="staff.php">
                <i class="bi bi-people"></i>Staff Overview
            </a>
            <a class="nav-link" href="reports.php">
                <i class="bi bi-graph-up"></i>Reports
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
                <h1>Welcome back, <?php echo htmlspecialchars($firstName); ?>! 👋</h1>
                <p class="text-gray mb-0">Here's what's happening in your business today</p>
            </div>
            <div class="date-badge">
                <i class="bi bi-calendar3 me-2"></i><?php echo date('l, F d, Y'); ?>
                <span class="ms-3 text-primary"><?php echo date('h:i A'); ?></span>
            </div>
        </div>

        <!-- Today's Overview Stats -->
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-bag"></i>
                    </div>
                    <div class="stat-label">Today's Orders</div>
                    <div class="stat-value"><?php echo number_format($todayStats['total_orders'] ?? 0); ?></div>
                    <span class="text-gray">
                        <i class="bi bi-clock me-1"></i><?php echo $todayStats['pending_orders'] ?? 0; ?> pending
                    </span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                    <div class="stat-label">Today's Revenue</div>
                    <div class="stat-value">KES <?php echo number_format($todayStats['total_revenue'] ?? 0, 2); ?></div>
                    <span class="text-gray">
                        <i class="bi bi-people me-1"></i><?php echo $todayStats['unique_customers'] ?? 0; ?> customers
                    </span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div class="stat-label">In Progress</div>
                    <div class="stat-value"><?php echo ($todayStats['preparing_orders'] ?? 0) + ($todayStats['ready_orders'] ?? 0); ?></div>
                    <span class="text-gray">
                        <i class="bi bi-gear me-1"></i><?php echo $todayStats['preparing_orders'] ?? 0; ?> preparing • 
                        <i class="bi bi-check-circle me-1"></i><?php echo $todayStats['ready_orders'] ?? 0; ?> ready
                    </span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-check-all"></i>
                    </div>
                    <div class="stat-label">Completed</div>
                    <div class="stat-value"><?php echo $todayStats['completed_orders'] ?? 0; ?></div>
                    <span class="text-gray">Today's completions</span>
                </div>
            </div>
        </div>

        <!-- Kitchen Display -->
        <h4 class="mb-3">
            <i class="bi bi-fire text-primary me-2"></i>
            Live Kitchen Display
        </h4>
        
        <div class="kitchen-grid">
            <!-- Pending Orders Column -->
            <div class="kitchen-column">
                <div class="kitchen-header">
                    <div class="kitchen-title">
                        <i class="bi bi-clock text-warning"></i>
                        Pending
                    </div>
                    <span class="kitchen-badge">
                        <?php 
                        $pendingCount = count(array_filter($activeOrders, function($o) { 
                            return $o['status'] == 'pending'; 
                        }));
                        echo $pendingCount;
                        ?>
                    </span>
                </div>
                
                <?php 
                $pendingOrders = array_filter($activeOrders, function($o) { 
                    return $o['status'] == 'pending'; 
                });
                
                if (empty($pendingOrders)): 
                ?>
                <div class="text-center text-gray py-4">
                    <i class="bi bi-check2-circle fs-1"></i>
                    <p class="mt-2">No pending orders</p>
                </div>
                <?php else: ?>
                    <?php foreach ($pendingOrders as $order): ?>
                    <div class="kitchen-order">
                        <div class="kitchen-order-header">
                            <strong>#<?php echo htmlspecialchars($order['order_number']); ?></strong>
                            <span class="order-time"><?php echo date('h:i A', strtotime($order['created_at'])); ?></span>
                        </div>
                        <div class="order-items">
                            <?php echo $order['items']; ?>
                        </div>
                        <button class="kitchen-btn btn-start" onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'preparing')">
                            <i class="bi bi-play-fill me-1"></i>Start Preparing
                        </button>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Preparing Column -->
            <div class="kitchen-column">
                <div class="kitchen-header">
                    <div class="kitchen-title">
                        <i class="bi bi-gear text-info"></i>
                        Preparing
                    </div>
                    <span class="kitchen-badge">
                        <?php 
                        $preparingCount = count(array_filter($activeOrders, function($o) { 
                            return $o['status'] == 'preparing'; 
                        }));
                        echo $preparingCount;
                        ?>
                    </span>
                </div>
                
                <?php 
                $preparingOrders = array_filter($activeOrders, function($o) { 
                    return $o['status'] == 'preparing'; 
                });
                
                if (empty($preparingOrders)): 
                ?>
                <div class="text-center text-gray py-4">
                    <i class="bi bi-gear fs-1"></i>
                    <p class="mt-2">No orders in preparation</p>
                </div>
                <?php else: ?>
                    <?php foreach ($preparingOrders as $order): ?>
                    <div class="kitchen-order">
                        <div class="kitchen-order-header">
                            <strong>#<?php echo htmlspecialchars($order['order_number']); ?></strong>
                            <span class="order-time">Started: <?php echo date('h:i A', strtotime($order['created_at'])); ?></span>
                        </div>
                        <div class="order-items">
                            <?php echo $order['items']; ?>
                        </div>
                        <button class="kitchen-btn btn-ready" onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'ready')">
                            <i class="bi bi-check-circle me-1"></i>Mark Ready
                        </button>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Ready Column -->
            <div class="kitchen-column">
                <div class="kitchen-header">
                    <div class="kitchen-title">
                        <i class="bi bi-check-circle text-success"></i>
                        Ready
                    </div>
                    <span class="kitchen-badge">
                        <?php 
                        $readyCount = count(array_filter($activeOrders, function($o) { 
                            return $o['status'] == 'ready'; 
                        }));
                        echo $readyCount;
                        ?>
                    </span>
                </div>
                
                <?php 
                $readyOrders = array_filter($activeOrders, function($o) { 
                    return $o['status'] == 'ready'; 
                });
                
                if (empty($readyOrders)): 
                ?>
                <div class="text-center text-gray py-4">
                    <i class="bi bi-check2-circle fs-1"></i>
                    <p class="mt-2">No ready orders</p>
                </div>
                <?php else: ?>
                    <?php foreach ($readyOrders as $order): ?>
                    <div class="kitchen-order">
                        <div class="kitchen-order-header">
                            <strong>#<?php echo htmlspecialchars($order['order_number']); ?></strong>
                            <span class="order-time">Ready: <?php echo date('h:i A', strtotime($order['created_at'])); ?></span>
                        </div>
                        <div class="order-items">
                            <?php echo $order['items']; ?>
                        </div>
                        <button class="kitchen-btn btn-complete" onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'completed')">
                            <i class="bi bi-check-all me-1"></i>Complete
                        </button>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Staff Performance & Top Items Row -->
        <div class="row g-4">
            <!-- Staff Performance -->
            <div class="col-lg-6">
                <div class="table-card">
                    <h5 class="mb-3">
                        <i class="bi bi-people text-primary me-2"></i>
                        Staff Performance Today
                    </h5>
                    <?php if (empty($staffToday)): ?>
                        <p class="text-gray text-center py-3">No staff activity today</p>
                    <?php else: ?>
                        <div class="staff-list">
                            <?php foreach ($staffToday as $staff): ?>
                            <div class="staff-item">
                                <div style="display: flex; align-items: center;">
                                    <div class="staff-avatar">
                                        <i class="bi bi-person"></i>
                                    </div>
                                    <div>
                                        <div class="staff-name"><?php echo htmlspecialchars($staff['full_name']); ?></div>
                                        <div class="staff-role"><?php echo ucfirst($staff['role_name']); ?></div>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div class="staff-orders"><?php echo $staff['orders_processed']; ?> orders</div>
                                    <small class="text-gray"><?php echo round($staff['avg_processing_time']); ?> min avg</small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Top Items Today -->
            <div class="col-lg-6">
                <div class="table-card">
                    <h5 class="mb-3">
                        <i class="bi bi-star text-warning me-2"></i>
                        Top Items Today
                    </h5>
                    <?php if (empty($topItems)): ?>
                        <p class="text-gray text-center py-3">No sales data available</p>
                    <?php else: ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Category</th>
                                    <th>Quantity</th>
                                    <th>Orders</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topItems as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['name']); ?></td>
                                    <td><?php echo htmlspecialchars($item['category']); ?></td>
                                    <td><span class="badge bg-primary"><?php echo $item['total_quantity']; ?></span></td>
                                    <td><?php echo $item['order_count']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Real-Time Transactions Section -->
        <div class="row g-4 mt-2">
            <div class="col-12">
                <div class="table-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">
                            <i class="bi bi-currency-exchange text-success me-2"></i>
                            Recent Transactions
                        </h5>
                        <div class="d-flex align-items-center">
                            <span class="badge bg-success me-2" id="live-indicator">
                                <i class="bi bi-circle-fill me-1" style="font-size: 0.6rem;"></i>
                                LIVE
                            </span>
                            <small class="text-gray">Last 10 transactions</small>
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table" id="transactions-table">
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
                            <tbody id="transactions-body">
                                <?php if (empty($recentTransactions)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        <i class="bi bi-inbox fs-1 d-block mb-3 text-gray"></i>
                                        <p class="text-gray mb-0">No transactions found</p>
                                    </td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($recentTransactions as $t): ?>
                                    <tr class="transaction-row">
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
                                            <span class="badge bg-<?php echo isset($t['payment_method']) && $t['payment_method'] === 'mpesa' ? 'primary' : 'secondary'; ?>">
                                                <?php echo strtoupper($t['payment_method'] ?? 'N/A'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="payment-badge payment-<?php echo $t['payment_status']; ?>">
                                                <?php echo ucfirst($t['payment_status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($t['mpesa_receipt'])): ?>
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
                    
                    <div class="mt-2 text-end">
                        <small class="text-gray">
                            <i class="bi bi-arrow-clockwise me-1"></i>
                            Page refreshes every 5 minutes
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="orders.php?status=pending" class="action-btn">
                <i class="bi bi-clock-history"></i>
                <span>Pending Orders</span>
            </a>
            <a href="kitchen.php" class="action-btn">
                <i class="bi bi-egg-fried"></i>
                <span>Kitchen View</span>
            </a>
            <a href="staff.php" class="action-btn">
                <i class="bi bi-people"></i>
                <span>Staff Overview</span>
            </a>
            <a href="reports.php" class="action-btn">
                <i class="bi bi-graph-up"></i>
                <span>View Reports</span>
            </a>
            <a href="#" class="action-btn" onclick="window.location.reload()">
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

        // Auto-refresh page every 5 minutes
        setInterval(() => {
            if (!document.hidden) {
                location.reload();
            }
        }, 300000);
    </script>
</body>
</html>