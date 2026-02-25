<?php
// admin/users.php
require_once '../config/app_config.php';
require_role('admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #ff4757;
            --accent: #ffa502;
            --dark: #2f3542;
            --darker: #1e272e;
            --light: #f1f2f6;
            --gradient: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
        }
        body {
            font-family: 'Inter', sans-serif;
            background: var(--darker);
            color: var(--light);
        }
        .sidebar {
            background: rgba(0,0,0,0.3);
            min-height: 100vh;
            border-right: 1px solid rgba(255,71,87,0.1);
        }
        .sidebar-link {
            color: var(--light);
            text-decoration: none;
            padding: 0.8rem 1rem;
            display: block;
            border-radius: 10px;
            margin-bottom: 0.5rem;
            transition: all 0.3s;
        }
        .sidebar-link:hover {
            background: rgba(255,71,87,0.1);
            color: var(--primary);
        }
        .sidebar-link.active {
            background: var(--gradient);
            color: white;
        }
        .navbar-brand {
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-3 col-lg-2 px-0 sidebar p-3">
                <a href="../index.php" class="navbar-brand d-block mb-4">
                    <i class="bi bi-fire me-2"></i>Tag's Urban
                </a>
                <nav class="nav flex-column">
                    <a href="dashboard.php" class="sidebar-link">
                        <i class="bi bi-speedometer2 me-2"></i>Dashboard
                    </a>
                    <a href="users.php" class="sidebar-link active">
                        <i class="bi bi-people me-2"></i>Manage Users
                    </a>
                    <a href="menu.php" class="sidebar-link">
                        <i class="bi bi-menu-app me-2"></i>Manage Menu
                    </a>
                    <a href="../auth/logout.php" class="sidebar-link text-danger mt-4">
                        <i class="bi bi-box-arrow-right me-2"></i>Logout
                    </a>
                </nav>
            </div>
            <div class="col-md-9 col-lg-10 p-4">
                <h2 class="mb-4">Manage Users</h2>
                <div class="card bg-dark border-secondary">
                    <div class="card-body">
                        <p class="text-center text-gray py-5">Users management page - Coming soon</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>