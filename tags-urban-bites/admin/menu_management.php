<?php
// admin/menu_management.php
require_once '../config/app_config.php';
require_role('admin');

$conn = getDB();
$message = '';
$error = '';

// Handle CRUD Operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        // Add new menu item
        $name = sanitize_input($_POST['name']);
        $description = sanitize_input($_POST['description']);
        $price = floatval($_POST['price']);
        $category = sanitize_input($_POST['category']);
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        // Handle image upload
        $image_url = '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = '../assets/uploads/menu/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '.' . $extension;
            $uploadPath = $uploadDir . $filename;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                $image_url = 'assets/uploads/menu/' . $filename;
            }
        }
        
        $stmt = $conn->prepare("INSERT INTO menu_items (name, description, price, category, image_url, is_available) VALUES (?, ?, ?, ?, ?, ?)");
        
        if ($stmt->execute([$name, $description, $price, $category, $image_url, $is_available])) {
            $message = 'Menu item added successfully';
            
            // Log activity
            log_activity($_SESSION['user_id'], 'add_menu', "Added menu item: $name");
        } else {
            $error = 'Failed to add menu item';
        }
        
    } elseif ($action === 'edit') {
        // Edit menu item
        $id = $_POST['id'];
        $name = sanitize_input($_POST['name']);
        $description = sanitize_input($_POST['description']);
        $price = floatval($_POST['price']);
        $category = sanitize_input($_POST['category']);
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        // Handle image upload
        $image_url = $_POST['existing_image'] ?? '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = '../assets/uploads/menu/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '.' . $extension;
            $uploadPath = $uploadDir . $filename;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                $image_url = 'assets/uploads/menu/' . $filename;
                
                // Delete old image
                if (!empty($_POST['existing_image']) && file_exists('../' . $_POST['existing_image'])) {
                    unlink('../' . $_POST['existing_image']);
                }
            }
        }
        
        $stmt = $conn->prepare("UPDATE menu_items SET name = ?, description = ?, price = ?, category = ?, image_url = ?, is_available = ? WHERE id = ?");
        
        if ($stmt->execute([$name, $description, $price, $category, $image_url, $is_available, $id])) {
            $message = 'Menu item updated successfully';
            
            // Log activity
            log_activity($_SESSION['user_id'], 'edit_menu', "Updated menu item: $name");
        } else {
            $error = 'Failed to update menu item';
        }
        
    } elseif ($action === 'delete') {
        // Delete menu item
        $id = $_POST['id'];
        
        // Get image to delete
        $stmt = $conn->prepare("SELECT image_url, name FROM menu_items WHERE id = ?");
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        
        if ($item && !empty($item['image_url']) && file_exists('../' . $item['image_url'])) {
            unlink('../' . $item['image_url']);
        }
        
        $stmt = $conn->prepare("DELETE FROM menu_items WHERE id = ?");
        if ($stmt->execute([$id])) {
            $message = 'Menu item deleted successfully';
            
            // Log activity
            log_activity($_SESSION['user_id'], 'delete_menu', "Deleted menu item: " . $item['name']);
        } else {
            $error = 'Failed to delete menu item';
        }
        
    } elseif ($action === 'toggle_availability') {
        // Toggle availability
        $id = $_POST['id'];
        $status = $_POST['status'];
        
        $stmt = $conn->prepare("UPDATE menu_items SET is_available = ? WHERE id = ?");
        if ($stmt->execute([$status, $id])) {
            echo json_encode(['success' => true]);
            exit;
        } else {
            echo json_encode(['success' => false]);
            exit;
        }
    }
}

// Get all menu items
$stmt = $conn->query("SELECT * FROM menu_items ORDER BY 
    CASE category
        WHEN 'Chapati' THEN 1
        WHEN 'Chicken' THEN 2
        WHEN 'Fries' THEN 3
        WHEN 'Smokies' THEN 4
        WHEN 'Pilau' THEN 5
        WHEN 'Samosas' THEN 6
        WHEN 'Smocha' THEN 7
        WHEN 'Viazi Karai' THEN 8
        WHEN 'Doughnuts' THEN 9
        WHEN 'Boiled Eggs' THEN 10
        WHEN 'Mahamri' THEN 11
        WHEN 'Beverages' THEN 12
        WHEN 'Meals' THEN 13
        ELSE 14
    END, name ASC");
$menuItems = $stmt->fetchAll();

// Get unique categories
$categories = $conn->query("SELECT DISTINCT category FROM menu_items ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu Management - Admin</title>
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
        .btn-outline-urban {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            transition: all 0.3s;
            text-decoration: none;
            font-size: 0.9rem;
        }
        .btn-outline-urban:hover {
            background: var(--primary);
            color: white;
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
        .menu-image {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            object-fit: cover;
            background: rgba(255,71,87,0.1);
        }
        .category-badge {
            background: rgba(255,71,87,0.1);
            color: var(--primary);
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .price-tag {
            font-weight: 600;
            color: var(--primary);
        }
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
        }
        .status-available {
            background: rgba(40, 167, 69, 0.2);
            color: #28a745;
            border: 1px solid #28a745;
        }
        .status-unavailable {
            background: rgba(220, 53, 69, 0.2);
            color: #dc3545;
            border: 1px solid #dc3545;
        }
        .action-btn {
            width: 35px;
            height: 35px;
            border-radius: 8px;
            border: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 0 0.25rem;
            background: rgba(255,255,255,0.05);
            color: var(--light);
            transition: all 0.3s;
        }
        .action-btn:hover {
            background: var(--primary);
            color: white;
            transform: scale(1.1);
        }
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(255,71,87,0.3);
            transition: .4s;
            border-radius: 34px;
        }
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 2px;
            bottom: 2px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        input:checked + .toggle-slider {
            background-color: #28a745;
        }
        input:checked + .toggle-slider:before {
            transform: translateX(26px);
        }
        .modal-content {
            background: var(--darker);
            border: 1px solid rgba(255,71,87,0.2);
            border-radius: 15px;
        }
        .modal-header {
            border-bottom: 1px solid rgba(255,71,87,0.1);
        }
        .modal-footer {
            border-top: 1px solid rgba(255,71,87,0.1);
        }
        .form-control, .form-select {
            background: rgba(0,0,0,0.3);
            border: 1px solid rgba(255,71,87,0.2);
            border-radius: 10px;
            color: var(--light);
        }
        .form-control:focus, .form-select:focus {
            background: rgba(0,0,0,0.4);
            border-color: var(--primary);
            color: var(--light);
            box-shadow: none;
        }
        .preview-image {
            max-width: 100%;
            max-height: 200px;
            border-radius: 10px;
            margin-top: 10px;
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
            <a class="nav-link" href="customers.php">
                <i class="bi bi-people"></i>Customers
            </a>
            <a class="nav-link active" href="menu_management.php">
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
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1">Menu Management</h2>
                <p class="text-gray mb-0">Manage your restaurant menu items</p>
            </div>
            <button class="btn-urban" data-bs-toggle="modal" data-bs-target="#addMenuModal">
                <i class="bi bi-plus-circle me-2"></i>Add New Item
            </button>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i><?php echo $message; ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle me-2"></i><?php echo $error; ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Menu Items Table -->
        <div class="content-card">
            <table id="menuTable" class="table table-dark table-hover">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Item Name</th>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Availability</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($menuItems as $item): ?>
                    <tr>
                        <td>
                            <?php if (!empty($item['image_url'])): ?>
                                <img src="../<?php echo $item['image_url']; ?>" class="menu-image" alt="<?php echo $item['name']; ?>">
                            <?php else: ?>
                                <div class="menu-image d-flex align-items-center justify-content-center">
                                    <i class="bi bi-image text-gray"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                        </td>
                        <td>
                            <small class="text-gray"><?php echo substr(htmlspecialchars($item['description']), 0, 50) . '...'; ?></small>
                        </td>
                        <td>
                            <span class="category-badge"><?php echo htmlspecialchars($item['category']); ?></span>
                        </td>
                        <td>
                            <span class="price-tag">KES <?php echo number_format($item['price'], 2); ?></span>
                        </td>
                        <td>
                            <span class="status-badge status-<?php echo $item['is_available'] ? 'available' : 'unavailable'; ?>">
                                <?php echo $item['is_available'] ? 'Available' : 'Unavailable'; ?>
                            </span>
                        </td>
                        <td>
                            <label class="toggle-switch">
                                <input type="checkbox" class="availability-toggle" data-id="<?php echo $item['id']; ?>" <?php echo $item['is_available'] ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </td>
                        <td>
                            <button class="action-btn" onclick="editItem(<?php echo htmlspecialchars(json_encode($item)); ?>)" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="action-btn" onclick="deleteItem(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['name']); ?>')" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Menu Modal -->
    <div class="modal fade" id="addMenuModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-plus-circle me-2 text-primary"></i>
                            Add New Menu Item
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label class="form-label">Item Name</label>
                                    <input type="text" name="name" class="form-control" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-control" rows="3" required></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Price (KES)</label>
                                        <input type="number" name="price" class="form-control" step="0.01" min="0" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Category</label>
                                        <select name="category" class="form-select" required>
                                            <option value="">Select Category</option>
                                            <option value="Chapati">Chapati</option>
                                            <option value="Chicken">Chicken</option>
                                            <option value="Fries">Fries</option>
                                            <option value="Smokies">Smokies</option>
                                            <option value="Pilau">Pilau</option>
                                            <option value="Samosas">Samosas</option>
                                            <option value="Smocha">Smocha</option>
                                            <option value="Viazi Karai">Viazi Karai</option>
                                            <option value="Doughnuts">Doughnuts</option>
                                            <option value="Boiled Eggs">Boiled Eggs</option>
                                            <option value="Mahamri">Mahamri</option>
                                            <option value="Beverages">Beverages</option>
                                            <option value="Meals">Meals</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input type="checkbox" name="is_available" class="form-check-input" id="availableCheck" checked>
                                        <label class="form-check-label" for="availableCheck">Available for order</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">Item Image</label>
                                <div class="border border-secondary rounded p-3 text-center" style="background: rgba(0,0,0,0.2);">
                                    <div id="imagePreview" class="mb-3">
                                        <i class="bi bi-image fs-1 text-gray"></i>
                                    </div>
                                    <input type="file" name="image" class="form-control" accept="image/*" onchange="previewImage(this)">
                                    <small class="text-gray d-block mt-2">Recommended: 500x500px</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-urban">Add Menu Item</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Menu Modal -->
    <div class="modal fade" id="editMenuModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <input type="hidden" name="existing_image" id="edit_existing_image">
                    
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-pencil me-2 text-primary"></i>
                            Edit Menu Item
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label class="form-label">Item Name</label>
                                    <input type="text" name="name" id="edit_name" class="form-control" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" id="edit_description" class="form-control" rows="3" required></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Price (KES)</label>
                                        <input type="number" name="price" id="edit_price" class="form-control" step="0.01" min="0" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Category</label>
                                        <select name="category" id="edit_category" class="form-select" required>
                                            <option value="Chapati">Chapati</option>
                                            <option value="Chicken">Chicken</option>
                                            <option value="Fries">Fries</option>
                                            <option value="Smokies">Smokies</option>
                                            <option value="Pilau">Pilau</option>
                                            <option value="Samosas">Samosas</option>
                                            <option value="Smocha">Smocha</option>
                                            <option value="Viazi Karai">Viazi Karai</option>
                                            <option value="Doughnuts">Doughnuts</option>
                                            <option value="Boiled Eggs">Boiled Eggs</option>
                                            <option value="Mahamri">Mahamri</option>
                                            <option value="Beverages">Beverages</option>
                                            <option value="Meals">Meals</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input type="checkbox" name="is_available" class="form-check-input" id="edit_available">
                                        <label class="form-check-label" for="edit_available">Available for order</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">Item Image</label>
                                <div class="border border-secondary rounded p-3 text-center" style="background: rgba(0,0,0,0.2);">
                                    <div id="edit_imagePreview" class="mb-3">
                                        <i class="bi bi-image fs-1 text-gray"></i>
                                    </div>
                                    <input type="file" name="image" class="form-control" accept="image/*" onchange="previewEditImage(this)">
                                    <small class="text-gray d-block mt-2">Leave empty to keep current image</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-urban">Update Menu Item</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Form -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#menuTable').DataTable({
                pageLength: 10,
                order: [[4, 'asc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search menu..."
                }
            });
        });

        // Preview image for add modal
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" class="preview-image">`;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Preview image for edit modal
        function previewEditImage(input) {
            const preview = document.getElementById('edit_imagePreview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" class="preview-image">`;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Edit item
        function editItem(item) {
            document.getElementById('edit_id').value = item.id;
            document.getElementById('edit_name').value = item.name;
            document.getElementById('edit_description').value = item.description;
            document.getElementById('edit_price').value = item.price;
            document.getElementById('edit_category').value = item.category;
            document.getElementById('edit_available').checked = item.is_available == 1;
            document.getElementById('edit_existing_image').value = item.image_url || '';
            
            // Show existing image
            const preview = document.getElementById('edit_imagePreview');
            if (item.image_url) {
                preview.innerHTML = `<img src="../${item.image_url}" class="preview-image">`;
            } else {
                preview.innerHTML = '<i class="bi bi-image fs-1 text-gray"></i>';
            }
            
            new bootstrap.Modal(document.getElementById('editMenuModal')).show();
        }

        // Delete item
        function deleteItem(id, name) {
            Swal.fire({
                title: 'Delete Menu Item?',
                html: `Are you sure you want to delete <strong>${name}</strong>?<br>This action cannot be undone.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ff4757',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById('delete_id').value = id;
                    document.getElementById('deleteForm').submit();
                }
            });
        }

        // Toggle availability
        document.querySelectorAll('.availability-toggle').forEach(toggle => {
            toggle.addEventListener('change', function() {
                const id = this.dataset.id;
                const status = this.checked ? 1 : 0;
                
                fetch('menu_management.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        'csrf_token': '<?php echo $_SESSION['csrf_token']; ?>',
                        'action': 'toggle_availability',
                        'id': id,
                        'status': status
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast('Availability updated successfully', 'success');
                    } else {
                        showToast('Failed to update availability', 'error');
                        this.checked = !this.checked;
                    }
                })
                .catch(() => {
                    showToast('Error updating availability', 'error');
                    this.checked = !this.checked;
                });
            });
        });

        // Toast notification
        function showToast(message, type = 'info') {
            const toast = document.createElement('div');
            toast.className = 'position-fixed bottom-0 end-0 p-3';
            toast.style.zIndex = '9999';
            
            const bgColor = type === 'success' ? '#28a745' : '#dc3545';
            
            toast.innerHTML = `
                <div class="toast show align-items-center text-white border-0" 
                     style="background: ${bgColor}; border-radius: 10px;" 
                     role="alert">
                    <div class="d-flex">
                        <div class="toast-body">
                            <i class="bi bi-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i>
                            ${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `;
            
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }

        // Auto-hide alerts
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>