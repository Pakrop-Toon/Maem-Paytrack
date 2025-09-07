<?php
require_once __DIR__ . '/../config/security.php';

// Configure and start session securely
SecurityHelper::configureSession();

// If already logged in as admin, redirect to admin panel
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: admin_panel.php');
    exit;
}

$pageTitle = "Admin Login - Khrua Khun Maem PayTrack";
$error = '';

// Handle admin login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF protection
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!SecurityHelper::validateCSRFToken($csrf_token)) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        
        // HARDCODED ADMIN CREDENTIALS (temporary fix)
        $valid_username = 'admin';
        $valid_password = 'Admin123!@#';
        
        if ($username === $valid_username && $password === $valid_password) {
            // Success - login the admin
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username'] = $username;
            $_SESSION['admin_login_time'] = time();
            
            header('Location: admin_panel.php');
            exit;
        } else {
            $error = 'Invalid admin credentials. Use username: admin, password: Admin123!@#';
        }
    }
}

// Generate CSRF token
$csrf_token = SecurityHelper::generateCSRFToken();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
    <title><?= SecurityHelper::sanitizeOutput($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --admin-gradient: linear-gradient(45deg, #dc3545, #c82333);
        }

        body {
            background: var(--primary-gradient);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 0.5rem;
        }

        .admin-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem 0;
        }

        .admin-card {
            background: rgba(255, 255, 255, 0.98);
            border: none;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 420px;
            overflow: hidden;
        }

        .admin-header {
            background: var(--admin-gradient);
            color: white;
            padding: 2rem 1.5rem;
            text-align: center;
        }

        .admin-header h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .admin-body {
            padding: 2rem 1.5rem;
        }

        .form-floating {
            margin-bottom: 1.5rem;
        }

        .form-floating .form-control {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 1rem;
            height: 60px;
            padding-left: 3rem;
        }

        .form-floating .form-control:focus {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
        }

        .form-floating label {
            padding-left: 3rem;
            font-weight: 500;
            color: #6c757d;
        }

        .input-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            z-index: 4;
            font-size: 1.1rem;
        }

        .btn-admin {
            background: var(--admin-gradient);
            border: none;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
            padding: 0.875rem 2rem;
            border-radius: 12px;
            width: 100%;
        }

        .alert {
            border: none;
            border-radius: 12px;
            padding: 1rem 1.25rem;
            margin-bottom: 1.5rem;
        }

        .credentials-info {
            background: #e3f2fd;
            border: 1px solid #2196f3;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            text-align: center;
        }
    </style>
</head>
<body>

<div class="admin-container">
    <div class="admin-card">
        <div class="admin-header">
            <h3>
                <i class="fas fa-shield-alt me-2"></i>
                Admin Access
            </h3>
            <p>Temporary Login (Hardcoded)</p>
        </div>
        
        <div class="admin-body">
            <div class="credentials-info">
                <strong>Login Credentials:</strong><br>
                Username: <code>admin</code><br>
                Password: <code>Admin123!@#</code>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?= SecurityHelper::sanitizeOutput($error) ?>
                </div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                
                <div class="form-floating position-relative">
                    <i class="fas fa-user input-icon"></i>
                    <input
                        type="text"
                        class="form-control"
                        id="username"
                        name="username"
                        placeholder="Admin Username"
                        required
                        value="<?= SecurityHelper::sanitizeOutput($_POST['username'] ?? '') ?>"
                    />
                    <label for="username">Admin Username</label>
                </div>

                <div class="form-floating position-relative">
                    <i class="fas fa-lock input-icon"></i>
                    <input
                        type="password"
                        class="form-control"
                        id="password"
                        name="password"
                        placeholder="Admin Password"
                        required
                    />
                    <label for="password">Admin Password</label>
                </div>

                <button type="submit" class="btn btn-admin">
                    <i class="fas fa-sign-in-alt me-2"></i>
                    Login as Admin
                </button>
            </form>
        </div>
    </div>
</div>

</body>
</html>