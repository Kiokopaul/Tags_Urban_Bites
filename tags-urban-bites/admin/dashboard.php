<?php
// admin/dashboard.php
require_once '../config/app_config.php';
require_role('admin');

$conn = getDB();

if (!$conn) {
    die("Database connection failed");
}

// ============================================
// SAFELY GET TABLE COLUMNS
// ============================================

// Check what columns exist in menu_items
$menuColumns = [];
try {
    $colQuery = $conn->query("SHOW COLUMNS FROM menu_items");
    while ($col = $colQuery->fetch(PDO::FETCH_ASSOC)) {
        $menuColumns[] = $col['Field'];
    }
} catch (PDOException $e) {
    // Table might not exist, create it
    $conn->exec("
        CREATE TABLE IF NOT EXISTS menu_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT,
            price DECIMAL(10,2) NOT NULL,
            category VARCHAR(50),
            image_url VARCHAR(255),
            is_available BOOLEAN DEFAULT TRUE,
            available BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $menuColumns = ['id', 'name', 'description', 'price', 'category', 'image_url', 'is_available', 'available', 'created_at'];
}

// Determine correct availability column
$availableCol = '1'; // Default to always true
if (in_array('is_available', $menuColumns)) {
    $availableCol = 'is_available = 1';
} elseif (in_array('available', $menuColumns)) {
    $availableCol = 'available = 1';
}

// Get current date for filters
$today = date('Y-m-d');
$startOfWeek = date('Y-m-d', strtotime('monday this week'));
$startOfMonth = date('Y-m-01');

// ============================================
// TODAY'S STATISTICS
// ============================================
$todayStats = [
    'total_orders' => 0,
    'total_revenue' => 0,
    'pending_orders' => 0,
    'preparing_orders' => 0,
    'ready_orders' => 0,
    'completed_orders' => 0,
    'unique_customers' => 0,
    'avg_order_value' => 0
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
            COUNT(DISTINCT customer_id) as unique_customers,
            COALESCE(AVG(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END), 0) as avg_order_value
        FROM orders 
        WHERE DATE(created_at) = CURDATE()
    ");
    $stmt->execute();
    $todayStats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Today stats error: " . $e->getMessage());
}

// ============================================
// WEEKLY STATISTICS
// ============================================
$weekStats = [
    'total_orders' => 0,
    'total_revenue' => 0,
    'unique_customers' => 0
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
    $weekStats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Week stats error: " . $e->getMessage());
}

// ============================================
// MONTHLY STATISTICS
// ============================================
$monthStats = [
    'total_orders' => 0,
    'total_revenue' => 0,
    'unique_customers' => 0,
    'new_customers' => 0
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
    $stmt->execute([$startOfMonth]);
    $monthStats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Month stats error: " . $e->getMessage());
}

// ============================================
// OVERALL STATISTICS
// ============================================
$overallStats = [
    'total_orders' => 0,
    'total_revenue' => 0,
    'total_customers' => 0,
    'registered_customers' => 0,
    'total_staff' => 0,
    'active_menu_items' => 0,
    'avg_rating' => 0,
    'total_reviews' => 0
];

try {
    // Total orders and revenue
    $stmt = $conn->query("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue
        FROM orders
    ");
    $orderStats = $stmt->fetch(PDO::FETCH_ASSOC);
    $overallStats['total_orders'] = $orderStats['total_orders'];
    $overallStats['total_revenue'] = $orderStats['total_revenue'];
    
    // Total customers
    $stmt = $conn->query("SELECT COUNT(*) as count FROM customers");
    $overallStats['total_customers'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    $overallStats['registered_customers'] = $overallStats['total_customers'];
    
    // Total staff
    $stmt = $conn->query("SELECT COUNT(*) as count FROM users");
    $overallStats['total_staff'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Active menu items
    if ($availableCol != '1') {
        $stmt = $conn->query("SELECT COUNT(*) as count FROM menu_items WHERE $availableCol");
    } else {
        $stmt = $conn->query("SELECT COUNT(*) as count FROM menu_items");
    }
    $overallStats['active_menu_items'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Reviews
    $stmt = $conn->query("SELECT COUNT(*) as count, COALESCE(AVG(rating), 0) as avg FROM reviews");
    $reviewStats = $stmt->fetch(PDO::FETCH_ASSOC);
    $overallStats['total_reviews'] = $reviewStats['count'];
    $overallStats['avg_rating'] = $reviewStats['avg'];
    
} catch (PDOException $e) {
    error_log("Overall stats error: " . $e->getMessage());
}

// ============================================
// DAILY TRENDS (Last 7 days - simplified)
// ============================================
$dailyData = [];
try {
    $stmt = $conn->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as order_count,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as revenue,
            COUNT(DISTINCT customer_id) as unique_customers
        FROM orders 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ");
    $stmt->execute();
    $dailyData = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Daily trends error: " . $e->getMessage());
}

// ============================================
// TOP SELLING ITEMS
// ============================================
$topItems = [];
try {
    $stmt = $conn->query("
        SELECT 
            mi.name,
            mi.category,
            SUM(oi.quantity) as total_quantity,
            SUM(oi.subtotal) as total_revenue,
            COUNT(DISTINCT o.id) as order_count
        FROM order_items oi
        JOIN menu_items mi ON oi.menu_item_id = mi.id
        JOIN orders o ON oi.order_id = o.id
        WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY mi.id, mi.name, mi.category
        ORDER BY total_quantity DESC
        LIMIT 5
    ");
    $topItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Top items error: " . $e->getMessage());
}

// ============================================
// CATEGORY PERFORMANCE
// ============================================
$categoryData = [];
try {
    $stmt = $conn->query("
        SELECT 
            mi.category,
            COUNT(DISTINCT oi.order_id) as order_count,
            SUM(oi.quantity) as items_sold,
            SUM(oi.subtotal) as revenue
        FROM order_items oi
        JOIN menu_items mi ON oi.menu_item_id = mi.id
        JOIN orders o ON oi.order_id = o.id
        WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY mi.category
        ORDER BY revenue DESC
    ");
    $categoryData = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Category performance error: " . $e->getMessage());
}

// ============================================
// RECENT ACTIVITIES
// ============================================
$recentActivities = [];
try {
    // Recent orders
    $stmt = $conn->query("
        SELECT 
            'order' as type,
            CONCAT('New order #', order_number) as description,
            total_amount as value,
            status,
            created_at
        FROM orders
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $recentActivities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Recent activities error: " . $e->getMessage());
}

// ============================================
// GROWTH CALCULATIONS
// ============================================
$orderGrowth = 0;
$revenueGrowth = 0;
$customerGrowth = 0;

try {
    // Current period (last 30 days)
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as revenue,
            COUNT(DISTINCT customer_id) as customers
        FROM orders
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Previous period (30 days before that)
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as revenue,
            COUNT(DISTINCT customer_id) as customers
        FROM orders
        WHERE created_at BETWEEN DATE_SUB(NOW(), INTERVAL 60 DAY) AND DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $previous = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $orderGrowth = ($previous['orders'] > 0) ? round((($current['orders'] - $previous['orders']) / $previous['orders']) * 100, 1) : 100;
    $revenueGrowth = ($previous['revenue'] > 0) ? round((($current['revenue'] - $previous['revenue']) / $previous['revenue']) * 100, 1) : 100;
    $customerGrowth = ($previous['customers'] > 0) ? round((($current['customers'] - $previous['customers']) / $previous['customers']) * 100, 1) : 100;
    
} catch (PDOException $e) {
    error_log("Growth calculation error: " . $e->getMessage());
}

// Get admin name and business ownership message
$adminName = $_SESSION['full_name'] ?? 'Admin';
$firstName = explode(' ', $adminName)[0];

// Time-based greeting
$hour = date('H');
if ($hour < 12) {
    $greeting = "Good Morning";
} elseif ($hour < 17) {
    $greeting = "Good Afternoon";
} else {
    $greeting = "Good Evening";
}

// Random empowering messages
$empoweringMessages = [
    "Ready to take your business to the next level?",
    "Your empire, your rules. Let's make today count.",
    "Another day, another opportunity to grow your legacy.",
    "The future of Tag's Urban Bites is in your hands.",
    "Building something great, one order at a time.",
    "You're not just managing a business, you're building a legacy.",
    "Your vision, your execution, your success.",
    "The throne room of your food empire awaits.",
    "Command center active. All systems go.",
    "Your leadership drives this success story."
];
$randomMessage = $empoweringMessages[array_rand($empoweringMessages)];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    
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
            width: 260px;
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(255, 71, 87, 0.1);
            padding: 2rem 1rem;
            overflow-y: auto;
        }

        .sidebar-brand {
            font-size: 1.3rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 2rem;
            display: block;
            text-decoration: none;
            padding-left: 0.5rem;
        }

        .sidebar .nav-link {
            color: var(--light) !important;
            border-radius: 10px;
            margin-bottom: 0.3rem;
            padding: 0.75rem 1rem !important;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }

        .sidebar .nav-link i {
            margin-right: 0.75rem;
            font-size: 1.1rem;
            width: 20px;
        }

        .sidebar .nav-link:hover {
            background: rgba(255, 71, 87, 0.1);
            transform: translateX(3px);
        }

        .sidebar .nav-link.active {
            background: var(--gradient);
        }

        /* Main Content */
        .main-content {
            margin-left: 260px;
            padding: 2rem;
        }

        /* Header - UPDATED with ownership styling */
        .header {
            background: linear-gradient(135deg, rgba(255, 71, 87, 0.1) 0%, rgba(255, 165, 2, 0.05) 100%);
            border: 1px solid rgba(255, 71, 87, 0.2);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 300px;
            height: 300px;
            background: var(--gradient);
            opacity: 0.05;
            border-radius: 50%;
            pointer-events: none;
        }

        .header::after {
            content: '👑';
            position: absolute;
            bottom: 10px;
            right: 20px;
            font-size: 5rem;
            opacity: 0.1;
            transform: rotate(15deg);
            pointer-events: none;
        }

        .welcome-text h1 {
            font-size: 2.2rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            display: inline-block;
        }

        .ownership-badge {
            background: rgba(255, 215, 0, 0.15);
            border: 1px solid gold;
            color: gold;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            backdrop-filter: blur(5px);
        }

        .ownership-badge i {
            margin-right: 0.5rem;
            color: gold;
        }

        .empowering-message {
            font-size: 1.1rem;
            color: var(--gray);
            margin-top: 0.5rem;
            font-style: italic;
            border-left: 3px solid var(--primary);
            padding-left: 1rem;
        }

        .date-badge {
            background: rgba(255, 255, 255, 0.05);
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            border: 1px solid rgba(255, 71, 87, 0.2);
            font-size: 0.95rem;
            backdrop-filter: blur(5px);
        }

        /* Stat Cards */
        .stat-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.2rem;
            transition: all 0.3s ease;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
        }

        .stat-icon {
            width: 45px;
            height: 45px;
            background: rgba(255, 71, 87, 0.1);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.8rem;
        }

        .stat-icon i {
            font-size: 1.5rem;
            color: var(--primary);
        }

        .stat-label {
            color: var(--gray);
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            line-height: 1.2;
            margin-bottom: 0.3rem;
        }

        .stat-trend {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.8rem;
            border-radius: 50px;
            font-size: 0.8rem;
        }

        .trend-up {
            background: rgba(38, 222, 129, 0.1);
            color: var(--success);
        }

        .trend-down {
            background: rgba(255, 71, 87, 0.1);
            color: var(--danger);
        }

        /* Chart Cards */
        .chart-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            height: 100%;
        }

        .chart-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .chart-container {
            position: relative;
            height: 250px;
            width: 100%;
        }

        /* Table */
        .table-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
        }

        .table {
            margin-bottom: 0;
        }

        .table thead th {
            border-bottom: 2px solid rgba(255, 71, 87, 0.2);
            color: var(--gray);
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
        }

        .table td {
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
            vertical-align: middle;
            padding: 0.75rem;
        }

        .badge-status {
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
        }

        /* Activity Feed */
        .activity-item {
            display: flex;
            align-items: flex-start;
            padding: 0.8rem;
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 35px;
            height: 35px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.8rem;
        }

        .activity-order { background: rgba(255, 71, 87, 0.1); color: var(--primary); }
        .activity-content { flex: 1; }
        .activity-title { font-size: 0.9rem; font-weight: 500; }
        .activity-time { font-size: 0.75rem; color: var(--gray); }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .main-content { margin-left: 0; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="../index.php" class="sidebar-brand">
            <i class="bi bi-fire me-2"></i><?php echo APP_NAME; ?>
        </a>
        
        <nav class="nav flex-column">
            <a class="nav-link active" href="dashboard.php">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
            <a class="nav-link" href="customers.php">
                <i class="bi bi-people"></i>Customers
            </a>
            <a class="nav-link" href="menu_management.php">
                <i class="bi bi-menu-button-wide"></i>Menu
            </a>
            <a class="nav-link" href="staff_management.php">
                <i class="bi bi-person-badge"></i>Staff
            </a>
            <a class="nav-link" href="orders.php">
                <i class="bi bi-bag"></i>Orders
            </a>
            <a class="nav-link" href="transactions.php">
                <i class="bi bi-currency-exchange"></i>Transactions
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
        <!-- Updated Header with Ownership Message -->
        <div class="header d-flex justify-content-between align-items-center">
            <div>
                <div class="d-flex align-items-center gap-3 mb-2">
                    <h1 class="welcome-text">
                        <?php echo $greeting; ?>, <?php echo htmlspecialchars($firstName); ?> 👑
                    </h1>
                    <span class="ownership-badge">
                        <i class="bi bi-crown-fill"></i> Owner & Commander
                    </span>
                </div>
                <p class="empowering-message">
                    "<?php echo $randomMessage; ?>"
                </p>
                <p class="text-gray mb-0 mt-2">
                    <i class="bi bi-graph-up-arrow text-primary me-2"></i>
                    Your business is in good hands. Total control at your fingertips.
                </p>
            </div>
            <div class="date-badge">
                <i class="bi bi-calendar3 me-2"></i><?php echo date('l, F d, Y'); ?>
            </div>
        </div>

        <!-- KPI Cards -->
        <div class="row g-3 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                    <div class="stat-label">Today's Revenue</div>
                    <div class="stat-value">KES <?php echo number_format($todayStats['total_revenue'] ?? 0, 2); ?></div>
                    <span class="stat-trend <?php echo $revenueGrowth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                        <i class="bi bi-arrow-<?php echo $revenueGrowth >= 0 ? 'up' : 'down'; ?> me-1"></i>
                        <?php echo abs($revenueGrowth); ?>% vs last period
                    </span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-bag"></i>
                    </div>
                    <div class="stat-label">Today's Orders</div>
                    <div class="stat-value"><?php echo number_format($todayStats['total_orders'] ?? 0); ?></div>
                    <span class="stat-trend <?php echo $orderGrowth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                        <i class="bi bi-arrow-<?php echo $orderGrowth >= 0 ? 'up' : 'down'; ?> me-1"></i>
                        <?php echo abs($orderGrowth); ?>% vs last period
                    </span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-people"></i>
                    </div>
                    <div class="stat-label">Total Customers</div>
                    <div class="stat-value"><?php echo number_format($overallStats['total_customers'] ?? 0); ?></div>
                    <span class="stat-trend <?php echo $customerGrowth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                        <i class="bi bi-arrow-<?php echo $customerGrowth >= 0 ? 'up' : 'down'; ?> me-1"></i>
                        <?php echo abs($customerGrowth); ?>% growth
                    </span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-star"></i>
                    </div>
                    <div class="stat-label">Average Rating</div>
                    <div class="stat-value"><?php echo number_format($overallStats['avg_rating'] ?? 0, 1); ?> ⭐</div>
                    <span class="stat-trend">
                        <i class="bi bi-chat me-1"></i><?php echo number_format($overallStats['total_reviews'] ?? 0); ?> reviews
                    </span>
                </div>
            </div>
        </div>

        <!-- Order Status Summary -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="me-3">
                        <div style="width: 45px; height: 45px; background: rgba(255, 165, 2, 0.1); border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                            <i class="bi bi-clock text-warning fs-4"></i>
                        </div>
                    </div>
                    <div>
                        <div class="text-gray small">Pending</div>
                        <div class="fs-3 fw-bold"><?php echo $todayStats['pending_orders'] ?? 0; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="me-3">
                        <div style="width: 45px; height: 45px; background: rgba(112, 161, 255, 0.1); border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                            <i class="bi bi-gear text-info fs-4"></i>
                        </div>
                    </div>
                    <div>
                        <div class="text-gray small">Preparing</div>
                        <div class="fs-3 fw-bold"><?php echo $todayStats['preparing_orders'] ?? 0; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="me-3">
                        <div style="width: 45px; height: 45px; background: rgba(38, 222, 129, 0.1); border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                            <i class="bi bi-check-circle text-success fs-4"></i>
                        </div>
                    </div>
                    <div>
                        <div class="text-gray small">Ready</div>
                        <div class="fs-3 fw-bold"><?php echo $todayStats['ready_orders'] ?? 0; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="me-3">
                        <div style="width: 45px; height: 45px; background: rgba(32, 191, 107, 0.1); border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                            <i class="bi bi-check-all text-success fs-4"></i>
                        </div>
                    </div>
                    <div>
                        <div class="text-gray small">Completed</div>
                        <div class="fs-3 fw-bold"><?php echo $todayStats['completed_orders'] ?? 0; ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row g-3 mb-4">
            <div class="col-lg-8">
                <div class="chart-card">
                    <div class="chart-title">Revenue Overview (Last 7 Days)</div>
                    <div class="chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="chart-card">
                    <div class="chart-title">Top Items</div>
                    <div class="chart-container">
                        <canvas id="topItemsChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tables Row -->
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="table-card">
                    <h5 class="mb-3">Top Selling Items</h5>
                    <div class="table-responsive">
                        <table class="table table-dark">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($topItems)): ?>
                                <tr><td colspan="3" class="text-center text-gray">No data available</td></tr>
                                <?php else: ?>
                                    <?php foreach ($topItems as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['name'] ?? ''); ?></td>
                                        <td><?php echo $item['total_quantity'] ?? 0; ?></td>
                                        <td>KES <?php echo number_format($item['total_revenue'] ?? 0, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="table-card">
                    <h5 class="mb-3">Recent Activity</h5>
                    <div class="activity-feed">
                        <?php if (empty($recentActivities)): ?>
                        <div class="text-center text-gray py-3">No recent activity</div>
                        <?php else: ?>
                            <?php foreach ($recentActivities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon activity-order">
                                    <i class="bi bi-bag"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title"><?php echo htmlspecialchars($activity['description'] ?? ''); ?></div>
                                    <div class="activity-time"><?php echo date('M d, H:i', strtotime($activity['created_at'])); ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Revenue Chart
        const dailyData = <?php echo json_encode($dailyData); ?>;
        
        new Chart(document.getElementById('revenueChart'), {
            type: 'line',
            data: {
                labels: dailyData.map(d => d.date ? new Date(d.date).toLocaleDateString() : 'N/A'),
                datasets: [{
                    label: 'Revenue (KES)',
                    data: dailyData.map(d => d.revenue || 0),
                    borderColor: '#ff4757',
                    backgroundColor: 'rgba(255, 71, 87, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(255,255,255,0.05)' },
                        ticks: { color: '#a4b0be' }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { color: '#a4b0be' }
                    }
                }
            }
        });

        // Top Items Chart
        const topItems = <?php echo json_encode($topItems); ?>;
        
        new Chart(document.getElementById('topItemsChart'), {
            type: 'doughnut',
            data: {
                labels: topItems.map(item => item.name || 'Unknown'),
                datasets: [{
                    data: topItems.map(item => item.total_quantity || 0),
                    backgroundColor: ['#ff4757', '#ffa502', '#26de81', '#70a1ff', '#ff6b81'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { color: '#a4b0be', font: { size: 10 } }
                    }
                },
                cutout: '65%'
            }
        });
    </script>
</body>
</html>