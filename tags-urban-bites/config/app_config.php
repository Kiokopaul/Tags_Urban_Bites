<?php
// config/app_config.php
session_start();

// Application constants
define('APP_NAME', 'Tag\'s Urban Bites');
define('APP_URL', 'http://localhost/tags-urban-bites'); // Update this to your actual URL

// Tax rate - CHANGED FROM 0.06 TO 0
define('TAX_RATE', 0); // Tax removed

// Pagination
define('ITEMS_PER_PAGE', 12);

// WhatsApp number
define('WHATSAPP_NUMBER', '254116090469');

// Include database configuration
require_once __DIR__ . '/database.php';

// Set timezone
date_default_timezone_set('Africa/Nairobi');

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CSRF Protection - Generate token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================
// CSRF PROTECTION FUNCTIONS
// ============================================

/**
 * Generate CSRF token
 */
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verify_csrf($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Check and verify CSRF token from POST request
 */
function check_csrf() {
    $token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($token)) {
        $_SESSION['error'] = 'Invalid security token. Please try again.';
        header('Location: ../index.php');
        exit;
    }
}

// ============================================
// AUTHENTICATION HELPER FUNCTIONS
// ============================================

/**
 * Check if user is logged in (either customer or staff)
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) || isset($_SESSION['customer_id']);
}

/**
 * Check if customer is logged in
 */
function is_customer_logged_in() {
    return isset($_SESSION['customer_id']) && !isset($_SESSION['user_id']);
}

/**
 * Check if internal user (staff/manager/admin) is logged in
 */
function is_user_logged_in() {
    return isset($_SESSION['user_id']);
}

/**
 * Get current user's role
 */
function get_current_role() {
    if (isset($_SESSION['role'])) {
        return $_SESSION['role'];
    }
    if (is_customer_logged_in()) {
        return 'customer';
    }
    return 'guest';
}

/**
 * Get current user's ID
 */
function get_current_user_id() {
    if (isset($_SESSION['user_id'])) {
        return $_SESSION['user_id'];
    }
    if (isset($_SESSION['customer_id'])) {
        return $_SESSION['customer_id'];
    }
    return null;
}

/**
 * Redirect to a URL
 */
function redirect($url) {
    header("Location: $url");
    exit;
}

/**
 * Check if user has specific role
 */
function has_role($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

/**
 * Require authentication - redirect to login if not authenticated
 */
function require_auth() {
    if (!is_logged_in()) {
        $_SESSION['error'] = 'Please login to continue';
        redirect('../index.php');
    }
}

/**
 * Require specific role - redirect if not authorized
 */
function require_role($role) {
    require_auth();
    if (!has_role($role)) {
        $_SESSION['error'] = 'You do not have permission to access this page';
        redirect('../index.php');
    }
}

// ============================================
// INPUT VALIDATION FUNCTIONS
// ============================================

/**
 * Sanitize input string
 */
function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

/**
 * Validate email
 */
function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Validate phone number (Kenyan format)
 */
function validate_phone($phone) {
    // Remove any non-numeric characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Check if it's a valid Kenyan number
    if (preg_match('/^(?:254|\+254|0)?((7|1)[0-9]{8})$/', $phone, $matches)) {
        return '254' . $matches[1];
    }
    return false;
}

// ============================================
// DATABASE HELPER FUNCTIONS
// ============================================

/**
 * Get database connection
 */
function getDB() {
    global $conn;
    return $conn;
}

/**
 * Execute query with parameters
 */
function executeQuery($sql, $params = []) {
    global $conn;
    try {
        $stmt = $conn->prepare($sql);
        if ($params) {
            $stmt->execute($params);
        } else {
            $stmt->execute();
        }
        return $stmt;
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

// ============================================
// MESSAGE AND NOTIFICATION FUNCTIONS
// ============================================

/**
 * Set flash message
 */
function set_flash_message($type, $message) {
    $_SESSION['flash'][$type] = $message;
}

/**
 * Get flash message
 */
function get_flash_message($type) {
    if (isset($_SESSION['flash'][$type])) {
        $message = $_SESSION['flash'][$type];
        unset($_SESSION['flash'][$type]);
        return $message;
    }
    return null;
}

/**
 * Display flash messages
 */
function display_flash_messages() {
    $types = ['success', 'error', 'info', 'warning'];
    foreach ($types as $type) {
        $message = get_flash_message($type);
        if ($message) {
            echo "<div class='alert alert-{$type} alert-dismissible fade show' role='alert'>
                    {$message}
                    <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                  </div>";
        }
    }
}

// ============================================
// CART HELPER FUNCTIONS
// ============================================

/**
 * Calculate cart totals
 */
function calculate_cart_totals($cart_items) {
    $subtotal = 0;
    foreach ($cart_items as $item) {
        $subtotal += $item['price'] * $item['quantity'];
    }
    $tax = $subtotal * TAX_RATE;
    $total = $subtotal + $tax;
    
    return [
        'subtotal' => $subtotal,
        'tax' => $tax,
        'total' => $total
    ];
}

// ============================================
// ORDER HELPER FUNCTIONS
// ============================================

/**
 * Generate unique order number
 */
function generate_order_number() {
    return 'ORD-' . strtoupper(uniqid()) . '-' . date('Ymd');
}

/**
 * Format currency
 */
function format_currency($amount) {
    return 'KES ' . number_format($amount, 2);
}

// Initialize CSRF token on every page load
generate_csrf_token();
?>