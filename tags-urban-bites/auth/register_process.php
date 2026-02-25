<?php
// auth/register_process.php
require_once '../config/app_config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../index.php");
    exit;
}

verify_csrf($_POST['csrf_token'] ?? '');

$fullName = trim($_POST['fullName'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';

$errors = [];

if (empty($fullName)) $errors[] = "Full name is required";
if (empty($email)) $errors[] = "Email is required";
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
if (empty($phone)) $errors[] = "Phone number is required";
if (!preg_match('/^2547\d{8}$/', $phone)) $errors[] = "Phone must be in format 2547XXXXXXXX";
if (empty($password)) $errors[] = "Password is required";
if (strlen($password) < 6) $errors[] = "Password must be at least 6 characters";

if (empty($errors)) {
    try {
        // Check if email/phone exists in customers table
        $checkStmt = $pdo->prepare("SELECT id FROM customers WHERE email = ? OR phone = ?");
        $checkStmt->execute([$email, $phone]);
        if ($checkStmt->fetch()) {
            $_SESSION['register_error'] = "Email or phone already registered. Please login instead.";
            header("Location: ../index.php");
            exit;
        }
        
        // Check if email/phone exists in users table (internal)
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? OR phone = ?");
        $checkStmt->execute([$email, $phone]);
        if ($checkStmt->fetch()) {
            $_SESSION['register_error'] = "This email/phone is registered as staff. Please contact support.";
            header("Location: ../index.php");
            exit;
        }
        
        // Create new customer
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $insertStmt = $pdo->prepare("
            INSERT INTO customers (full_name, email, phone, password, status, loyalty_points) 
            VALUES (?, ?, ?, ?, 'active', 0)
        ");
        $insertStmt->execute([$fullName, $email, $phone, $hashedPassword]);
        
        $newCustomerId = $pdo->lastInsertId();
        
        // Auto-login after registration
        session_regenerate_id(true);
        $_SESSION['customer_id'] = $newCustomerId;
        $_SESSION['full_name'] = $fullName;
        $_SESSION['email'] = $email;
        $_SESSION['phone'] = $phone;
        $_SESSION['user_type'] = 'customer';
        $_SESSION['loyalty_points'] = 0;
        
        // Log activity
        $logStmt = $pdo->prepare("INSERT INTO activity_logs (customer_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
        $logStmt->execute([$newCustomerId, 'register', 'New customer registered', $_SERVER['REMOTE_ADDR'] ?? '']);
        
        // Merge pending cart
        if (isset($_SESSION['pending_cart']) && !empty($_SESSION['pending_cart'])) {
            foreach ($_SESSION['pending_cart'] as $item) {
                try {
                    $cartStmt = $pdo->prepare("INSERT INTO cart (customer_id, menu_item_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + ?");
                    $cartStmt->execute([$newCustomerId, $item['id'], $item['quantity'], $item['quantity']]);
                } catch (Exception $e) {}
            }
            unset($_SESSION['pending_cart']);
        }
        
        header("Location: ../index.php?registered=success");
        exit;
        
    } catch (Exception $e) {
        error_log("Registration error: " . $e->getMessage());
        $_SESSION['register_error'] = "Registration failed. Please try again.";
        header("Location: ../index.php");
        exit;
    }
} else {
    $_SESSION['register_error'] = "Validation failed";
    $_SESSION['register_errors'] = $errors;
    header("Location: ../index.php");
    exit;
}
?>