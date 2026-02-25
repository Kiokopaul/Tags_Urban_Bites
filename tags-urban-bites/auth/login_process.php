<?php
// auth/login_process.php
require_once '../config/app_config.php';

// Check CSRF token
check_csrf();

// Get form data
$username = sanitize_input($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

// Validate input
if (empty($username) || empty($password)) {
    $_SESSION['login_error'] = 'Please fill in all fields';
    redirect('../index.php');
}

try {
    $conn = getDB();
    $user = null;
    $userType = null;
    
    // Check if username is email or phone
    $isEmail = filter_var($username, FILTER_VALIDATE_EMAIL);
    
    if ($isEmail) {
        // Try internal users table first (staff)
        $sql = "SELECT u.*, r.role_name 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.id 
                WHERE u.email = ? AND u.status = 'active'";
        $stmt = executeQuery($sql, [$username]);
        
        if ($stmt && $stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            $userType = 'internal';
        } else {
            // If not found in internal users, try customers table
            $sql = "SELECT * FROM customers WHERE email = ? AND status = 'active'";
            $stmt = executeQuery($sql, [$username]);
            
            if ($stmt && $stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $userType = 'customer';
            }
        }
    } else {
        // Login with phone
        $phone = validate_phone($username);
        if (!$phone) {
            $_SESSION['login_error'] = 'Invalid phone number format. Use 2547XXXXXXXX';
            redirect('../index.php');
        }
        
        // Try internal users table first (staff)
        $sql = "SELECT u.*, r.role_name 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.id 
                WHERE u.phone = ? AND u.status = 'active'";
        $stmt = executeQuery($sql, [$phone]);
        
        if ($stmt && $stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            $userType = 'internal';
        } else {
            // If not found in internal users, try customers table
            $sql = "SELECT * FROM customers WHERE phone = ? AND status = 'active'";
            $stmt = executeQuery($sql, [$phone]);
            
            if ($stmt && $stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $userType = 'customer';
            }
        }
    }
    
    // If user found, verify password
    if ($user && password_verify($password, $user['password'])) {
        
        // Set session variables based on user type
        if ($userType === 'internal') {
            // Internal user (staff/manager/admin)
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['phone'] = $user['phone'];
            $_SESSION['role'] = strtolower($user['role_name'] ?? 'staff');
            
            // Regenerate session ID for security
            session_regenerate_id(true);
            
            // Redirect based on role
            switch ($_SESSION['role']) {
                case 'admin':
                    redirect('../admin/dashboard.php');
                    break;
                case 'manager':
                    redirect('../manager/dashboard.php');
                    break;
                case 'staff':
                    redirect('../staff/dashboard.php');
                    break;
                default:
                    redirect('../index.php?login=success');
            }
            
        } else {
            // Customer user
            $_SESSION['customer_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'] ?? '';
            $_SESSION['phone'] = $user['phone'];
            $_SESSION['role'] = 'customer';
            
            // Regenerate session ID
            session_regenerate_id(true);
            
            // Redirect to home page
            redirect('../index.php?login=success');
        }
        
    } else {
        // User not found or invalid password
        $_SESSION['login_error'] = 'Invalid username or password';
    }
    
} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    $_SESSION['login_error'] = 'Login failed. Please try again.';
}

redirect('../index.php');
?>