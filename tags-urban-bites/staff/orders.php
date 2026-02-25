<?php
// staff/orders.php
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
    die("Database connection failed");
}

// Get staff information
$staffId = $_SESSION['user_id'];
$staffName = $_SESSION['full_name'] ?? 'Staff';

// Get filter parameters
$status = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$dateTo = $_GET['date_to'] ?? date('Y-m-d');
$search = $_GET['search'] ?? '';

// Build query for all orders (staff can view all orders)
$query = "
    SELECT 
        o.id,
        o.order_number,
        o.status,
        o.payment_status,
        o.payment_method,
        o.total_amount,
        o.created_at,
        o.user_id as assigned_staff_id,
        c.full_name as customer_name,
        c.phone as customer_phone,
        u.full_name as assigned_staff_name,
        COUNT(oi.id) as item_count,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name) SEPARATOR ', ') as items_summary
    FROM orders o
    LEFT JOIN customers c ON o.customer_id = c.id
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE 1=1
";

$params = [];

if ($dateFrom && $dateTo) {
    $query .= " AND DATE(o.created_at) BETWEEN :date_from AND :date_to";
    $params[':date_from'] = $dateFrom;
    $params[':date_to'] = $dateTo;
}

if ($status) {
    $query .= " AND o.status = :status";
    $params[':status'] = $status;
}

if ($search) {
    $query .= " AND (o.order_number LIKE :search OR c.full_name LIKE :search OR c.phone LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " GROUP BY o.id ORDER BY 
    CASE o.status
        WHEN 'pending' THEN 1
        WHEN 'preparing' THEN 2
        WHEN 'ready' THEN 3
        WHEN 'completed' THEN 4
        ELSE 5
    END,
    o.created_at DESC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get my assigned orders
$myAssignedQuery = "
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
    WHERE o.user_id = :staff_id AND o.status IN ('pending', 'preparing', 'ready')
    GROUP BY o.id
    ORDER BY 
        CASE o.status
            WHEN 'pending' THEN 1
            WHEN 'preparing' THEN 2
            WHEN 'ready' THEN 3
        END,
        o.created_at ASC
";

$myStmt = $conn->prepare($myAssignedQuery);
$myStmt->execute([':staff_id' => $staffId]);
$myAssignedOrders = $myStmt->fetchAll(PDO::FETCH_ASSOC);

// Get status counts
$statusCounts = [
    'pending' => 0,
    'preparing' => 0,
    'ready' => 0,
    'completed' => 0,
    'cancelled' => 0
];

try {
    $countStmt = $conn->query("
        SELECT status, COUNT(*) as count 
        FROM orders 
        GROUP BY status
    ");
    while ($row = $countStmt->fetch(PDO::FETCH_ASSOC)) {
        $statusCounts[$row['status']] = $row['count'];
    }
} catch (PDOException $e) {
    error_log("Status counts error: " . $e->getMessage());
}

// Get available orders to claim
$availableQuery = "
    SELECT 
        o.id,
        o.order_number,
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
    LIMIT 5
";

$availStmt = $conn->prepare($availableQuery);
$availStmt->execute();
$availableOrders = $availStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - <?php echo APP_NAME; ?></title>
    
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
            --accent: #ffa502;
            --success: #26de81;
            --info: #70a1ff;
            --warning: #ffa502;
            --danger: #ff4757;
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

        .main-content {
            margin-left: 280px;
            padding: 2rem;
        }

        .page-header {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 20px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
        }

        .filter-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .form-control, .form-select {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 71, 87, 0.2);
            border-radius: 10px;
            color: var(--light);
        }

        .form-control:focus, .form-select:focus {
            background: rgba(0, 0, 0, 0.4);
            border-color: var(--primary);
            color: var(--light);
            box-shadow: none;
        }

        .btn-urban {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 0.6rem 1.5rem;
            border-radius: 10px;
            transition: all 0.3s;
            font-weight: 500;
        }

        .btn-urban:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 71, 87, 0.3);
            color: white;
        }

        .btn-outline-urban {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            transition: all 0.3s;
            font-size: 0.9rem;
        }

        .btn-outline-urban:hover {
            background: var(--primary);
            color: white;
        }

        .status-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .status-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 12px;
            padding: 1rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .status-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
        }

        .status-card.active {
            border-color: var(--primary);
            background: rgba(255, 71, 87, 0.05);
        }

        .status-count {
            font-size: 1.8rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .table-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .table-container {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 20px;
            padding: 1.5rem;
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

        .badge-status {
            padding: 0.35rem 0.75rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .badge-pending { background: rgba(255, 165, 2, 0.2); color: #ffa502; border: 1px solid #ffa502; }
        .badge-preparing { background: rgba(112, 161, 255, 0.2); color: #70a1ff; border: 1px solid #70a1ff; }
        .badge-ready { background: rgba(38, 222, 129, 0.2); color: #26de81; border: 1px solid #26de81; }
        .badge-completed { background: rgba(32, 191, 107, 0.2); color: #20bf6b; border: 1px solid #20bf6b; }
        .badge-cancelled { background: rgba(255, 71, 87, 0.2); color: #ff4757; border: 1px solid #ff4757; }

        .payment-badge {
            padding: 0.25rem 0.6rem;
            border-radius: 50px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .payment-completed { background: rgba(38, 222, 129, 0.2); color: #26de81; border: 1px solid #26de81; }
        .payment-pending { background: rgba(255, 165, 2, 0.2); color: #ffa502; border: 1px solid #ffa502; }
        .payment-failed { background: rgba(255, 71, 87, 0.2); color: #ff4757; border: 1px solid #ff4757; }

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

        .assigned-badge {
            background: rgba(255, 71, 87, 0.1);
            color: var(--primary);
            padding: 0.2rem 0.6rem;
            border-radius: 50px;
            font-size: 0.75rem;
            border: 1px solid var(--primary);
        }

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
            <a class="nav-link" href="dashboard.php">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
            <a class="nav-link active" href="orders.php">
                <i class="bi bi-bag"></i>Orders
            </a>
            <a class="nav-link" href="kitchen.php">
                <i class="bi bi-egg-fried"></i>Kitchen View
            </a>
            <a class="nav-link" href="my_orders.php">
                <i class="bi bi-person-badge"></i>My Orders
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
        <!-- Page Header -->
        <div class="page-header d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-1">Orders Management</h2>
                <p class="text-gray mb-0">View and manage customer orders</p>
            </div>
            <div>
                <span class="assigned-badge">
                    <i class="bi bi-person-check me-1"></i>
                    Assigned to me: <?php echo count($myAssignedOrders); ?>
                </span>
            </div>
        </div>

        <!-- My Assigned Orders Section -->
        <?php if (!empty($myAssignedOrders)): ?>
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="bi bi-person-check text-primary me-2"></i>
                    My Active Orders
                </h5>
                <span class="badge bg-primary"><?php echo count($myAssignedOrders); ?> orders</span>
            </div>
            
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Time</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($myAssignedOrders as $order): ?>
                        <tr>
                            <td>
                                <span class="text-primary fw-bold">#<?php echo htmlspecialchars($order['order_number']); ?></span>
                            </td>
                            <td>
                                <div><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></div>
                                <small class="text-gray"><?php echo htmlspecialchars($order['customer_phone'] ?? ''); ?></small>
                            </td>
                            <td>
                                <span class="badge bg-info"><?php echo $order['item_count']; ?> items</span>
                                <?php if (!empty($order['items'])): ?>
                                <br>
                                <small class="text-gray"><?php echo $order['items']; ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="fw-bold text-success">KES <?php echo number_format($order['total_amount'], 2); ?></span>
                            </td>
                            <td>
                                <span class="badge-status badge-<?php echo $order['status']; ?>">
                                    <?php echo ucfirst($order['status']); ?>
                                </span>
                            </td>
                            <td>
                                <small><?php echo date('h:i A', strtotime($order['created_at'])); ?></small>
                            </td>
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
        </div>
        <?php endif; ?>

        <!-- Available Orders to Claim -->
        <?php if (!empty($availableOrders)): ?>
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="bi bi-hand-index-thumb text-success me-2"></i>
                    Available Orders to Claim
                </h5>
                <span class="badge bg-success"><?php echo count($availableOrders); ?> available</span>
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
                        <?php foreach ($availableOrders as $order): ?>
                        <tr>
                            <td>
                                <span class="text-primary fw-bold">#<?php echo htmlspecialchars($order['order_number']); ?></span>
                            </td>
                            <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></td>
                            <td>
                                <span class="badge bg-info"><?php echo $order['item_count']; ?> items</span>
                                <?php if (!empty($order['items_summary'])): ?>
                                <br>
                                <small class="text-gray"><?php echo $order['items_summary']; ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="fw-bold text-success">KES <?php echo number_format($order['total_amount'], 2); ?></span>
                            </td>
                            <td>
                                <small><?php echo date('h:i A', strtotime($order['created_at'])); ?></small>
                            </td>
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

        <!-- Status Summary Cards -->
        <div class="status-cards">
            <div class="status-card <?php echo !$status ? 'active' : ''; ?>" onclick="window.location.href='orders.php'">
                <div class="status-count"><?php echo array_sum($statusCounts); ?></div>
                <div class="status-label">All Orders</div>
            </div>
            <div class="status-card <?php echo $status == 'pending' ? 'active' : ''; ?>" onclick="window.location.href='orders.php?status=pending'">
                <div class="status-count" style="color: #ffa502;"><?php echo $statusCounts['pending']; ?></div>
                <div class="status-label">Pending</div>
            </div>
            <div class="status-card <?php echo $status == 'preparing' ? 'active' : ''; ?>" onclick="window.location.href='orders.php?status=preparing'">
                <div class="status-count" style="color: #70a1ff;"><?php echo $statusCounts['preparing']; ?></div>
                <div class="status-label">Preparing</div>
            </div>
            <div class="status-card <?php echo $status == 'ready' ? 'active' : ''; ?>" onclick="window.location.href='orders.php?status=ready'">
                <div class="status-count" style="color: #26de81;"><?php echo $statusCounts['ready']; ?></div>
                <div class="status-label">Ready</div>
            </div>
            <div class="status-card <?php echo $status == 'completed' ? 'active' : ''; ?>" onclick="window.location.href='orders.php?status=completed'">
                <div class="status-count" style="color: #20bf6b;"><?php echo $statusCounts['completed']; ?></div>
                <div class="status-label">Completed</div>
            </div>
        </div>

        <!-- Filter Card -->
        <div class="filter-card">
            <form method="GET" id="filterForm">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Date From</label>
                        <input type="date" name="date_from" class="form-control" value="<?php echo $dateFrom; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Date To</label>
                        <input type="date" name="date_to" class="form-control" value="<?php echo $dateTo; ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <input type="text" name="search" class="form-control" placeholder="Order #, Customer, Phone..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn-urban w-100">
                            <i class="bi bi-search me-2"></i>Search
                        </button>
                    </div>
                </div>
                <input type="hidden" name="status" id="statusInput" value="<?php echo $status; ?>">
            </form>
        </div>

        <!-- All Orders Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table" id="ordersTable">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Date & Time</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Assigned To</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4">
                                <i class="bi bi-inbox fs-1 d-block mb-3 text-gray"></i>
                                <p class="text-gray mb-0">No orders found</p>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>
                                    <span class="text-primary fw-bold">#<?php echo htmlspecialchars($order['order_number'] ?? 'ORD-' . str_pad($order['id'], 5, '0', STR_PAD_LEFT)); ?></span>
                                </td>
                                <td>
                                    <small><?php echo date('M d, Y', strtotime($order['created_at'])); ?></small>
                                    <br>
                                    <small class="text-gray"><?php echo date('h:i A', strtotime($order['created_at'])); ?></small>
                                </td>
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($order['customer_name'] ?? 'Guest'); ?></div>
                                    <small class="text-gray"><?php echo htmlspecialchars($order['customer_phone'] ?? ''); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo $order['item_count']; ?> items</span>
                                    <?php if (!empty($order['items_summary'])): ?>
                                    <br>
                                    <small class="text-gray" title="<?php echo htmlspecialchars($order['items_summary']); ?>">
                                        <?php 
                                        $summary = $order['items_summary'] ?? '';
                                        echo strlen($summary) > 30 ? substr($summary, 0, 30) . '...' : $summary;
                                        ?>
                                    </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="fw-bold text-success">KES <?php echo number_format($order['total_amount'], 2); ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo isset($order['payment_method']) && $order['payment_method'] === 'mpesa' ? 'primary' : 'secondary'; ?>">
                                        <?php echo strtoupper($order['payment_method'] ?? 'CASH'); ?>
                                    </span>
                                    <br>
                                    <small class="payment-badge payment-<?php echo $order['payment_status'] ?? 'pending'; ?>">
                                        <?php echo ucfirst($order['payment_status'] ?? 'pending'); ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?php echo $order['status'] ?? 'pending'; ?>">
                                        <?php echo ucfirst($order['status'] ?? 'pending'); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($order['assigned_staff_id'] == $staffId): ?>
                                        <span class="assigned-badge">
                                            <i class="bi bi-person-check"></i> Me
                                        </span>
                                    <?php elseif ($order['assigned_staff_name']): ?>
                                        <small><?php echo htmlspecialchars($order['assigned_staff_name']); ?></small>
                                    <?php else: ?>
                                        <button class="btn-claim btn-sm" onclick="claimOrder(<?php echo $order['id']; ?>)">
                                            Claim
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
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
        $(document).ready(function() {
            // Initialize DataTable with exact column count
            if ($('#ordersTable tbody tr').length > 0) {
                $('#ordersTable').DataTable({
                    pageLength: 25,
                    order: [[1, 'desc']],
                    language: {
                        search: "_INPUT_",
                        searchPlaceholder: "Search..."
                    },
                    columnDefs: [
                        { orderable: false, targets: [7] } // Disable sorting on actions column
                    ]
                });
            }
        });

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

        // Auto-refresh every 5 minutes
        setInterval(() => {
            if (!document.hidden) {
                location.reload();
            }
        }, 300000);
    </script>
</body>
</html>