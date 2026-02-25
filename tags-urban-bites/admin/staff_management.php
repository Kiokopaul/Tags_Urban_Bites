<?php
// admin/staff_management.php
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
        // Add new staff
        $fullName = sanitize_input($_POST['full_name']);
        $email = sanitize_input($_POST['email']);
        $phone = validate_phone($_POST['phone']);
        $password = $_POST['password'];
        $role = sanitize_input($_POST['role']);
        
        // Validate
        if (empty($fullName) || empty($email) || !$phone || empty($password) || empty($role)) {
            $error = 'All fields are required';
        } else {
            // Check if email exists
            $check = $conn->prepare("SELECT id FROM users WHERE email = ? OR phone = ?");
            $check->execute([$email, $phone]);
            
            if ($check->rowCount() > 0) {
                $error = 'Email or phone already exists';
            } else {
                // Get role ID
                $roleStmt = $conn->prepare("SELECT id FROM roles WHERE role_name = ?");
                $roleStmt->execute([$role]);
                $roleData = $roleStmt->fetch();
                
                if ($roleData) {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (full_name, email, phone, password, role_id, status) VALUES (?, ?, ?, ?, ?, 'active')");
                    
                    if ($stmt->execute([$fullName, $email, $phone, $hashedPassword, $roleData['id']])) {
                        $message = 'Staff member added successfully';
                    } else {
                        $error = 'Failed to add staff member';
                    }
                } else {
                    $error = 'Invalid role selected';
                }
            }
        }
    } elseif ($action === 'edit') {
        // Edit staff
        $id = $_POST['id'];
        $fullName = sanitize_input($_POST['full_name']);
        $email = sanitize_input($_POST['email']);
        $phone = validate_phone($_POST['phone']);
        $role = sanitize_input($_POST['role']);
        $status = sanitize_input($_POST['status']);
        
        // Get role ID
        $roleStmt = $conn->prepare("SELECT id FROM roles WHERE role_name = ?");
        $roleStmt->execute([$role]);
        $roleData = $roleStmt->fetch();
        
        if ($roleData) {
            $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, role_id = ?, status = ? WHERE id = ?");
            if ($stmt->execute([$fullName, $email, $phone, $roleData['id'], $status, $id])) {
                $message = 'Staff member updated successfully';
            } else {
                $error = 'Failed to update staff member';
            }
        }
    } elseif ($action === 'delete') {
        // Delete staff
        $id = $_POST['id'];
        
        // Don't allow deleting own account
        if ($id == $_SESSION['user_id']) {
            $error = 'You cannot delete your own account';
        } else {
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            if ($stmt->execute([$id])) {
                $message = 'Staff member deleted successfully';
            } else {
                $error = 'Failed to delete staff member';
            }
        }
    } elseif ($action === 'reset_password') {
        // Reset password
        $id = $_POST['id'];
        $newPassword = bin2hex(random_bytes(4)); // Generate random password
        
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        
        if ($stmt->execute([$hashedPassword, $id])) {
            $message = 'Password reset successfully. New password: ' . $newPassword;
        } else {
            $error = 'Failed to reset password';
        }
    }
}

// Get all staff members with roles
$stmt = $conn->query("
    SELECT u.*, r.role_name 
    FROM users u 
    LEFT JOIN roles r ON u.role_id = r.id 
    ORDER BY 
        CASE 
            WHEN r.role_name = 'admin' THEN 1
            WHEN r.role_name = 'manager' THEN 2
            WHEN r.role_name = 'staff' THEN 3
            ELSE 4
        END,
        u.created_at DESC
");
$staffMembers = $stmt->fetchAll();

// Get all roles
$roles = $conn->query("SELECT * FROM roles ORDER BY role_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management - Admin</title>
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
        .badge-role {
            padding: 0.35rem 1rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .badge-admin { background: #dc3545; color: white; }
        .badge-manager { background: #fd7e14; color: white; }
        .badge-staff { background: #0d6efd; color: white; }
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
        }
        .status-active { background: rgba(40, 167, 69, 0.2); color: #28a745; border: 1px solid #28a745; }
        .status-inactive { background: rgba(220, 53, 69, 0.2); color: #dc3545; border: 1px solid #dc3545; }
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
        .form-label {
            color: var(--gray);
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
        }
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter,
        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_paginate {
            color: var(--light) !important;
            margin-bottom: 1rem;
        }
        .dataTables_wrapper .dataTables_filter input {
            background: rgba(0,0,0,0.3);
            border: 1px solid rgba(255,71,87,0.2);
            border-radius: 10px;
            color: var(--light);
            padding: 0.5rem;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button {
            color: var(--light) !important;
            border: 1px solid rgba(255,71,87,0.2) !important;
            border-radius: 8px !important;
            margin: 0 0.25rem;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            background: var(--gradient) !important;
            border-color: var(--primary) !important;
            color: white !important;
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
            <a class="nav-link" href="menu_management.php">
                <i class="bi bi-menu-button-wide"></i>Menu Management
            </a>
            <a class="nav-link active" href="staff_management.php">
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
                <h2 class="mb-1">Staff Management</h2>
                <p class="text-gray mb-0">Manage system staff members and their roles</p>
            </div>
            <button class="btn-urban" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                <i class="bi bi-person-plus me-2"></i>Add New Staff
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

        <!-- Staff Table -->
        <div class="content-card">
            <table id="staffTable" class="table table-dark table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Staff Member</th>
                        <th>Contact</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($staffMembers as $staff): ?>
                    <tr>
                        <td>#<?php echo $staff['id']; ?></td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="user-avatar me-2" style="width: 35px; height: 35px; background: rgba(255,71,87,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi bi-person"></i>
                                </div>
                                <div>
                                    <strong><?php echo htmlspecialchars($staff['full_name']); ?></strong>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><?php echo htmlspecialchars($staff['email']); ?></div>
                            <small class="text-gray"><?php echo htmlspecialchars($staff['phone']); ?></small>
                        </td>
                        <td>
                            <span class="badge-role badge-<?php echo strtolower($staff['role_name'] ?? 'staff'); ?>">
                                <?php echo strtoupper($staff['role_name'] ?? 'STAFF'); ?>
                            </span>
                        </td>
                        <td>
                            <span class="status-badge status-<?php echo $staff['status']; ?>">
                                <?php echo ucfirst($staff['status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php echo $staff['last_login'] ? date('M d, H:i', strtotime($staff['last_login'])) : 'Never'; ?>
                        </td>
                        <td>
                            <small><?php echo date('M d, Y', strtotime($staff['created_at'])); ?></small>
                        </td>
                        <td>
                            <button class="action-btn" onclick="editStaff(<?php echo htmlspecialchars(json_encode($staff)); ?>)" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="action-btn" onclick="resetPassword(<?php echo $staff['id']; ?>, '<?php echo htmlspecialchars($staff['full_name']); ?>')" title="Reset Password">
                                <i class="bi bi-key"></i>
                            </button>
                            <?php if ($staff['id'] != $_SESSION['user_id']): ?>
                            <button class="action-btn" onclick="deleteStaff(<?php echo $staff['id']; ?>, '<?php echo htmlspecialchars($staff['full_name']); ?>')" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Staff Modal -->
    <div class="modal fade" id="addStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-person-plus me-2 text-primary"></i>
                            Add New Staff Member
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" placeholder="2547XXXXXXXX" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Password</label>
                                <input type="text" name="password" class="form-control" value="<?php echo bin2hex(random_bytes(3)); ?>" required>
                                <small class="text-gray">Auto-generated, can be changed</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Role</label>
                                <select name="role" class="form-select" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?php echo $role['role_name']; ?>">
                                            <?php echo ucfirst($role['role_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-urban">Add Staff Member</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Staff Modal -->
    <div class="modal fade" id="editStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-pencil me-2 text-primary"></i>
                            Edit Staff Member
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" id="edit_email" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Role</label>
                                <select name="role" id="edit_role" class="form-select" required>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?php echo $role['role_name']; ?>">
                                            <?php echo ucfirst($role['role_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status</label>
                                <select name="status" id="edit_status" class="form-select" required>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-urban">Update Staff</button>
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

    <!-- Reset Password Form -->
    <form id="resetForm" method="POST" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="id" id="reset_id">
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
            $('#staffTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search staff..."
                }
            });
        });

        // Edit Staff
        function editStaff(staff) {
            document.getElementById('edit_id').value = staff.id;
            document.getElementById('edit_full_name').value = staff.full_name;
            document.getElementById('edit_email').value = staff.email;
            document.getElementById('edit_phone').value = staff.phone;
            document.getElementById('edit_role').value = staff.role_name;
            document.getElementById('edit_status').value = staff.status;
            
            new bootstrap.Modal(document.getElementById('editStaffModal')).show();
        }

        // Delete Staff
        function deleteStaff(id, name) {
            Swal.fire({
                title: 'Delete Staff Member?',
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

        // Reset Password
        function resetPassword(id, name) {
            Swal.fire({
                title: 'Reset Password',
                html: `Reset password for <strong>${name}</strong>?<br>A new random password will be generated.`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#ff4757',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, reset',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById('reset_id').value = id;
                    document.getElementById('resetForm').submit();
                }
            });
        }

        // Show/Hide password
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
            } else {
                input.type = 'password';
            }
        }

        // Auto-hide alerts after 5 seconds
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