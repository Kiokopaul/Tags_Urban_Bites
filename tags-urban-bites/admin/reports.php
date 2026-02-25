<?php
// admin/reports.php
require_once '../config/app_config.php';
require_role('admin');

$conn = getDB();

// Get date range from request
$reportType = $_GET['type'] ?? 'sales';
$dateRange = $_GET['date_range'] ?? 'month';
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');
$compareWith = $_GET['compare'] ?? 'previous_period';
$chartType = $_GET['chart'] ?? 'bar';
$export = $_GET['export'] ?? '';

// Calculate date ranges
switch ($dateRange) {
    case 'today':
        $startDate = date('Y-m-d');
        $endDate = date('Y-m-d');
        $prevStartDate = date('Y-m-d', strtotime('-1 day'));
        $prevEndDate = date('Y-m-d', strtotime('-1 day'));
        break;
    case 'yesterday':
        $startDate = date('Y-m-d', strtotime('-1 day'));
        $endDate = date('Y-m-d', strtotime('-1 day'));
        $prevStartDate = date('Y-m-d', strtotime('-2 days'));
        $prevEndDate = date('Y-m-d', strtotime('-2 days'));
        break;
    case 'week':
        $startDate = date('Y-m-d', strtotime('monday this week'));
        $endDate = date('Y-m-d');
        $prevStartDate = date('Y-m-d', strtotime('monday last week'));
        $prevEndDate = date('Y-m-d', strtotime('sunday last week'));
        break;
    case 'month':
        $startDate = date('Y-m-01');
        $endDate = date('Y-m-d');
        $prevStartDate = date('Y-m-01', strtotime('first day of last month'));
        $prevEndDate = date('Y-m-t', strtotime('last day of last month'));
        break;
    case 'quarter':
        $quarter = ceil(date('n') / 3);
        $startDate = date('Y-') . (($quarter - 1) * 3 + 1) . '-01';
        $endDate = date('Y-m-d');
        $prevStartDate = date('Y-') . (($quarter - 2) * 3 + 1) . '-01';
        $prevEndDate = date('Y-m-t', strtotime('last day of ' . (($quarter - 1) * 3) . ' month'));
        break;
    case 'year':
        $startDate = date('Y-01-01');
        $endDate = date('Y-m-d');
        $prevStartDate = date('Y-01-01', strtotime('-1 year'));
        $prevEndDate = date('Y-12-31', strtotime('-1 year'));
        break;
    case 'custom':
        // Use provided dates
        break;
}

// ============================================
// SALES REPORT
// ============================================
if ($reportType === 'sales') {
    // Daily sales breakdown
    $dailySales = $conn->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as order_count,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as revenue,
            COALESCE(AVG(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END), 0) as avg_order_value,
            COUNT(DISTINCT customer_id) as unique_customers
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ");
    $dailySales->execute([$startDate, $endDate]);
    $dailyData = $dailySales->fetchAll();

    // Payment method breakdown
    $paymentMethods = $conn->prepare("
        SELECT 
            payment_method,
            COUNT(*) as transaction_count,
            COALESCE(SUM(total_amount), 0) as total_amount,
            COALESCE(AVG(total_amount), 0) as avg_amount,
            COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as successful,
            COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending,
            COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY payment_method
    ");
    $paymentMethods->execute([$startDate, $endDate]);
    $paymentData = $paymentMethods->fetchAll();

    // Hourly sales pattern
    $hourlySales = $conn->prepare("
        SELECT 
            HOUR(created_at) as hour,
            COUNT(*) as order_count,
            COALESCE(SUM(total_amount), 0) as revenue
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY HOUR(created_at)
        ORDER BY hour
    ");
    $hourlySales->execute([$startDate, $endDate]);
    $hourlyData = $hourlySales->fetchAll();

    // Weekday analysis
    $weekdaySales = $conn->prepare("
        SELECT 
            DAYNAME(created_at) as day_name,
            DAYOFWEEK(created_at) as day_num,
            COUNT(*) as order_count,
            COALESCE(SUM(total_amount), 0) as revenue,
            COALESCE(AVG(total_amount), 0) as avg_order
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DAYNAME(created_at), DAYOFWEEK(created_at)
        ORDER BY day_num
    ");
    $weekdaySales->execute([$startDate, $endDate]);
    $weekdayData = $weekdaySales->fetchAll();

    // Summary statistics
    $summary = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
            COALESCE(AVG(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END), 0) as avg_order_value,
            COUNT(DISTINCT customer_id) as unique_customers,
            COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as paid_orders,
            COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_orders,
            COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed_orders,
            MIN(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END) as min_order,
            MAX(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END) as max_order
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $summary->execute([$startDate, $endDate]);
    $salesSummary = $summary->fetch();

    // Comparison with previous period
    $comparison = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
            COUNT(DISTINCT customer_id) as unique_customers
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $comparison->execute([$prevStartDate, $prevEndDate]);
    $prevData = $comparison->fetch();

    // Calculate growth percentages
    $orderGrowth = $prevData['total_orders'] > 0 
        ? (($salesSummary['total_orders'] - $prevData['total_orders']) / $prevData['total_orders']) * 100 
        : 100;
    $revenueGrowth = $prevData['total_revenue'] > 0 
        ? (($salesSummary['total_revenue'] - $prevData['total_revenue']) / $prevData['total_revenue']) * 100 
        : 100;
    $customerGrowth = $prevData['unique_customers'] > 0 
        ? (($salesSummary['unique_customers'] - $prevData['unique_customers']) / $prevData['unique_customers']) * 100 
        : 100;
}

// ============================================
// PRODUCT REPORT
// ============================================
if ($reportType === 'products') {
    // Top selling products
    $topProducts = $conn->prepare("
        SELECT 
            mi.id,
            mi.name,
            mi.category,
            mi.price as unit_price,
            COUNT(DISTINCT o.id) as order_count,
            SUM(oi.quantity) as total_quantity,
            SUM(oi.subtotal) as total_revenue,
            COALESCE(AVG(r.rating), 0) as avg_rating,
            COUNT(r.id) as review_count
        FROM menu_items mi
        LEFT JOIN order_items oi ON mi.id = oi.menu_item_id
        LEFT JOIN orders o ON oi.order_id = o.id AND DATE(o.created_at) BETWEEN ? AND ?
        LEFT JOIN reviews r ON o.id = r.order_id
        GROUP BY mi.id, mi.name, mi.category, mi.price
        ORDER BY total_quantity DESC
    ");
    $topProducts->execute([$startDate, $endDate]);
    $productData = $topProducts->fetchAll();

    // Category performance
    $categoryPerformance = $conn->prepare("
        SELECT 
            mi.category,
            COUNT(DISTINCT o.id) as order_count,
            COUNT(DISTINCT mi.id) as product_count,
            SUM(oi.quantity) as items_sold,
            SUM(oi.subtotal) as revenue,
            COALESCE(AVG(r.rating), 0) as avg_rating
        FROM menu_items mi
        LEFT JOIN order_items oi ON mi.id = oi.menu_item_id
        LEFT JOIN orders o ON oi.order_id = o.id AND DATE(o.created_at) BETWEEN ? AND ?
        LEFT JOIN reviews r ON o.id = r.order_id
        GROUP BY mi.category
        ORDER BY revenue DESC
    ");
    $categoryPerformance->execute([$startDate, $endDate]);
    $categoryData = $categoryPerformance->fetchAll();

    // Inventory status
    $inventoryStatus = $conn->prepare("
        SELECT 
            mi.*,
            COALESCE(SUM(oi.quantity), 0) as total_sold,
            CASE 
                WHEN COALESCE(SUM(oi.quantity), 0) = 0 THEN 'No Sales'
                WHEN COALESCE(SUM(oi.quantity), 0) < 5 THEN 'Low Demand'
                WHEN COALESCE(SUM(oi.quantity), 0) < 20 THEN 'Medium Demand'
                ELSE 'High Demand'
            END as demand_level
        FROM menu_items mi
        LEFT JOIN order_items oi ON mi.id = oi.menu_item_id
        LEFT JOIN orders o ON oi.order_id = o.id AND DATE(o.created_at) BETWEEN ? AND ?
        GROUP BY mi.id
        ORDER BY total_sold DESC
    ");
    $inventoryStatus->execute([$startDate, $endDate]);
    $inventoryData = $inventoryStatus->fetchAll();
}

// ============================================
// CUSTOMER REPORT
// ============================================
if ($reportType === 'customers') {
    // Customer statistics
    $customerStats = $conn->prepare("
        SELECT 
            c.id,
            c.full_name,
            c.email,
            c.phone,
            c.loyalty_points,
            c.created_at as registered_date,
            COUNT(DISTINCT o.id) as total_orders,
            COALESCE(SUM(CASE WHEN o.payment_status = 'completed' THEN o.total_amount ELSE 0 END), 0) as total_spent,
            COALESCE(AVG(CASE WHEN o.payment_status = 'completed' THEN o.total_amount ELSE NULL END), 0) as avg_order_value,
            MAX(o.created_at) as last_order_date,
            COUNT(DISTINCT r.id) as review_count,
            COALESCE(AVG(r.rating), 0) as avg_rating
        FROM customers c
        LEFT JOIN orders o ON c.id = o.customer_id AND DATE(o.created_at) BETWEEN ? AND ?
        LEFT JOIN reviews r ON o.id = r.order_id
        GROUP BY c.id
        HAVING total_orders > 0 OR c.created_at BETWEEN ? AND ?
        ORDER BY total_spent DESC
    ");
    $customerStats->execute([$startDate, $endDate, $startDate, $endDate]);
    $customerData = $customerStats->fetchAll();

    // Customer segmentation
    $segments = [
        'VIP' => ['min_orders' => 10, 'min_spent' => 10000],
        'Regular' => ['min_orders' => 5, 'min_spent' => 5000],
        'Occasional' => ['min_orders' => 2, 'min_spent' => 1000],
        'New' => ['min_orders' => 1, 'min_spent' => 0]
    ];

    $customerSegments = [];
    foreach ($customerData as $customer) {
        if ($customer['total_orders'] >= 10 && $customer['total_spent'] >= 10000) {
            $segment = 'VIP';
        } elseif ($customer['total_orders'] >= 5 && $customer['total_spent'] >= 5000) {
            $segment = 'Regular';
        } elseif ($customer['total_orders'] >= 2 && $customer['total_spent'] >= 1000) {
            $segment = 'Occasional';
        } else {
            $segment = 'New';
        }
        
        if (!isset($customerSegments[$segment])) {
            $customerSegments[$segment] = [
                'count' => 0,
                'total_revenue' => 0,
                'avg_spent' => 0
            ];
        }
        $customerSegments[$segment]['count']++;
        $customerSegments[$segment]['total_revenue'] += $customer['total_spent'];
    }

    // Calculate averages
    foreach ($customerSegments as &$segment) {
        $segment['avg_spent'] = $segment['count'] > 0 ? $segment['total_revenue'] / $segment['count'] : 0;
    }
}

// ============================================
// FINANCIAL REPORT
// ============================================
if ($reportType === 'financial') {
    // Revenue by payment method
    $revenueByPayment = $conn->prepare("
        SELECT 
            payment_method,
            COUNT(*) as transaction_count,
            COALESCE(SUM(total_amount), 0) as gross_revenue,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as net_revenue,
            COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed_count,
            COALESCE(SUM(CASE WHEN payment_status = 'failed' THEN total_amount ELSE 0 END), 0) as failed_amount
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY payment_method
    ");
    $revenueByPayment->execute([$startDate, $endDate]);
    $financialData = $revenueByPayment->fetchAll();

    // Daily financial summary
    $dailyFinancial = $conn->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as revenue,
            COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'failed' THEN total_amount ELSE 0 END), 0) as failed_revenue
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE(created_at)
        ORDER BY date
    ");
    $dailyFinancial->execute([$startDate, $endDate]);
    $dailyFinancialData = $dailyFinancial->fetchAll();

    // Totals
    $totals = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_amount ELSE 0 END), 0) as total_revenue,
            COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN total_amount ELSE 0 END), 0) as pending_revenue,
            COALESCE(SUM(CASE WHEN payment_status = 'failed' THEN total_amount ELSE 0 END), 0) as failed_revenue,
            COALESCE(AVG(CASE WHEN payment_status = 'completed' THEN total_amount ELSE NULL END), 0) as avg_order_value
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $totals->execute([$startDate, $endDate]);
    $financialTotals = $totals->fetch();
}

// ============================================
// STAFF PERFORMANCE REPORT
// ============================================
if ($reportType === 'staff') {
    $staffPerformance = $conn->prepare("
        SELECT 
            u.id,
            u.full_name,
            r.role_name,
            COUNT(DISTINCT o.id) as orders_processed,
            COALESCE(SUM(CASE WHEN o.payment_status = 'completed' THEN o.total_amount ELSE 0 END), 0) as revenue_processed,
            COUNT(DISTINCT CASE WHEN o.status = 'completed' THEN o.id END) as orders_completed,
            AVG(TIMESTAMPDIFF(MINUTE, o.created_at, o.updated_at)) as avg_processing_time_minutes,
            MAX(o.created_at) as last_action
        FROM users u
        LEFT JOIN roles r ON u.role_id = r.id
        LEFT JOIN orders o ON u.id = o.user_id AND DATE(o.created_at) BETWEEN ? AND ?
        WHERE u.status = 'active'
        GROUP BY u.id
        HAVING orders_processed > 0
        ORDER BY orders_processed DESC
    ");
    $staffPerformance->execute([$startDate, $endDate]);
    $staffData = $staffPerformance->fetchAll();
}

// Handle export
if ($export) {
    $filename = APP_NAME . '_' . $reportType . '_report_' . date('Y-m-d') . '.' . $export;
    
    if ($export === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // Add headers based on report type
        switch ($reportType) {
            case 'sales':
                fputcsv($output, ['Date', 'Orders', 'Revenue', 'Avg Order', 'Unique Customers']);
                foreach ($dailyData as $row) {
                    fputcsv($output, [
                        $row['date'],
                        $row['order_count'],
                        $row['revenue'],
                        $row['avg_order_value'],
                        $row['unique_customers']
                    ]);
                }
                break;
            case 'products':
                fputcsv($output, ['Product', 'Category', 'Orders', 'Quantity', 'Revenue', 'Avg Rating']);
                foreach ($productData as $row) {
                    fputcsv($output, [
                        $row['name'],
                        $row['category'],
                        $row['order_count'],
                        $row['total_quantity'],
                        $row['total_revenue'],
                        $row['avg_rating']
                    ]);
                }
                break;
            // Add other cases as needed
        }
        
        fclose($output);
        exit;
    } elseif ($export === 'pdf') {
        // For PDF export, you'd use a library like TCPDF or Dompdf
        // This is a placeholder
        header('Location: generate_pdf.php?' . http_build_query($_GET));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <!-- DataTables -->
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- Date Range Picker -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
    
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
            --gradient-success: linear-gradient(135deg, #26de81 0%, #20bf6b 100%);
            --gradient-info: linear-gradient(135deg, #70a1ff 0%, #1e90ff 100%);
            --gradient-warning: linear-gradient(135deg, #ffa502 0%, #ff7f50 100%);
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

        /* Report Header */
        .report-header {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .report-title {
            font-size: 2rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 0.5rem;
        }

        /* Filter Card */
        .filter-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .filter-label {
            color: var(--gray);
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .filter-select, .filter-input {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 71, 87, 0.2);
            border-radius: 10px;
            color: var(--light);
            padding: 0.6rem 1rem;
            width: 100%;
        }

        .filter-select:focus, .filter-input:focus {
            border-color: var(--primary);
            outline: none;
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
            padding: 0.6rem 1.5rem;
            border-radius: 10px;
            transition: all 0.3s;
            font-weight: 500;
        }

        .btn-outline-urban:hover {
            background: var(--primary);
            color: white;
        }

        /* Stat Cards */
        .stat-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            height: 100%;
            transition: all 0.3s;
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

        .stat-trend {
            display: inline-flex;
            align-items: center;
            padding: 0.3rem 1rem;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 500;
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
            margin-bottom: 2rem;
        }

        .chart-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .chart-container {
            position: relative;
            height: 350px;
            width: 100%;
        }

        /* Table Cards */
        .table-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 71, 87, 0.1);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .table-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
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
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 1rem 0.75rem;
        }

        .table td {
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
            vertical-align: middle;
            padding: 1rem 0.75rem;
        }

        .table tbody tr:hover {
            background: rgba(255, 71, 87, 0.05);
        }

        /* Badges */
        .badge-growth {
            padding: 0.3rem 0.8rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .badge-positive {
            background: rgba(38, 222, 129, 0.1);
            color: var(--success);
            border: 1px solid var(--success);
        }

        .badge-negative {
            background: rgba(255, 71, 87, 0.1);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        /* Export Dropdown */
        .export-dropdown {
            position: relative;
            display: inline-block;
        }

        .export-menu {
            position: absolute;
            right: 0;
            top: 100%;
            background: var(--darker);
            border: 1px solid rgba(255, 71, 87, 0.2);
            border-radius: 10px;
            padding: 0.5rem;
            min-width: 150px;
            display: none;
            z-index: 1000;
        }

        .export-dropdown:hover .export-menu {
            display: block;
        }

        .export-item {
            display: block;
            padding: 0.5rem 1rem;
            color: var(--light);
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s;
        }

        .export-item:hover {
            background: rgba(255, 71, 87, 0.1);
            color: var(--primary);
        }

        /* KPI Grid */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            .sidebar.show {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
        }

        /* Print Styles */
        @media print {
            .sidebar, .filter-card, .btn-urban, .btn-outline-urban, .export-dropdown {
                display: none !important;
            }
            .main-content {
                margin-left: 0;
            }
            .report-header, .chart-card, .table-card {
                break-inside: avoid;
                border: 1px solid #ccc;
                background: white;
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
        
        <nav class="nav flex-column">
            <a class="nav-link" href="dashboard.php">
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
            <a class="nav-link active" href="reports.php">
                <i class="bi bi-graph-up"></i>Reports
            </a>
            <a class="nav-link" href="activity_logs.php">
                <i class="bi bi-journal-text"></i>Activity Logs
            </a>
            <a class="nav-link" href="settings.php">
                <i class="bi bi-gear"></i>Settings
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
        <!-- Report Header -->
        <div class="report-header d-flex justify-content-between align-items-center">
            <div>
                <h1 class="report-title">Reports & Analytics</h1>
                <p class="text-gray mb-0">Comprehensive business insights and data analysis</p>
            </div>
            <div class="export-dropdown">
                <button class="btn-urban">
                    <i class="bi bi-download me-2"></i>Export Report
                </button>
                <div class="export-menu">
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['export' => 'csv'])); ?>" class="export-item">
                        <i class="bi bi-file-earmark-spreadsheet me-2"></i>CSV
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['export' => 'pdf'])); ?>" class="export-item">
                        <i class="bi bi-file-earmark-pdf me-2"></i>PDF
                    </a>
                    <a href="#" onclick="window.print(); return false;" class="export-item">
                        <i class="bi bi-printer me-2"></i>Print
                    </a>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-card">
            <form method="GET" id="reportForm">
                <div class="row g-4">
                    <div class="col-md-2">
                        <div class="filter-label">Report Type</div>
                        <select name="type" class="filter-select" onchange="this.form.submit()">
                            <option value="sales" <?php echo $reportType == 'sales' ? 'selected' : ''; ?>>Sales Report</option>
                            <option value="products" <?php echo $reportType == 'products' ? 'selected' : ''; ?>>Product Report</option>
                            <option value="customers" <?php echo $reportType == 'customers' ? 'selected' : ''; ?>>Customer Report</option>
                            <option value="financial" <?php echo $reportType == 'financial' ? 'selected' : ''; ?>>Financial Report</option>
                            <option value="staff" <?php echo $reportType == 'staff' ? 'selected' : ''; ?>>Staff Performance</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label">Date Range</div>
                        <select name="date_range" class="filter-select" onchange="toggleCustomDates(this)">
                            <option value="today" <?php echo $dateRange == 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="yesterday" <?php echo $dateRange == 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                            <option value="week" <?php echo $dateRange == 'week' ? 'selected' : ''; ?>>This Week</option>
                            <option value="month" <?php echo $dateRange == 'month' ? 'selected' : ''; ?>>This Month</option>
                            <option value="quarter" <?php echo $dateRange == 'quarter' ? 'selected' : ''; ?>>This Quarter</option>
                            <option value="year" <?php echo $dateRange == 'year' ? 'selected' : ''; ?>>This Year</option>
                            <option value="custom" <?php echo $dateRange == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                        </select>
                    </div>
                    <div class="col-md-2" id="startDateField" style="<?php echo $dateRange != 'custom' ? 'display: none;' : ''; ?>">
                        <div class="filter-label">Start Date</div>
                        <input type="date" name="start_date" class="filter-input" value="<?php echo $startDate; ?>">
                    </div>
                    <div class="col-md-2" id="endDateField" style="<?php echo $dateRange != 'custom' ? 'display: none;' : ''; ?>">
                        <div class="filter-label">End Date</div>
                        <input type="date" name="end_date" class="filter-input" value="<?php echo $endDate; ?>">
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label">Compare With</div>
                        <select name="compare" class="filter-select">
                            <option value="previous_period" <?php echo $compareWith == 'previous_period' ? 'selected' : ''; ?>>Previous Period</option>
                            <option value="previous_year" <?php echo $compareWith == 'previous_year' ? 'selected' : ''; ?>>Previous Year</option>
                            <option value="none" <?php echo $compareWith == 'none' ? 'selected' : ''; ?>>No Comparison</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label">Chart Type</div>
                        <select name="chart" class="filter-select">
                            <option value="bar" <?php echo $chartType == 'bar' ? 'selected' : ''; ?>>Bar Chart</option>
                            <option value="line" <?php echo $chartType == 'line' ? 'selected' : ''; ?>>Line Chart</option>
                            <option value="pie" <?php echo $chartType == 'pie' ? 'selected' : ''; ?>>Pie Chart</option>
                            <option value="doughnut" <?php echo $chartType == 'doughnut' ? 'selected' : ''; ?>>Doughnut Chart</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn-urban w-100">
                            <i class="bi bi-funnel me-2"></i>Generate Report
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Report Content based on type -->
        <?php if ($reportType == 'sales'): ?>
            <!-- Sales Report -->
            <div class="kpi-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <div class="stat-label">Total Orders</div>
                    <div class="stat-value"><?php echo number_format($salesSummary['total_orders'] ?? 0); ?></div>
                    <span class="stat-trend <?php echo $orderGrowth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                        <i class="bi bi-arrow-<?php echo $orderGrowth >= 0 ? 'up' : 'down'; ?>"></i>
                        <?php echo abs(round($orderGrowth, 1)); ?>% vs previous
                    </span>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                    <div class="stat-label">Total Revenue</div>
                    <div class="stat-value">KES <?php echo number_format($salesSummary['total_revenue'] ?? 0, 2); ?></div>
                    <span class="stat-trend <?php echo $revenueGrowth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                        <i class="bi bi-arrow-<?php echo $revenueGrowth >= 0 ? 'up' : 'down'; ?>"></i>
                        <?php echo abs(round($revenueGrowth, 1)); ?>% vs previous
                    </span>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-calculator"></i>
                    </div>
                    <div class="stat-label">Avg Order Value</div>
                    <div class="stat-value">KES <?php echo number_format($salesSummary['avg_order_value'] ?? 0, 2); ?></div>
                    <span class="stat-trend">Min: KES <?php echo number_format($salesSummary['min_order'] ?? 0, 2); ?></span>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-people"></i>
                    </div>
                    <div class="stat-label">Unique Customers</div>
                    <div class="stat-value"><?php echo number_format($salesSummary['unique_customers'] ?? 0); ?></div>
                    <span class="stat-trend <?php echo $customerGrowth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                        <i class="bi bi-arrow-<?php echo $customerGrowth >= 0 ? 'up' : 'down'; ?>"></i>
                        <?php echo abs(round($customerGrowth, 1)); ?>% vs previous
                    </span>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-8">
                    <div class="chart-card">
                        <div class="chart-title">
                            <span>Daily Sales Trend</span>
                            <span class="text-gray"><?php echo date('M d', strtotime($startDate)); ?> - <?php echo date('M d, Y', strtotime($endDate)); ?></span>
                        </div>
                        <div class="chart-container">
                            <canvas id="salesTrendChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="chart-card">
                        <div class="chart-title">
                            <span>Payment Methods</span>
                            <span class="text-gray">Distribution</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="paymentChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-6">
                    <div class="chart-card">
                        <div class="chart-title">
                            <span>Hourly Sales Pattern</span>
                            <span class="text-gray">Peak Hours Analysis</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="hourlyChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="chart-card">
                        <div class="chart-title">
                            <span>Weekday Performance</span>
                            <span class="text-gray">Best Performing Days</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="weekdayChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-card">
                <div class="table-title">Daily Sales Breakdown</div>
                <div class="table-responsive">
                    <table class="table" id="salesTable">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Orders</th>
                                <th>Revenue</th>
                                <th>Avg Order Value</th>
                                <th>Unique Customers</th>
                                <th>Conversion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dailyData as $day): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($day['date'])); ?></td>
                                <td><?php echo $day['order_count']; ?></td>
                                <td>KES <?php echo number_format($day['revenue'], 2); ?></td>
                                <td>KES <?php echo number_format($day['avg_order_value'], 2); ?></td>
                                <td><?php echo $day['unique_customers']; ?></td>
                                <td>
                                    <?php 
                                    $conversion = $salesSummary['unique_customers'] > 0 
                                        ? ($day['unique_customers'] / $salesSummary['unique_customers'] * 100) 
                                        : 0;
                                    ?>
                                    <span class="badge-growth badge-positive"><?php echo round($conversion, 1); ?>%</span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($reportType == 'products'): ?>
            <!-- Product Report -->
            <div class="row">
                <div class="col-lg-8">
                    <div class="chart-card">
                        <div class="chart-title">
                            <span>Top Selling Products</span>
                            <span class="text-gray">By Revenue</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="topProductsChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="chart-card">
                        <div class="chart-title">
                            <span>Category Performance</span>
                            <span class="text-gray">Revenue Share</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="categoryChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-card">
                <div class="table-title">Product Performance Details</div>
                <div class="table-responsive">
                    <table class="table" id="productsTable">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Unit Price</th>
                                <th>Orders</th>
                                <th>Quantity Sold</th>
                                <th>Revenue</th>
                                <th>Avg Rating</th>
                                <th>Reviews</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($productData as $product): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($product['name']); ?></td>
                                <td><?php echo htmlspecialchars($product['category']); ?></td>
                                <td>KES <?php echo number_format($product['unit_price'], 2); ?></td>
                                <td><?php echo $product['order_count']; ?></td>
                                <td><?php echo $product['total_quantity']; ?></td>
                                <td>KES <?php echo number_format($product['total_revenue'], 2); ?></td>
                                <td>
                                    <?php if ($product['avg_rating'] > 0): ?>
                                        <?php echo number_format($product['avg_rating'], 1); ?> ⭐
                                    <?php else: ?>
                                        <span class="text-gray">No ratings</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $product['review_count']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($reportType == 'customers'): ?>
            <!-- Customer Report -->
            <div class="row">
                <div class="col-lg-4">
                    <div class="chart-card">
                        <div class="chart-title">Customer Segments</div>
                        <div class="chart-container">
                            <canvas id="segmentChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="chart-card">
                        <div class="chart-title">Top Customers by Spending</div>
                        <div class="chart-container">
                            <canvas id="topCustomersChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-card">
                <div class="table-title">Customer List</div>
                <div class="table-responsive">
                    <table class="table" id="customersTable">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Contact</th>
                                <th>Registered</th>
                                <th>Total Orders</th>
                                <th>Total Spent</th>
                                <th>Avg Order</th>
                                <th>Last Order</th>
                                <th>Loyalty Points</th>
                                <th>Segment</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($customerData as $customer): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($customer['full_name']); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($customer['email']); ?><br>
                                    <small><?php echo htmlspecialchars($customer['phone']); ?></small>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($customer['registered_date'])); ?></td>
                                <td><?php echo $customer['total_orders']; ?></td>
                                <td>KES <?php echo number_format($customer['total_spent'], 2); ?></td>
                                <td>KES <?php echo number_format($customer['avg_order_value'], 2); ?></td>
                                <td><?php echo $customer['last_order_date'] ? date('M d, Y', strtotime($customer['last_order_date'])) : 'Never'; ?></td>
                                <td><?php echo $customer['loyalty_points']; ?></td>
                                <td>
                                    <?php
                                    if ($customer['total_orders'] >= 10 && $customer['total_spent'] >= 10000) {
                                        echo '<span class="badge-growth badge-positive">VIP</span>';
                                    } elseif ($customer['total_orders'] >= 5 && $customer['total_spent'] >= 5000) {
                                        echo '<span class="badge-growth" style="background: rgba(112, 161, 255, 0.1); color: #70a1ff;">Regular</span>';
                                    } elseif ($customer['total_orders'] >= 2 && $customer['total_spent'] >= 1000) {
                                        echo '<span class="badge-growth" style="background: rgba(255, 165, 2, 0.1); color: #ffa502;">Occasional</span>';
                                    } else {
                                        echo '<span class="badge-growth" style="background: rgba(164, 176, 190, 0.1); color: #a4b0be;">New</span>';
                                    }
                                    ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($reportType == 'financial'): ?>
            <!-- Financial Report -->
            <div class="kpi-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                    <div class="stat-label">Gross Revenue</div>
                    <div class="stat-value">KES <?php echo number_format($financialTotals['total_revenue'] ?? 0, 2); ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div class="stat-label">Pending Revenue</div>
                    <div class="stat-value">KES <?php echo number_format($financialTotals['pending_revenue'] ?? 0, 2); ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-exclamation-triangle"></i>
                    </div>
                    <div class="stat-label">Failed Transactions</div>
                    <div class="stat-value">KES <?php echo number_format($financialTotals['failed_revenue'] ?? 0, 2); ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-graph-up"></i>
                    </div>
                    <div class="stat-label">Avg Order Value</div>
                    <div class="stat-value">KES <?php echo number_format($financialTotals['avg_order_value'] ?? 0, 2); ?></div>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-8">
                    <div class="chart-card">
                        <div class="chart-title">Daily Revenue Trend</div>
                        <div class="chart-container">
                            <canvas id="financialTrendChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="chart-card">
                        <div class="chart-title">Revenue by Payment Method</div>
                        <div class="chart-container">
                            <canvas id="financialPieChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        <?php elseif ($reportType == 'staff'): ?>
            <!-- Staff Performance Report -->
            <div class="table-card">
                <div class="table-title">Staff Performance Metrics</div>
                <div class="table-responsive">
                    <table class="table" id="staffTable">
                        <thead>
                            <tr>
                                <th>Staff Member</th>
                                <th>Role</th>
                                <th>Orders Processed</th>
                                <th>Revenue Handled</th>
                                <th>Completed Orders</th>
                                <th>Avg Processing Time</th>
                                <th>Last Action</th>
                                <th>Efficiency</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($staffData as $staff): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($staff['full_name']); ?></td>
                                <td><?php echo ucfirst($staff['role_name']); ?></td>
                                <td><?php echo $staff['orders_processed']; ?></td>
                                <td>KES <?php echo number_format($staff['revenue_processed'], 2); ?></td>
                                <td><?php echo $staff['orders_completed']; ?></td>
                                <td><?php echo round($staff['avg_processing_time_minutes']); ?> mins</td>
                                <td><?php echo date('M d, H:i', strtotime($staff['last_action'])); ?></td>
                                <td>
                                    <?php 
                                    $efficiency = $staff['orders_processed'] > 0 
                                        ? ($staff['orders_completed'] / $staff['orders_processed'] * 100) 
                                        : 0;
                                    ?>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar" style="width: <?php echo $efficiency; ?>%; background: var(--gradient);"></div>
                                    </div>
                                    <small><?php echo round($efficiency); ?>%</small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    <script>
        // Toggle custom date fields
        function toggleCustomDates(select) {
            const show = select.value === 'custom';
            document.getElementById('startDateField').style.display = show ? 'block' : 'none';
            document.getElementById('endDateField').style.display = show ? 'block' : 'none';
        }

        // Initialize DataTables
        $(document).ready(function() {
            $('#salesTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']]
            });
            $('#productsTable').DataTable({ pageLength: 10 });
            $('#customersTable').DataTable({ pageLength: 10 });
            $('#staffTable').DataTable({ pageLength: 10 });
        });

        <?php if ($reportType == 'sales'): ?>
        // Sales Trend Chart
        new Chart(document.getElementById('salesTrendChart'), {
            type: '<?php echo $chartType; ?>',
            data: {
                labels: <?php echo json_encode(array_column($dailyData, 'date')); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode(array_column($dailyData, 'revenue')); ?>,
                    borderColor: '#ff4757',
                    backgroundColor: 'rgba(255, 71, 87, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Orders',
                    data: <?php echo json_encode(array_column($dailyData, 'order_count')); ?>,
                    borderColor: '#ffa502',
                    backgroundColor: 'rgba(255, 165, 2, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        ticks: { color: '#a4b0be' }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        ticks: { color: '#a4b0be' },
                        grid: { drawOnChartArea: false }
                    }
                }
            }
        });

        // Payment Methods Chart
        new Chart(document.getElementById('paymentChart'), {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($paymentData, 'payment_method')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($paymentData, 'total_amount')); ?>,
                    backgroundColor: ['#ff4757', '#26de81', '#70a1ff', '#ffa502']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: '#a4b0be' } }
                }
            }
        });

        // Hourly Chart
        new Chart(document.getElementById('hourlyChart'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($hourlyData, 'hour')); ?>,
                datasets: [{
                    label: 'Orders',
                    data: <?php echo json_encode(array_column($hourlyData, 'order_count')); ?>,
                    borderColor: '#ff4757',
                    fill: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: { title: { display: true, text: 'Hour of Day', color: '#a4b0be' } }
                }
            }
        });

        // Weekday Chart
        new Chart(document.getElementById('weekdayChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($weekdayData, 'day_name')); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode(array_column($weekdayData, 'revenue')); ?>,
                    backgroundColor: '#ff4757'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
        <?php endif; ?>

        <?php if ($reportType == 'products'): ?>
        // Top Products Chart
        new Chart(document.getElementById('topProductsChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_slice(array_column($productData, 'name'), 0, 5)); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode(array_slice(array_column($productData, 'total_revenue'), 0, 5)); ?>,
                    backgroundColor: '#ff4757'
                }, {
                    label: 'Quantity',
                    data: <?php echo json_encode(array_slice(array_column($productData, 'total_quantity'), 0, 5)); ?>,
                    backgroundColor: '#26de81'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });

        // Category Chart
        new Chart(document.getElementById('categoryChart'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_column($categoryData, 'category')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($categoryData, 'revenue')); ?>,
                    backgroundColor: ['#ff4757', '#ffa502', '#26de81', '#70a1ff', '#ff6b81']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: '#a4b0be' } }
                }
            }
        });
        <?php endif; ?>

        <?php if ($reportType == 'customers'): ?>
        // Customer Segments Chart
        new Chart(document.getElementById('segmentChart'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_keys($customerSegments)); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($customerSegments, 'count')); ?>,
                    backgroundColor: ['#ff4757', '#ffa502', '#26de81', '#70a1ff']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: '#a4b0be' } }
                }
            }
        });

        // Top Customers Chart
        new Chart(document.getElementById('topCustomersChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_slice(array_column($customerData, 'full_name'), 0, 5)); ?>,
                datasets: [{
                    label: 'Total Spent',
                    data: <?php echo json_encode(array_slice(array_column($customerData, 'total_spent'), 0, 5)); ?>,
                    backgroundColor: '#ff4757'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
        <?php endif; ?>

        <?php if ($reportType == 'financial'): ?>
        // Financial Trend Chart
        new Chart(document.getElementById('financialTrendChart'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($dailyFinancialData, 'date')); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode(array_column($dailyFinancialData, 'revenue')); ?>,
                    borderColor: '#26de81',
                    backgroundColor: 'rgba(38, 222, 129, 0.1)',
                    fill: true
                }, {
                    label: 'Failed',
                    data: <?php echo json_encode(array_column($dailyFinancialData, 'failed_revenue')); ?>,
                    borderColor: '#ff4757',
                    backgroundColor: 'rgba(255, 71, 87, 0.1)',
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });

        // Financial Pie Chart
        new Chart(document.getElementById('financialPieChart'), {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($financialData, 'payment_method')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($financialData, 'net_revenue')); ?>,
                    backgroundColor: ['#26de81', '#ffa502', '#ff4757']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: '#a4b0be' } }
                }
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>