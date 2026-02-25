<?php
// index.php
require_once 'config/app_config.php';

// Check for messages
$loginSuccess = isset($_GET['login']) && $_GET['login'] === 'success';
$registerSuccess = isset($_GET['registered']) && $_GET['registered'] === 'success';
$logoutSuccess = isset($_GET['logout']) && $_GET['logout'] === 'success';

// Clear session messages
$displayLoginError = $_SESSION['login_error'] ?? null;
$displayRegisterError = $_SESSION['register_error'] ?? null;
$displayRegisterErrors = $_SESSION['register_errors'] ?? [];
unset($_SESSION['login_error'], $_SESSION['register_error'], $_SESSION['register_errors']);

// Get user info if logged in (customer or internal user)
$isLoggedIn = is_logged_in();
$isCustomer = is_customer_logged_in();
$isInternalUser = is_user_logged_in();
$userRole = get_current_role();

$userName = $_SESSION['full_name'] ?? 'Customer';
$userEmail = $_SESSION['email'] ?? '';
$userPhone = $_SESSION['phone'] ?? '';

// Determine dashboard link based on role
$dashboardLink = 'index.php';
$dashboardLabel = 'Dashboard';
$showDashboard = false;

if (is_user_logged_in()) {
    $showDashboard = true;
    if ($userRole === 'admin') {
        $dashboardLink = 'admin/dashboard.php';
        $dashboardLabel = 'Admin Dashboard';
    } elseif ($userRole === 'manager') {
        $dashboardLink = 'manager/dashboard.php';
        $dashboardLabel = 'Manager Dashboard';
    } elseif ($userRole === 'staff') {
        $dashboardLink = 'staff/dashboard.php';
        $dashboardLabel = 'Staff Dashboard';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tag's Urban Bites | Premium Food Delivery</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- SweetAlert2 -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary: #ff4757;
            --primary-dark: #ff3838;
            --accent: #ffa502;
            --dark: #2f3542;
            --darker: #1e272e;
            --light: #f1f2f6;
            --gray: #a4b0be;
            --success: #26de81;
            --gradient: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
            --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            background: var(--darker);
            color: var(--light);
            line-height: 1.6;
        }
        
        /* Navbar */
        .navbar {
            background: rgba(30, 39, 46, 0.95) !important;
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(255, 71, 87, 0.1);
            padding: 1rem 0;
        }
        
        .navbar-brand {
            font-weight: 800;
            font-size: 1.8rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .nav-link {
            color: var(--light) !important;
            font-weight: 500;
            padding: 0.5rem 1.2rem !important;
            border-radius: 50px;
            transition: var(--transition);
        }
        
        .nav-link:hover {
            color: var(--primary) !important;
            background: rgba(255,71,87,0.1);
        }
        
        .btn-urban {
            background: var(--gradient);
            color: white;
            font-weight: 600;
            padding: 0.75rem 2rem;
            border-radius: 50px;
            border: none;
            transition: var(--transition);
        }
        
        .btn-urban:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            color: white;
        }
        
        /* Hero */
        .hero {
            min-height: 100vh;
            display: flex;
            align-items: center;
            position: relative;
            padding: 120px 0 80px;
            background: url('https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=1920') center/cover;
        }
        
        .hero::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
        }
        
        .hero-content { position: relative; z-index: 1; }
        
        .hero h1 {
            font-size: 4rem;
            font-weight: 800;
            margin-bottom: 1.5rem;
        }
        
        .text-gradient {
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        /* Menu Cards */
        .menu-section { padding: 60px 0; background: var(--darker); }
        
        .food-card {
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 24px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            cursor: pointer;
            transition: var(--transition);
            position: relative;
        }
        
        .food-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary);
        }
        
        .food-card.selected {
            background: linear-gradient(135deg, rgba(255,71,87,0.15) 0%, rgba(255,71,87,0.05) 100%);
            border-color: var(--primary);
        }
        
        .food-card.selected::after {
            content: '✓';
            position: absolute;
            top: 1rem; right: 1rem;
            width: 30px; height: 30px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        /* Cart */
        .cart-sidebar {
            position: sticky;
            top: 100px;
            background: rgba(255,255,255,0.02);
            border: 1px solid rgba(255,71,87,0.1);
            border-radius: 30px;
            padding: 2rem;
        }
        
        .cart-item {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem;
            background: rgba(255,255,255,0.03);
            border-radius: 15px;
            margin-bottom: 0.75rem;
        }
        
        .checkout-btn {
            width: 100%;
            padding: 1rem;
            border: none;
            border-radius: 15px;
            background: var(--gradient);
            color: white;
            font-weight: 600;
        }
        
        .checkout-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        
        /* Role Badge */
        .role-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            margin-left: 0.5rem;
        }
        
        .role-admin { background: #dc3545; }
        .role-manager { background: #fd7e14; }
        .role-staff { background: #0d6efd; }
        .role-customer { background: #28a745; }
        
        /* Modal */
        .modal-content {
            background: var(--darker);
            border: 1px solid rgba(255,71,87,0.2);
            border-radius: 30px;
        }
        
        .form-control {
            background: rgba(0,0,0,0.3);
            border: 1px solid rgba(255,71,87,0.2);
            border-radius: 15px;
            color: var(--light);
        }
        
        .form-control:focus {
            background: rgba(0,0,0,0.4);
            border-color: var(--primary);
            color: var(--light);
        }
        
        /* Toast */
        .toast-container {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            z-index: 9999;
        }
        
        .urban-toast {
            background: rgba(30, 39, 46, 0.95);
            border: 1px solid rgba(255,71,87,0.3);
            border-radius: 15px;
            padding: 1rem 1.5rem;
            margin-bottom: 1rem;
            color: white;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .hero h1 { font-size: 2.5rem; }
            .cart-sidebar { position: static; margin-top: 2rem; }
        }
    </style>
</head>
<body>

<!-- Hidden Auth Data -->
<span id="user-auth-status" style="display: none;"><?php echo $isLoggedIn ? 'authenticated' : 'guest'; ?></span>
<span id="user-name" style="display: none;"><?php echo htmlspecialchars($userName); ?></span>
<span id="user-email" style="display: none;"><?php echo htmlspecialchars($userEmail); ?></span>
<span id="user-phone" style="display: none;"><?php echo htmlspecialchars($userPhone); ?></span>
<span id="user-role" style="display: none;"><?php echo htmlspecialchars($userRole); ?></span>
<span id="csrf-token" style="display: none;"><?php echo $_SESSION['csrf_token']; ?></span>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- ============================================
NAVIGATION BAR
============================================ -->
<nav class="navbar navbar-expand-lg navbar-dark fixed-top">
    <div class="container">
        <a class="navbar-brand" href="index.php">
            <i class="bi bi-fire me-2"></i>Tag's Urban Bites
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <!-- Main Navigation -->
                <li class="nav-item">
                    <a class="nav-link" href="index.php"><i class="bi bi-house me-1"></i>Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="#menu-section"><i class="bi bi-menu-app me-1"></i>Menu</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="#about-section"><i class="bi bi-info-circle me-1"></i>About Us</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="https://wa.me/<?php echo $whatsappNumber; ?>" target="_blank">
                        <i class="bi bi-whatsapp me-1"></i>Contact Us
                    </a>
                </li>
                
<!-- User Dropdown - FIXED FOR INTERNAL USERS -->
<?php if (!$isLoggedIn): ?>
<li class="nav-item">
    <button class="btn btn-urban ms-2" data-bs-toggle="modal" data-bs-target="#loginModal">
        <i class="bi bi-box-arrow-in-right me-2"></i>Login
    </button>
</li>
<?php else: ?>
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="navbarDropdown" role="button"
       data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-person-circle me-1 fs-5"></i>
        <span id="nav-username" class="me-1"><?php echo htmlspecialchars($userName); ?></span>
        
        <?php if ($isInternalUser): ?>
            <?php if ($userRole === 'admin'): ?>
            <span class="badge bg-danger role-badge">ADMIN</span>
            <?php elseif ($userRole === 'manager'): ?>
            <span class="badge bg-warning text-dark role-badge">MANAGER</span>
            <?php elseif ($userRole === 'staff'): ?>
            <span class="badge bg-info text-dark role-badge">STAFF</span>
            <?php endif; ?>
        <?php elseif ($isCustomer): ?>
            <span class="badge bg-success role-badge">CUSTOMER</span>
        <?php endif; ?>
    </a>
    
    <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
        <?php if ($isCustomer): ?>
        <li>
            <h6 class="dropdown-header">Customer Menu</h6>
        </li>
        <li>
            <a class="dropdown-item" href="#" onclick="openHistoryModal(); return false;">
                <i class="bi bi-clock-history me-2"></i>My Orders
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="#" onclick="openProfileModal(); return false;">
                <i class="bi bi-person me-2"></i>My Profile
            </a>
        </li>
        <?php endif; ?>
        
        <?php if ($isInternalUser): ?>
        <li>
            <h6 class="dropdown-header">Staff Menu</h6>
        </li>
        <li>
            <a class="dropdown-item" href="<?php echo $dashboardLink; ?>">
                <i class="bi bi-speedometer2 me-2"></i><?php echo $dashboardLabel; ?>
            </a>
        </li>
        <?php if ($userRole === 'admin' || $userRole === 'manager'): ?>
        <li>
            <a class="dropdown-item" href="manager/orders.php">
                <i class="bi bi-list-check me-2"></i>Manage Orders
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="manager/reports.php">
                <i class="bi bi-file-text me-2"></i>Reports
            </a>
        </li>
        <?php endif; ?>
        <?php if ($userRole === 'admin'): ?>
        <li>
            <a class="dropdown-item" href="admin/users.php">
                <i class="bi bi-people me-2"></i>Manage Users
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="admin/settings.php">
                <i class="bi bi-gear me-2"></i>Settings
            </a>
        </li>
        <?php endif; ?>
        <?php endif; ?>
        
        <li><hr class="dropdown-divider"></li>
        <li>
            <a class="dropdown-item text-danger" href="auth/logout.php">
                <i class="bi bi-box-arrow-right me-2"></i>Logout
            </a>
        </li>
    </ul>
</li>
<?php endif; ?>
                
                <!-- Cart Icon -->
                <li class="nav-item ms-3">
                    <a class="nav-link position-relative" href="#cart-section">
                        <i class="bi bi-bag fs-5"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" 
                              id="nav-cart-count" style="font-size: 0.7rem;">0</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ============================================
HERO SECTION
============================================ -->
<section class="hero">
    <div class="container hero-content">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <h1 data-aos="fade-up">
                    Taste the <span class="text-gradient">Urban</span><br>Experience
                </h1>
                <p class="lead text-gray" data-aos="fade-up" data-aos-delay="200">
                    Freshly prepared meals, secure M-Pesa payments, and quick pickup at your convenience.
                </p>
                <div class="d-flex gap-3" data-aos="fade-up" data-aos-delay="400">
                    <a href="#menu-section" class="btn btn-urban">
                        <i class="bi bi-basket me-2"></i>Order Now
                    </a>
                    <a href="https://wa.me/<?php echo $whatsappNumber; ?>" target="_blank" class="btn btn-outline-light">
                        <i class="bi bi-whatsapp me-2"></i>Chat on WhatsApp
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
MENU SECTION
============================================ -->
<section class="menu-section" id="menu-section">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <h2>Our <span class="text-gradient">Signature</span> Menu</h2>
            <p class="text-gray">Freshly Prepared Daily</p>
        </div>
        
        <div class="row">
            <!-- Menu Items -->
            <div class="col-lg-8">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="mb-0"><i class="bi bi-grid-3x3-gap-fill me-2 text-primary"></i>Available Items</h5>
                    <span class="badge bg-dark" id="menu-count">Loading...</span>
                </div>
                <div class="row" id="menu-container">
                    <div class="col-12 text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-2 text-gray">Loading delicious items...</p>
                    </div>
                </div>
            </div>
            
            <!-- Cart Sidebar -->
            <div class="col-lg-4" id="cart-section" data-aos="fade-left">
                <div class="cart-sidebar">
                    <div class="cart-header mb-4">
                        <h4><i class="bi bi-bag-check me-2 text-primary"></i>Your Cart</h4>
                        <span class="badge bg-primary" id="cart-item-count">0</span>
                    </div>
                    
                    <div class="cart-items" id="cart-items-container">
                        <div class="text-center text-gray py-4" id="empty-cart-message">
                            <i class="bi bi-bag fs-1 d-block mb-3"></i>
                            Your cart is empty
                        </div>
                    </div>
                    
                    <div class="cart-summary mt-4 pt-3 border-top border-secondary">
    <div class="d-flex justify-content-between text-gray">
        <span>Subtotal</span>
        <span id="cart-subtotal">KES 0.00</span>
    </div>
    <!-- Tax row will be hidden via JavaScript when tax rate is 0 -->
    <div class="d-flex justify-content-between text-gray" id="tax-row">
        <span>Tax (<?php echo TAX_RATE * 100; ?>%)</span>
        <span id="cart-tax">KES 0.00</span>
    </div>
    <div class="d-flex justify-content-between text-white fw-bold mt-2">
        <span>Total</span>
        <span id="cart-total" style="color: var(--primary);">KES 0.00</span>
    </div>
</div>
                    
                    <button class="checkout-btn mt-3" id="checkout-btn" onclick="initiateCheckout()" disabled>
                        <i class="bi bi-shield-lock me-2"></i>Secure Checkout
                    </button>
                    <p class="text-center text-gray small mt-3">
                        <i class="bi bi-shield-check me-1 text-success"></i>Secured by M-Pesa
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
REVIEWS SECTION - NEW
============================================ -->
<section class="py-5" id="reviews-section" style="background: rgba(0,0,0,0.2);">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <h2>What Our <span class="text-gradient">Customers</span> Say</h2>
            <p class="text-gray">Real reviews from real customers</p>
        </div>
        
        <!-- Rating Summary -->
        <div class="row mb-5" data-aos="fade-up">
            <div class="col-md-4 text-center">
                <div class="display-1 text-gradient" id="homepage-avg-rating">4.8</div>
                <div class="text-warning mb-2">
                    <i class="bi bi-star-fill"></i>
                    <i class="bi bi-star-fill"></i>
                    <i class="bi bi-star-fill"></i>
                    <i class="bi bi-star-fill"></i>
                    <i class="bi bi-star-half"></i>
                </div>
                <div class="text-gray" id="homepage-total-reviews">Based on 0 reviews</div>
            </div>
            <div class="col-md-8">
                <div class="rating-bars" id="rating-distribution">
                    <!-- Dynamically loaded -->
                </div>
            </div>
        </div>
        
        <!-- Reviews Grid -->
        <div class="row g-4" id="reviews-container">
            <div class="col-12 text-center py-5">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="mt-2 text-gray">Loading reviews...</p>
            </div>
        </div>
        
        <!-- Load More -->
        <div class="text-center mt-4">
            <button class="btn btn-urban" onclick="loadMoreReviews()">
                <i class="bi bi-arrow-clockwise me-2"></i>Load More Reviews
            </button>
        </div>
    </div>
</section>



<!-- ============================================
ABOUT SECTION
============================================ -->
<section class="py-5" id="about-section" style="background: rgba(0,0,0,0.2);">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6" data-aos="fade-right">
                <h2 class="mb-4">About <span class="text-gradient">Tag's Urban Bites</span></h2>
                <p class="text-gray">
                    We provide quick, delicious, and affordable takeaway food without compromising on quality.
                    Our mission is to serve busy urbanites with freshly prepared meals.
                </p>
                <div class="row g-4 mt-4">
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-check-circle-fill text-success me-2"></i>
                            <span class="text-light">Fresh Ingredients Daily</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-check-circle-fill text-success me-2"></i>
                            <span class="text-light">Secure M-Pesa Payments</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-check-circle-fill text-success me-2"></i>
                            <span class="text-light">Fast Pickup Service</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-check-circle-fill text-success me-2"></i>
                            <span class="text-light">Quality Guaranteed</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6" data-aos="fade-left">
                <img src="https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=600" 
                     class="img-fluid rounded-4" alt="Restaurant">
            </div>
        </div>
    </div>
</section>

<!-- ============================================
FOOTER
============================================ -->
<footer class="py-5" style="background: var(--darker); border-top: 1px solid rgba(255,71,87,0.1);">
    <div class="container">
        <div class="row">
            <div class="col-lg-4 mb-4">
                <h5 class="text-gradient mb-3">Tag's Urban Bites</h5>
                <p class="text-gray small">Premium takeaway food with seamless M-Pesa checkout.</p>
                <div class="d-flex gap-3">
                    <a href="#" class="text-gray"><i class="bi bi-facebook fs-5"></i></a>
                    <a href="#" class="text-gray"><i class="bi bi-instagram fs-5"></i></a>
                    <a href="https://wa.me/<?php echo $whatsappNumber; ?>" class="text-gray">
                        <i class="bi bi-whatsapp fs-5"></i>
                    </a>
                </div>
            </div>
            <div class="col-lg-4 mb-4">
                <h6 class="text-white mb-3">Quick Links</h6>
                <ul class="list-unstyled">
                    <li><a href="index.php" class="text-gray text-decoration-none">Home</a></li>
                    <li><a href="#menu-section" class="text-gray text-decoration-none">Menu</a></li>
                    <li><a href="#about-section" class="text-gray text-decoration-none">About Us</a></li>
                    <li><a href="https://wa.me/<?php echo $whatsappNumber; ?>" class="text-gray text-decoration-none">Contact (WhatsApp)</a></li>
                </ul>
            </div>
            <div class="col-lg-4 mb-4">
                <h6 class="text-white mb-3">Contact</h6>
                <ul class="list-unstyled text-gray small">
                    <li class="mb-2"><i class="bi bi-geo-alt me-2 text-primary"></i>Chuka, Tharaka-Nithi</li>
                    <li class="mb-2"><i class="bi bi-phone me-2 text-primary"></i>+254 116090469</li>
                    <li class="mb-2"><i class="bi bi-envelope me-2 text-primary"></i>kiokop299@gmail.com</li>
                </ul>
            </div>
        </div>
        <hr class="border-secondary my-4">
        <div class="text-center">
            <small class="text-gray">&copy; <?php echo date('Y'); ?> Tag's Urban Bites. All rights reserved.</small>
        </div>
    </div>
</footer>

<!-- ============================================
MODALS
============================================ -->

<!-- Login/Register Modal -->
<div class="modal fade" id="loginModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-secondary">
                <h5 class="modal-title text-white">
                    <i class="bi bi-box-arrow-in-right me-2 text-primary"></i>Account
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-4" id="authTab" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#login-tab">Login</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#register-tab">Register</button>
                    </li>
                </ul>
                
                <div class="tab-content">
                    <!-- Login Form - Inside Login Modal -->
<!-- Login Form - Inside Login Modal -->
<!-- Login Form -->
<div class="tab-pane fade show active" id="login-tab">
    <?php if ($displayLoginError): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($displayLoginError); ?></div>
    <?php endif; ?>
    
    <form action="auth/login_process.php" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        
        <div class="mb-3">
            <label class="form-label">Email or Phone</label>
            <input type="text" name="username" class="form-control" 
                   placeholder="admin@tags.com or 254700000000" required>
        </div>
        <div class="mb-4">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-urban w-100">Login</button>
    </form>
    
    <div class="text-center mt-3">
        <small class="text-gray">
            Don't have an account? 
            <a href="#" class="text-primary" onclick="switchToRegister()">Register</a>
        </small>
    </div>
    
    <div class="mt-3 p-3" style="background: rgba(255,71,87,0.1); border-radius: 10px;">
        <small class="text-gray">
            <strong>Test Accounts:</strong><br>
            Admin: admin@tags.com / admin123<br>
            Customer: Register new account
        </small>
    </div>
</div>

<!-- Register Form -->
<div class="tab-pane fade" id="register-tab">
    <?php if ($displayRegisterError): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($displayRegisterError); ?></div>
    <?php endif; ?>
    <?php foreach ($displayRegisterErrors as $error): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>
    
    <form action="auth/register_process.php" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        
        <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" name="fullName" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Phone (2547XXXXXXXX)</label>
            <input type="text" name="phone" class="form-control" 
                   placeholder="254700000000" required>
        </div>
        <div class="mb-4">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-urban w-100">Create Account</button>
    </form>
    
    <div class="text-center mt-3">
        <small class="text-gray">
            Already have an account? 
            <a href="#" class="text-primary" onclick="switchToLogin()">Login</a>
        </small>
    </div>
</div>      
                    <!-- Register Form -->
                    <div class="tab-pane fade" id="register-tab">
                        <?php if ($displayRegisterError): ?>
                        <div class="alert alert-danger"><?php echo $displayRegisterError; ?></div>
                        <?php endif; ?>
                        <form action="auth/register_process.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <div class="mb-3">
                                <label class="form-label text-gray">Full Name</label>
                                <input type="text" name="fullName" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-gray">Email</label>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-gray">Phone (2547XXXXXXXX)</label>
                                <input type="text" name="phone" class="form-control" placeholder="2547XXXXXXXX" required>
                            </div>
                            <div class="mb-4">
                                <label class="form-label text-gray">Password</label>
                                <input type="password" name="password" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-urban w-100">Create Account</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Profile Modal -->
<div class="modal fade" id="profileModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-secondary">
                <h5 class="modal-title text-white">
                    <i class="bi bi-person me-2 text-primary"></i>My Profile
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <i class="bi bi-person-circle" style="font-size: 5rem;"></i>
                <h5 id="profile-name" class="mt-3"><?php echo htmlspecialchars($userName); ?></h5>
                <p class="text-gray" id="profile-email"><?php echo htmlspecialchars($userEmail); ?></p>
                <span class="role-badge role-<?php echo htmlspecialchars($userRole); ?>">
                    <?php echo ucfirst($userRole); ?>
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Order History Modal -->
<div class="modal fade" id="historyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-secondary">
                <h5 class="modal-title text-white">
                    <i class="bi bi-clock-history me-2 text-primary"></i>Order History
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="history-container">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================
SCRIPTS
============================================ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
AOS.init({ duration: 800, once: true });

const TAX_RATE = <?php echo TAX_RATE; ?>;
const CSRF_TOKEN = document.getElementById('csrf-token').textContent;

const AppState = {
    cart: [],
    menu: [],
    user: {
        isLoggedIn: document.getElementById('user-auth-status').textContent === 'authenticated',
        name: document.getElementById('user-name').textContent,
        phone: document.getElementById('user-phone').textContent,
        role: document.getElementById('user-role').textContent
    },
    
    updateCart(newCart) {
        this.cart = newCart;
        this.renderCart();
        this.updateCartBadge();
        this.saveCartToStorage();
    },
    
    saveCartToStorage() {
        if (this.user.isLoggedIn) {
            fetch('api/cart_save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ items: this.cart, csrf_token: CSRF_TOKEN })
            }).catch(err => console.log('Cart save error:', err));
        } else {
            localStorage.setItem('guestCart', JSON.stringify(this.cart));
        }
    },
    
    loadCartFromStorage() {
        if (this.user.isLoggedIn) {
            fetch('api/cart_load.php')
                .then(res => res.json())
                .then(data => {
                    if (data.items) {
                        this.cart = data.items;
                        this.renderCart();
                        this.updateCartBadge();
                    }
                })
                .catch(err => console.log('Cart load error:', err));
        } else {
            const savedCart = localStorage.getItem('guestCart');
            if (savedCart) {
                try {
                    this.cart = JSON.parse(savedCart);
                    this.renderCart();
                    this.updateCartBadge();
                } catch (e) {}
            }
        }
    },
    
    renderCart() {
        const container = document.getElementById('cart-items-container');
        const checkoutBtn = document.getElementById('checkout-btn');
        const cartCount = document.getElementById('cart-item-count');
        
        if (this.cart.length === 0) {
            container.innerHTML = `<div class="text-center text-gray py-4">
                <i class="bi bi-bag fs-1 d-block mb-3"></i>Your cart is empty</div>`;
            checkoutBtn.disabled = true;
            cartCount.textContent = '0';
        } else {
            let html = '';
            let totalItems = 0;
            this.cart.forEach((item, index) => {
                totalItems += item.quantity;
                html += `<div class="cart-item">
                    <div>
                        <div class="fw-bold">${item.name}</div>
                        <small class="text-primary">KES ${parseFloat(item.price).toFixed(2)}</small>
                    </div>
                    <div>
                        <button class="btn btn-sm btn-dark" onclick="updateQuantity(${index}, -1)">-</button>
                        <span class="mx-2">${item.quantity}</span>
                        <button class="btn btn-sm btn-dark" onclick="updateQuantity(${index}, 1)">+</button>
                    </div>
                </div>`;
            });
            container.innerHTML = html;
            checkoutBtn.disabled = false;
            cartCount.textContent = totalItems;
        }
        this.updateCartTotals();
    },
    
    updateCartTotals() {
    const subtotal = this.cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    const tax = subtotal * <?php echo TAX_RATE; ?>; // This will now be 0
    const total = subtotal + tax;
    document.getElementById('cart-subtotal').innerHTML = `KES ${subtotal.toFixed(2)}`;
    document.getElementById('cart-tax').innerHTML = `KES ${tax.toFixed(2)}`;
    document.getElementById('cart-total').innerHTML = `KES ${total.toFixed(2)}`;
    
    // Hide tax row if tax is 0
    const taxRow = document.querySelector('.cart-summary .d-flex.justify-content-between:nth-child(2)');
    if (taxRow && <?php echo TAX_RATE; ?> === 0) {
        taxRow.style.display = 'none';
    }
    }
};

AppState.loadCartFromStorage();

// Enhanced loadMenuItems function
function loadMenuItems() {
    console.log('Loading menu from database...');
    
    // Show loading state with skeleton
    const menuContainer = document.getElementById('menu-container');
    menuContainer.innerHTML = `
        <div class="col-12">
            <div class="text-center py-5">
                <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-3 text-gray">Loading delicious items from our kitchen...</p>
            </div>
        </div>
    `;
    
    // Add timestamp to prevent caching
    const timestamp = new Date().getTime();
    
    fetch(`api/get_menu.php?_=${timestamp}`, {
        method: 'GET',
        headers: {
            'Cache-Control': 'no-cache',
            'Pragma': 'no-cache'
        }
    })
    .then(response => {
        console.log('Response status:', response.status);
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Menu data received:', data);
        
        if (data.success && data.items && data.items.length > 0) {
            // Store in AppState
            AppState.menu = data.items;
            
            // Render the menu
            renderMenuItems(data.items);
            
            // Update menu count
            document.getElementById('menu-count').textContent = `${data.items.length} Items`;
            
            console.log(`Successfully loaded ${data.items.length} menu items`);
        } else {
            // No items or error
            menuContainer.innerHTML = `
                <div class="col-12">
                    <div class="alert alert-info text-center">
                        <i class="bi bi-info-circle fs-4 d-block mb-3"></i>
                        <h5>No Menu Items Available</h5>
                        <p class="mb-3">${data.message || 'Please check back later.'}</p>
                        <button class="btn btn-outline-primary" onclick="loadMenuItems()">
                            <i class="bi bi-arrow-clockwise me-2"></i>Refresh Menu
                        </button>
                    </div>
                </div>
            `;
            document.getElementById('menu-count').textContent = '0 Items';
        }
    })
    .catch(err => {
        console.error('Error loading menu:', err);
        
        // Show error with retry button
        menuContainer.innerHTML = `
            <div class="col-12">
                <div class="alert alert-danger text-center">
                    <i class="bi bi-exclamation-triangle fs-4 d-block mb-3"></i>
                    <h5>Failed to Load Menu</h5>
                    <p class="mb-3">${err.message || 'Please check your connection and try again.'}</p>
                    <button class="btn btn-outline-danger" onclick="loadMenuItems()">
                        <i class="bi bi-arrow-clockwise me-2"></i>Retry
                    </button>
                </div>
            </div>
        `;
        document.getElementById('menu-count').textContent = 'Error';
        
        showToast('Failed to load menu. Please refresh the page.', 'error');
    });
}

// Enhanced renderMenuItems function
function renderMenuItems(items) {
    const container = document.getElementById('menu-container');
    
    if (!items || items.length === 0) {
        container.innerHTML = `
            <div class="col-12">
                <div class="alert alert-warning text-center">
                    <i class="bi bi-exclamation-circle me-2"></i>
                    No items available
                </div>
            </div>
        `;
        return;
    }
    
    // Group items by category
    const groupedItems = {};
    items.forEach(item => {
        const category = item.category || 'Other';
        if (!groupedItems[category]) {
            groupedItems[category] = [];
        }
        groupedItems[category].push(item);
    });
    
    let html = '';
    let itemCount = 0;
    
    // Render items by category
    for (const [category, categoryItems] of Object.entries(groupedItems)) {
        // Category header
        html += `
            <div class="col-12 mb-3 mt-4">
                <div class="d-flex align-items-center">
                    <h4 class="text-gradient mb-0">${escapeHtml(category)}</h4>
                    <span class="badge bg-primary ms-3">${categoryItems.length} items</span>
                </div>
                <div class="divider" style="height: 2px; background: linear-gradient(90deg, #ff4757, transparent); margin-top: 10px;"></div>
            </div>
        `;
        
        // Category items
        categoryItems.forEach(item => {
            itemCount++;
            const isSelected = AppState.cart.some(cartItem => cartItem.id == item.id);
            const price = parseFloat(item.price).toFixed(2);
            
            html += `
                <div class="col-md-6 col-lg-4">
                    <div class="food-card ${isSelected ? 'selected' : ''}" 
                         onclick="toggleFoodItem(${item.id})" 
                         data-id="${item.id}">
                        <div class="food-info">
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <h5 class="text-white mb-0">${escapeHtml(item.name)}</h5>
                                <span class="price-tag">KES ${price}</span>
                            </div>
                            <p class="text-gray small mb-3">
                                ${escapeHtml(item.description || 'Delicious fresh food prepared daily')}
                            </p>
                            <div class="d-flex justify-content-between align-items-center">
                                <small class="text-gray">
                                    <i class="bi bi-check-circle-fill text-success me-1"></i>Available
                                </small>
                                <button class="btn-add-to-cart ${isSelected ? 'remove' : 'add'}" 
                                        onclick="event.stopPropagation(); toggleFoodItem(${item.id})">
                                    <i class="bi ${isSelected ? 'bi-dash-circle' : 'bi-plus-circle'} me-1"></i>
                                    ${isSelected ? 'Remove' : 'Add to Cart'}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        });
    }
    
    // Add a message if no items
    if (itemCount === 0) {
        html = `
            <div class="col-12">
                <div class="alert alert-info text-center">
                    <i class="bi bi-info-circle fs-4 d-block mb-3"></i>
                    No menu items available
                </div>
            </div>
        `;
    }
    
    container.innerHTML = html;
    
    // Update cart selected states
    updateSelectedStates();
}

// Add CSS for price tag and add to cart button
const style = document.createElement('style');
style.textContent = `
    .price-tag {
        background: linear-gradient(135deg, #ff4757 0%, #ffa502 100%);
        padding: 0.3rem 1rem;
        border-radius: 50px;
        font-weight: 600;
        font-size: 0.9rem;
        color: white;
    }
    
    .btn-add-to-cart {
        border: none;
        padding: 0.4rem 1rem;
        border-radius: 50px;
        font-size: 0.85rem;
        font-weight: 500;
        transition: all 0.3s;
        cursor: pointer;
    }
    
    .btn-add-to-cart.add {
        background: rgba(255,71,87,0.1);
        color: #ff4757;
        border: 1px solid #ff4757;
    }
    
    .btn-add-to-cart.add:hover {
        background: #ff4757;
        color: white;
    }
    
    .btn-add-to-cart.remove {
        background: rgba(220,53,69,0.1);
        color: #dc3545;
        border: 1px solid #dc3545;
    }
    
    .btn-add-to-cart.remove:hover {
        background: #dc3545;
        color: white;
    }
    
    .food-card {
        transition: transform 0.3s, box-shadow 0.3s;
    }
    
    .food-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(255,71,87,0.2);
    }
    
    .food-card.selected {
        border: 2px solid #ff4757;
        background: rgba(255,71,87,0.05);
    }
`;
document.head.appendChild(style);

// ============================================
// REVIEWS & RATINGS FUNCTIONS
// ============================================

// Load reviews for homepage
function loadHomepageReviews() {
    fetch('api/get_reviews.php')
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update rating summary
            document.getElementById('homepage-avg-rating').textContent = data.average_rating || '4.8';
            document.getElementById('homepage-total-reviews').textContent = 
                `Based on ${data.total_reviews} reviews`;
            
            // Update rating distribution
            renderRatingDistribution(data.distribution);
            
            // Render reviews
            renderReviews(data.reviews);
        }
    })
    .catch(err => console.log('Reviews load error:', err));
}

// Render rating distribution bars
function renderRatingDistribution(distribution) {
    const container = document.getElementById('rating-distribution');
    if (!distribution || distribution.length === 0) {
        container.innerHTML = '<p class="text-gray">No ratings yet</p>';
        return;
    }
    
    const total = distribution.reduce((sum, item) => sum + parseInt(item.count), 0);
    
    let html = '';
    for (let i = 5; i >= 1; i--) {
        const rating = distribution.find(d => parseInt(d.rating) === i);
        const count = rating ? parseInt(rating.count) : 0;
        const percentage = total > 0 ? (count / total * 100) : 0;
        
        html += `
        <div class="d-flex align-items-center mb-2">
            <span class="text-gray me-2" style="width: 30px;">${i}★</span>
            <div class="flex-grow-1" style="background: rgba(255,255,255,0.1); border-radius: 10px; height: 8px;">
                <div style="width: ${percentage}%; background: var(--gradient); height: 100%; border-radius: 10px; transition: width 0.5s;"></div>
            </div>
            <span class="text-gray ms-2" style="width: 30px;">${count}</span>
        </div>
        `;
    }
    container.innerHTML = html;
}

// Render reviews grid
function renderReviews(reviews) {
    const container = document.getElementById('reviews-container');
    if (!reviews || reviews.length === 0) {
        container.innerHTML = `
        <div class="col-12 text-center py-5">
            <i class="bi bi-chat-square-text fs-1 text-gray"></i>
            <p class="text-gray mt-3">No reviews yet. Be the first to review!</p>
        </div>
        `;
        return;
    }
    
    let html = '';
    reviews.forEach(review => {
        const stars = '★'.repeat(review.rating) + '☆'.repeat(5 - review.rating);
        html += `
        <div class="col-md-6 col-lg-4" data-aos="fade-up">
            <div class="card bg-dark border-secondary h-100" style="border-radius: 20px;">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <div class="text-warning mb-1">${stars}</div>
                            <h6 class="text-white mb-0">${review.full_name}</h6>
                        </div>
                        <small class="text-gray">${review.created_at_formatted}</small>
                    </div>
                    <p class="text-gray small mb-2">Order #${review.order_number}</p>
                    <p class="text-light">${review.comment}</p>
                </div>
            </div>
        </div>
        `;
    });
    container.innerHTML = html;
}

// Load more reviews (pagination)
function loadMoreReviews() {
    showToast('Loading more reviews...', 'info');
    // Implement pagination if needed
    loadHomepageReviews();
}

// Enhanced order history with reviews
function openHistoryModal() {
    const modal = new bootstrap.Modal(document.getElementById('historyModal'));
    modal.show();
    
    fetch('api/orders_history.php')
    .then(response => response.json())
    .then(orders => {
        const container = document.getElementById('history-container');
        if (!orders.success || !orders.orders || orders.orders.length === 0) {
            container.innerHTML = '<p class="text-center text-gray">No orders yet</p>';
            return;
        }
        
        let html = '';
        orders.orders.forEach(order => {
            const statusClass = order.status === 'completed' ? 'success' : 
                               (order.status === 'cancelled' ? 'danger' : 'warning');
            const canReview = order.status === 'completed' && 
                             order.payment_status === 'completed' && 
                             !order.reviewed && 
                             !order.has_review;
            
            html += `
            <div class="order-card mb-3 p-3" style="background: rgba(255,255,255,0.03); border-radius: 15px;">
                <div class="row">
                    <div class="col-md-8">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-${statusClass}">${order.status.toUpperCase()}</span>
                            <small class="text-gray">${order.created_at_formatted}</small>
                        </div>
                        <h6 class="text-white mb-2">Order #${order.order_number || order.id}</h6>
                        <div class="text-gray small mb-2">
                            ${order.item_count} item(s) • ${order.payment_method}
                        </div>
                        ${order.items ? `
                        <div class="small text-gray">
                            ${order.items.slice(0, 3).map(item => 
                                `${item.item_name} x${item.quantity}`
                            ).join(', ')}
                            ${order.items.length > 3 ? ` +${order.items.length - 3} more` : ''}
                        </div>
                        ` : ''}
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="text-primary fw-bold mb-2">KES ${parseFloat(order.total_amount).toFixed(2)}</div>
                        ${canReview ? `
                        <button class="btn btn-sm btn-outline-primary" onclick="openReviewModal(${order.id})">
                            <i class="bi bi-star me-1"></i>Write Review
                        </button>
                        ` : ''}
                        ${order.has_review ? `
                        <span class="badge bg-success">
                            <i class="bi bi-check me-1"></i>Reviewed
                        </span>
                        ` : ''}
                        <button class="btn btn-sm btn-outline-info mt-1" onclick="viewOrderDetails(${order.id})">
                            <i class="bi bi-eye me-1"></i>View
                        </button>
                    </div>
                </div>
            </div>
            `;
        });
        container.innerHTML = html;
    })
    .catch(err => {
        container.innerHTML = '<p class="text-center text-danger">Failed to load orders</p>';
    });
}

// View order details
function viewOrderDetails(orderId) {
    Swal.fire({
        title: 'Order Details',
        html: `<div class="text-center"><p>Order #${orderId}</p><p>Loading details...</p></div>`,
        confirmButtonText: 'Close'
    });
    // Implement full order details modal if needed
}

// Enhanced review modal with star rating
function openReviewModal(orderId) {
    document.getElementById('review-order-id').value = orderId;
    
    // Reset stars
    document.querySelectorAll('#star-rating i').forEach(star => {
        star.classList.remove('active', 'bi-star-fill');
        star.classList.add('bi-star');
    });
    
    document.getElementById('review-comment').value = '';
    
    const reviewModal = new bootstrap.Modal(document.getElementById('reviewModal'));
    reviewModal.show();
}

// Enhanced submit review
function submitReview() {
    const orderId = document.getElementById('review-order-id').value;
    const rating = document.querySelectorAll('#star-rating i.active').length;
    const comment = document.getElementById('review-comment').value;
    
    if (rating === 0) {
        showToast('Please select a star rating', 'error');
        return;
    }
    
    if (comment.length < 10) {
        showToast('Please write at least 10 characters', 'error');
        return;
    }
    
    Swal.fire({
        title: 'Submitting Review',
        didOpen: () => Swal.showLoading()
    });
    
    fetch('api/submit_review.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            order_id: orderId,
            rating: rating,
            comment: comment
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Review Submitted!',
                text: 'Thank you for your feedback',
                timer: 2000,
                showConfirmButton: false
            });
            bootstrap.Modal.getInstance(document.getElementById('reviewModal')).hide();
            
            // Refresh homepage reviews
            loadHomepageReviews();
            
            // Refresh order history
            openHistoryModal();
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: data.error || 'Could not submit review'
            });
        }
    })
    .catch(err => {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Failed to submit review'
        });
    });
}

// Update profile with review stats
function openProfileModal() {
    const modal = new bootstrap.Modal(document.getElementById('profileModal'));
    modal.show();
    
    fetch('api/user_profile.php')
    .then(response => response.json())
    .then(user => {
        if (!user.error) {
            document.getElementById('profile-name').textContent = user.full_name;
            document.getElementById('profile-email').textContent = user.email;
            document.getElementById('profile-orders').textContent = user.total_orders || 0;
            document.getElementById('profile-reviews').textContent = user.review_count || 0;
            document.getElementById('profile-points').textContent = user.loyalty_points || 0;
        }
    })
    .catch(err => console.log('Profile error:', err));
}

function renderMenuItems(items) {
    const container = document.getElementById('menu-container');
    if (!items || items.length === 0) {
        container.innerHTML = '<div class="col-12"><div class="alert alert-warning">No items available</div></div>';
        return;
    }
    let html = '';
    items.forEach(item => {
        const isSelected = AppState.cart.some(cartItem => cartItem.id == item.id);
        html += `<div class="col-md-6">
            <div class="food-card ${isSelected ? 'selected' : ''}" onclick="toggleFoodItem(${item.id})" data-id="${item.id}">
                <div class="food-info">
                    <h4 class="text-white">${escapeHtml(item.name)}</h4>
                    <p class="text-gray small">${escapeHtml(item.description || '')}</p>
                    <div class="text-primary fw-bold">KES ${parseFloat(item.price).toFixed(2)}</div>
                </div>
            </div>
        </div>`;
    });
    container.innerHTML = html;
}

function toggleFoodItem(itemId) {
    const item = AppState.menu.find(m => m.id == itemId);
    if (!item) return;
    const existingIndex = AppState.cart.findIndex(i => i.id == itemId);
    if (existingIndex >= 0) {
        AppState.cart.splice(existingIndex, 1);
        showToast(`${item.name} removed`, 'info');
    } else {
        AppState.cart.push({ id: item.id, name: item.name, price: parseFloat(item.price), quantity: 1 });
        showToast(`${item.name} added`, 'success');
    }
    AppState.updateCart([...AppState.cart]);
    updateSelectedStates();
}

function updateQuantity(index, change) {
    if (index >= 0 && index < AppState.cart.length) {
        const item = AppState.cart[index];
        const newQuantity = item.quantity + change;
        if (newQuantity <= 0) { removeFromCart(index); }
        else { item.quantity = newQuantity; AppState.updateCart([...AppState.cart]); }
    }
}

function removeFromCart(index) {
    if (index >= 0 && index < AppState.cart.length) {
        const item = AppState.cart[index];
        AppState.cart.splice(index, 1);
        AppState.updateCart([...AppState.cart]);
        updateSelectedStates();
        showToast(`${item.name} removed`, 'info');
    }
}

function updateSelectedStates() {
    document.querySelectorAll('.food-card').forEach(card => {
        const itemId = card.getAttribute('data-id');
        const isSelected = AppState.cart.some(item => item.id == itemId);
        card.classList.toggle('selected', isSelected);
    });
}

// Enhanced checkout function with M-Pesa STK Push
function initiateCheckout() {
    if (AppState.cart.length === 0) {
        showToast('Your cart is empty', 'error');
        return;
    }
    
    // Check if user is logged in
    if (!AppState.user.isLoggedIn) {
        // Save cart to pending session
        localStorage.setItem('pendingCart', JSON.stringify(AppState.cart));
        
        showToast('Please login to checkout', 'warning');
        
        // Open login modal
        const loginModal = new bootstrap.Modal(document.getElementById('loginModal'));
        loginModal.show();
        
        return;
    }
    
    // Check if user is customer (not staff)
    if (AppState.user.role !== 'customer') {
        showToast('Staff accounts cannot place orders', 'error');
        return;
    }
    
    // Show M-Pesa payment modal
    showMpesaPaymentModal();
}

// M-Pesa Payment Modal
function showMpesaPaymentModal() {
    Swal.fire({
        title: 'M-Pesa Payment',
        html: `
            <div class="text-start">
                <p class="mb-3">Enter your M-Pesa number to complete payment</p>
                <div class="mb-3">
                    <input type="text" id="mpesa-phone" class="swal2-input" 
                           placeholder="2547XXXXXXXX" value="${AppState.user.phone || '2547'}">
                </div>
                <div class="alert alert-info small">
                    <i class="bi bi-info-circle me-2"></i>
                    You will receive a prompt on your phone to enter your M-Pesa PIN.
                </div>
                <div class="order-summary mt-3 p-3" style="background: rgba(255,71,87,0.05); border-radius: 10px;">
                    <h6 class="mb-2">Order Summary</h6>
                    <div id="cart-summary"></div>
                    <hr>
                    <div class="d-flex justify-content-between fw-bold">
                        <span>Total:</span>
                        <span class="text-primary" id="modal-total"></span>
                    </div>
                </div>
            </div>
        `,
        confirmButtonText: 'Pay Now',
        showCancelButton: true,
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#ff4757',
        didOpen: () => {
            // Populate cart summary
            const summaryDiv = document.getElementById('cart-summary');
            const totalSpan = document.getElementById('modal-total');
            
            let subtotal = 0;
            let html = '';
            
            AppState.cart.forEach(item => {
                subtotal += item.price * item.quantity;
                html += `
                    <div class="d-flex justify-content-between small mb-1">
                        <span>${item.quantity}x ${item.name}</span>
                        <span>KES ${(item.price * item.quantity).toFixed(2)}</span>
                    </div>
                `;
            });
            
            const tax = subtotal * <?php echo TAX_RATE; ?>;
            const total = subtotal + tax;
            
            html += `
                <div class="d-flex justify-content-between small text-gray mt-2">
                    <span>Subtotal:</span>
                    <span>KES ${subtotal.toFixed(2)}</span>
                </div>
            `;
            
            <?php if (TAX_RATE > 0): ?>
            html += `
                <div class="d-flex justify-content-between small text-gray">
                    <span>Tax (<?php echo TAX_RATE * 100; ?>%):</span>
                    <span>KES ${tax.toFixed(2)}</span>
                </div>
            `;
            <?php endif; ?>
            
            summaryDiv.innerHTML = html;
            totalSpan.textContent = 'KES ' + total.toFixed(2);
        },
        preConfirm: () => {
            const phone = document.getElementById('mpesa-phone').value;
            if (!phone.match(/^(?:254|\+254|0)?[17]\d{8}$/)) {
                Swal.showValidationMessage('Please enter a valid Kenyan phone number');
                return false;
            }
            
            // Format phone number
            let formattedPhone = phone.replace(/\D/g, '');
            if (formattedPhone.startsWith('0')) {
                formattedPhone = '254' + formattedPhone.substring(1);
            } else if (formattedPhone.startsWith('7') || formattedPhone.startsWith('1')) {
                formattedPhone = '254' + formattedPhone;
            }
            
            return formattedPhone;
        }
    }).then((result) => {
        if (result.isConfirmed) {
            processMpesaPayment(result.value);
        }
    });
}

// Process M-Pesa Payment
function processMpesaPayment(phone) {
    // Show loading
    Swal.fire({
        title: 'Processing Payment',
        html: `
            <div class="text-center">
                <div class="spinner-border text-primary mb-3" role="status"></div>
                <p>Sending STK Push to ${phone}...</p>
                <p class="small text-gray">Please check your phone for the M-Pesa prompt</p>
            </div>
        `,
        allowOutsideClick: false,
        showConfirmButton: false
    });
    
    // Prepare order data
    const orderData = {
        cart: AppState.cart.map(item => ({
            id: item.id,
            name: item.name,
            price: item.price,
            quantity: item.quantity
        })),
        phone: phone,
        csrf_token: CSRF_TOKEN
    };
    
    // Send to server
    fetch('api/process_checkout.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(orderData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Clear cart
            AppState.cart = [];
            AppState.updateCart([]);
            updateSelectedStates();
            
            // Show success and redirect
            Swal.fire({
                icon: 'success',
                title: 'Order Placed!',
                html: `
                    <p>Your order #${data.order_number} has been placed.</p>
                    <p>Please check your phone to complete the M-Pesa payment.</p>
                `,
                confirmButtonText: 'View Order Status',
                confirmButtonColor: '#ff4757'
            }).then(() => {
                window.location.href = `order_success.php?order_id=${data.order_id}&order_number=${data.order_number}`;
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Payment Failed',
                text: data.message || 'Failed to process payment',
                confirmButtonColor: '#ff4757'
            });
        }
    })
    .catch(error => {
        console.error('Payment error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Failed to process payment. Please try again.',
            confirmButtonColor: '#ff4757'
        });
    });
}

function processMpesaPayment(phone) {
    Swal.fire({ title: 'Processing', didOpen: () => Swal.showLoading() });
    // TODO: Connect to mpesa/stk_push.php
    setTimeout(() => {
        Swal.fire({ icon: 'success', title: 'Payment Successful!', timer: 2000, showConfirmButton: false });
        AppState.cart = [];
        AppState.updateCart([]);
        updateSelectedStates();
    }, 2000);
}

function openHistoryModal() {
    new bootstrap.Modal(document.getElementById('historyModal')).show();
    fetch('api/orders_history.php')
        .then(response => response.json())
        .then(orders => {
            const container = document.getElementById('history-container');
            if (!orders || orders.length === 0) {
                container.innerHTML = '<p class="text-center text-gray">No orders yet</p>';
                return;
            }
            let html = '';
            orders.forEach(order => {
                html += `<div class="p-3 mb-2 text-white" style="background:rgba(255,255,255,0.03); border-radius:10px;">
                    <div class="d-flex justify-content-between">
                        <span class="badge bg-success">${order.status}</span>
                        <small>${new Date(order.created_at).toLocaleDateString()}</small>
                    </div>
                    <p class="mt-2">Order #${order.id} - KES ${order.total_amount}</p>
                </div>`;
            });
            container.innerHTML = html;
        })
        .catch(err => {
            document.getElementById('history-container').innerHTML = '<p class="text-danger">Failed to load</p>';
        });
}

function openProfileModal() {
    new bootstrap.Modal(document.getElementById('profileModal')).show();
}

function showToast(message, type = 'info') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = 'urban-toast';
    toast.innerHTML = `<span>${message}</span>`;
    container.appendChild(toast);
    setTimeout(() => { toast.remove(); }, 3000);
}

function escapeHtml(text) {
    if (!text) return text;
    return text.replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
}

// Update the DOMContentLoaded section
document.addEventListener('DOMContentLoaded', function() {
    loadMenuItems();
    loadStats();
    loadBusinessHours();
    loadHomepageReviews(); // NEW - Load reviews on page load
    
    // Star rating functionality
    document.querySelectorAll('#star-rating i').forEach(star => {
        star.addEventListener('mouseover', function() {
            const value = this.getAttribute('data-value');
            document.querySelectorAll('#star-rating i').forEach(s => {
                const sValue = s.getAttribute('data-value');
                if (sValue <= value) {
                    s.classList.remove('bi-star');
                    s.classList.add('bi-star-fill', 'active');
                } else {
                    s.classList.remove('bi-star-fill', 'active');
                    s.classList.add('bi-star');
                }
            });
        });
        
        star.addEventListener('mouseout', function() {
            const activeStars = document.querySelectorAll('#star-rating i.active').length;
            document.querySelectorAll('#star-rating i').forEach(s => {
                const sValue = s.getAttribute('data-value');
                if (sValue <= activeStars) {
                    s.classList.remove('bi-star');
                    s.classList.add('bi-star-fill');
                } else {
                    s.classList.remove('bi-star-fill');
                    s.classList.add('bi-star');
                }
            });
        });
        
        star.addEventListener('click', function() {
            const value = this.getAttribute('data-value');
            document.querySelectorAll('#star-rating i').forEach(s => {
                const sValue = s.getAttribute('data-value');
                if (sValue <= value) {
                    s.classList.add('active');
                } else {
                    s.classList.remove('active');
                }
            });
        });
    });
});

<?php if ($loginSuccess): ?> showToast('Login successful!', 'success'); <?php endif; ?>
<?php if ($registerSuccess): ?> showToast('Registration successful!', 'success'); <?php endif; ?>
<?php if ($logoutSuccess): ?> showToast('Logged out.', 'info'); <?php endif; ?>
</script>
</body>
</html>