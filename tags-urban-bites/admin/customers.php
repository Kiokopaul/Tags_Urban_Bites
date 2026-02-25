<?php
// admin/customers.php
require_once '../config/app_config.php';
require_role('admin');

$conn = getDB();

// Get all customers
$stmt = $conn->query("
    SELECT 
        c.*,
        (SELECT COUNT(*) FROM orders WHERE customer_id = c.id) as total_orders,
        (SELECT SUM(total_amount) FROM orders WHERE customer_id = c.id AND payment_status = 'completed') as total_spent,
        (SELECT MAX(created_at) FROM orders WHERE customer_id = c.id) as last_order_date
    FROM customers c
    ORDER BY c.created_at DESC
");
$customers = $stmt->fetchAll();

// Get customer statistics
$stats = [
    'total' => count($customers),
    'active_today' => $conn->query("SELECT COUNT(DISTINCT customer_id) FROM orders WHERE DATE(created_at) = CURDATE()")->fetchColumn(),
    'total_orders' => $conn->query("SELECT COUNT(*) FROM orders WHERE customer_id IS NOT NULL")->fetchColumn(),
    'total_revenue' => $conn->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'completed' AND customer_id IS NOT NULL")->fetchColumn()
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers Management - Admin</title>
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
            font-size: 1.8rem;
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
        .customer-avatar {
            width: 40px;
            height: 40px;
            background: rgba(255,71,87,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
        }
        .status-active {
            background: rgba(40, 167, 69, 0.2);
            color: #28a745;
            border: 1px solid #28a745;
        }
        .action-btn {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            border: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,0.05);
            color: var(--light);
            transition: all 0.3s;
        }
        .action-btn:hover {
            background: var(--primary);
            color: white;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="../index.php" class="sidebar-brand">
            <i class="bi bi-fire me-2"></i>Admin Panel
        </a>
        
        <nav class="nav flex-column">
            <a class="nav-link" href="dashboard.php">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
            <a class="nav-link active" href="customers.php">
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

    <!-- Main Content -->
    <div class="main-content">
        <h2 class="mb-4">Customer Management</h2>

        <!-- Stats Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-value"><?php echo number_format($stats['total']); ?></div>
                            <div class="text-gray">Total Customers</div>
                        </div>
                        <i class="bi bi-people fs-1 text-primary"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-value"><?php echo number_format($stats['active_today']); ?></div>
                            <div class="text-gray">Active Today</div>
                        </div>
                        <i class="bi bi-clock-history fs-1 text-success"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-value"><?php echo number_format($stats['total_orders']); ?></div>
                            <div class="text-gray">Total Orders</div>
                        </div>
                        <i class="bi bi-bag fs-1 text-info"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="stat-value">KES <?php echo number_format($stats['total_revenue']); ?></div>
                            <div class="text-gray">Total Revenue</div>
                        </div>
                        <i class="bi bi-currency-dollar fs-1 text-warning"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Customers Table -->
        <div class="content-card">
            <table id="customersTable" class="table table-dark table-hover">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Contact</th>
                        <th>Loyalty Points</th>
                        <th>Total Orders</th>
                        <th>Total Spent</th>
                        <th>Last Order</th>
                        <th>Joined</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $customer): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="customer-avatar me-2">
                                    <i class="bi bi-person"></i>
                                </div>
                                <div>
                                    <strong><?php echo htmlspecialchars($customer['full_name']); ?></strong>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><?php echo htmlspecialchars($customer['email'] ?: 'N/A'); ?></div>
                            <small class="text-gray"><?php echo htmlspecialchars($customer['phone']); ?></small>
                        </td>
                        <td>
                            <span class="badge bg-warning text-dark"><?php echo $customer['loyalty_points'] ?? 0; ?></span>
                        </td>
                        <td>
                            <span class="fw-bold"><?php echo $customer['total_orders'] ?? 0; ?></span>
                        </td>
                        <td>
                            <span class="text-primary">KES <?php echo number_format($customer['total_spent'] ?? 0, 2); ?></span>
                        </td>
                        <td>
                            <?php echo $customer['last_order_date'] ? date('M d, Y', strtotime($customer['last_order_date'])) : 'Never'; ?>
                        </td>
                        <td>
                            <small><?php echo date('M d, Y', strtotime($customer['created_at'])); ?></small>
                        </td>
                        <td>
                            <span class="status-badge status-<?php echo $customer['status']; ?>">
                                <?php echo ucfirst($customer['status']); ?>
                            </span>
                        </td>
                        <td>
                            <button class="action-btn" onclick="viewCustomer(<?php echo $customer['id']; ?>)" title="View Details">
                                <i class="bi bi-eye"></i>
                            </button>
                            <button class="action-btn" onclick="sendMessage(<?php echo $customer['id']; ?>, '<?php echo htmlspecialchars($customer['full_name']); ?>')" title="Send Message">
                                <i class="bi bi-chat"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        $(document).ready(function() {
            $('#customersTable').DataTable({
                pageLength: 10,
                order: [[6, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search customers..."
                }
            });
        });

        function viewCustomer(id) {
            window.location.href = `customer_details.php?id=${id}`;
        }

        function sendMessage(id, name) {
            Swal.fire({
                title: `Send Message to ${name}`,
                html: `
                    <textarea id="message" class="swal2-textarea" placeholder="Type your message..."></textarea>
                `,
                showCancelButton: true,
                confirmButtonText: 'Send',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#ff4757'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Here you would implement SMS/Email sending
                    showToast(`Message sent to ${name}`, 'success');
                }
            });
        }

        function showToast(message, type) {
            // Toast implementation
            alert(message);
        }
    </script>
</body>
</html>