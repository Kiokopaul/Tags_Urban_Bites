<?php
// api/download_report.php
require_once '../config/app_config.php';
require_role(['manager', 'admin']);

$period = $_GET['period'] ?? 'monthly';
$startDate = date('Y-m-01');
$endDate = date('Y-m-t');

try {
    $stmt = $pdo->prepare("SELECT 
        o.order_number, o.total_amount, o.tax_amount, o.payment_method, o.mpesa_receipt,
        o.status, o.payment_status, o.created_at,
        u.full_name, u.email, u.phone
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        WHERE o.created_at BETWEEN ? AND ?
        ORDER BY o.created_at DESC");
    $stmt->execute([$startDate, $endDate]);
    $orders = $stmt->fetchAll();
    
    // Generate CSV
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="report_' . $period . '_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Order #', 'Customer', 'Email', 'Phone', 'Amount', 'Tax', 'Payment Method', 'M-Pesa Receipt', 'Status', 'Payment Status', 'Date']);
    
    foreach ($orders as $order) {
        fputcsv($output, [
            $order['order_number'],
            $order['full_name'] ?? 'Guest',
            $order['email'] ?? '',
            $order['phone'] ?? '',
            $order['total_amount'],
            $order['tax_amount'],
            $order['payment_method'],
            $order['mpesa_receipt'] ?? '',
            $order['status'],
            $order['payment_status'],
            $order['created_at']
        ]);
    }
    
    fclose($output);
} catch (Exception $e) {
    die('Error generating report: ' . $e->getMessage());
}
?>