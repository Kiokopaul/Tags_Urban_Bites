<?php
// admin/activity_logs.php
require_once '../config/app_config.php';
require_role('admin');

$conn = getDB();

// Create activity_logs table if it doesn't exist
$conn->exec("
    CREATE TABLE IF NOT EXISTS activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        user_name VARCHAR(100),
        action VARCHAR(50),
        details TEXT,
        ip_address VARCHAR(45),
        user_agent TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user (user_id),
        INDEX idx_action (action),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Get logs with filters
$actionFilter = $_GET['action'] ?? '';
$userFilter = $_GET['user'] ?? '';
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

$query = "
    SELECT l.*, 
           CASE 
               WHEN l.user_id IS NOT NULL THEN 
                   (SELECT full_name FROM users WHERE id = l.user_id)
               ELSE 'System'
           END as full_name
    FROM activity_logs l
    WHERE DATE(l.created_at) BETWEEN ? AND ?
";

$params = [$dateFrom, $dateTo];

if ($actionFilter) {
    $query .= " AND l.action = ?";
    $params[] = $actionFilter;
}

if ($userFilter) {
    $query .= " AND l.user_id = ?";
    $params[] = $userFilter;
}

$query .= " ORDER BY l.created_at DESC LIMIT 1000";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Get unique actions for filter
$actions = $conn->query("SELECT DISTINCT action FROM activity_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

// Get users for filter
$users = $conn->query("SELECT id, full_name FROM users WHERE status = 'active' ORDER BY full_name")->fetchAll();

// Get summary stats
$stats = [
    'total_24h' => $conn->query("SELECT COUNT(*) FROM activity_logs WHERE created_at >= NOW() - INTERVAL 24 HOUR")->fetchColumn(),
    'total_7d' => $conn->query("SELECT COUNT(*) FROM activity_logs WHERE created_at >= NOW() - INTERVAL 7 DAY")->fetchColumn(),
    'unique_users' => $conn->query("SELECT COUNT(DISTINCT user_id) FROM activity_logs WHERE created_at >= NOW() - INTERVAL 7 DAY")->fetchColumn(),
    'top_action' => $conn->query("SELECT action FROM activity_logs WHERE created_at >= NOW() - INTERVAL 7 DAY GROUP BY action ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn()
];

// Helper function to log activity
function log_activity($user_id, $action, $details) {
    global $conn;
    
    // Get user name
    $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, user_name, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $user_id,
        $user ? $user['full_name'] : 'Unknown',
        $action,
        $details,
        $_SERVER['REMOTE_ADDR'] ?? '',
        $_SERVER['HTTP_USER_AGENT'] ?? ''
    ]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs - Admin</title>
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
        .filter-card {
            background: rgba(255,255,255,0.02);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1.5rem;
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
        .action-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .action-add { background: rgba(40, 167, 69, 0.2); color: #28a745; }
        .action-edit { background: rgba(255, 193, 7, 0.2); color: #ffc107; }
        .action-delete { background: rgba(220, 53, 69, 0.2); color: #dc3545; }
        .action-login { background: rgba(23, 162, 184, 0.2); color: #17a2b8; }
        .action-logout { background: rgba(108, 117, 125, 0.2); color: #6c757d; }
        .btn-urban {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            transition: all 0.3s;
        }
        .btn-urban:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255,71,87,0.3);
            color: white;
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
            <a class="nav-link" href="transactions.php">
                <i class="bi bi-currency-exchange"></i>Transactions
            </a>
            <a class="nav-link" href="reports.php">
                <i class="bi bi-graph-up"></i>Reports
            </a>
            <a class="nav-link active" href="activity_logs.php">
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
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1">Activity Logs</h2>
                <p class="text-gray mb-0">Monitor all system activities</p>
            </div>
            <button class="btn-urban" onclick="exportLogs()">
                <i class="bi bi-download me-2"></i>Export Logs
            </button>
        </div>

        <!-- Stats Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($stats['total_24h']); ?></div>
                    <div class="text-gray">Last 24 Hours</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($stats['total_7d']); ?></div>
                    <div class="text-gray">Last 7 Days</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($stats['unique_users']); ?></div>
                    <div class="text-gray">Active Users</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $stats['top_action'] ?: 'N/A'; ?></div>
                    <div class="text-gray">Most Common Action</div>
                </div>
            </div>
        </div>

        <!-- Filters -->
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
                <div class="col-md-2">
                    <label class="form-label">Action</label>
                    <select name="action" class="form-select">
                        <option value="">All Actions</option>
                        <?php foreach ($actions as $action): ?>
                        <option value="<?php echo $action; ?>" <?php echo $actionFilter == $action ? 'selected' : ''; ?>>
                            <?php echo ucfirst($action); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">User</label>
                    <select name="user" class="form-select">
                        <option value="">All Users</option>
                        <?php foreach ($users as $user): ?>
                        <option value="<?php echo $user['id']; ?>" <?php echo $userFilter == $user['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($user['full_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn-urban w-100">Apply Filters</button>
                </div>
            </form>
        </div>

        <!-- Logs Table -->
        <div class="content-card">
            <table id="logsTable" class="table table-dark table-hover">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Details</th>
                        <th>IP Address</th>
                        <th>Device</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td>
                            <small><?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?></small>
                        </td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="me-2" style="width: 30px; height: 30px; background: rgba(255,71,87,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi bi-person"></i>
                                </div>
                                <div>
                                    <strong><?php echo htmlspecialchars($log['full_name']); ?></strong>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="action-badge action-<?php echo $log['action']; ?>">
                                <?php echo ucfirst($log['action']); ?>
                            </span>
                        </td>
                        <td>
                            <small><?php echo htmlspecialchars($log['details']); ?></small>
                        </td>
                        <td>
                            <small class="text-gray"><?php echo $log['ip_address'] ?: 'N/A'; ?></small>
                        </td>
                        <td>
                            <small class="text-gray">
                                <?php 
                                $ua = $log['user_agent'];
                                if (strpos($ua, 'Mobile') !== false) echo '📱 Mobile';
                                elseif (strpos($ua, 'Windows') !== false) echo '💻 Windows';
                                elseif (strpos($ua, 'Mac') !== false) echo '🍎 Mac';
                                else echo '🌐 Other';
                                ?>
                            </small>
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
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        $(document).ready(function() {
            $('#logsTable').DataTable({
                pageLength: 25,
                order: [[0, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search logs..."
                }
            });
        });

        function exportLogs() {
            Swal.fire({
                title: 'Export Logs',
                text: 'Choose export format',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'CSV',
                cancelButtonText: 'Cancel',
                showDenyButton: true,
                denyButtonText: 'PDF'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Export as CSV
                    window.location.href = 'export_logs.php?format=csv&<?php echo http_build_query($_GET); ?>';
                } else if (result.isDenied) {
                    // Export as PDF
                    window.location.href = 'export_logs.php?format=pdf&<?php echo http_build_query($_GET); ?>';
                }
            });
        }
    </script>
</body>
</html>