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
        
        // Simple admin credentials
        $admin_username = 'admin';
        $admin_password = 'admin123';
        
        if ($username === $admin_username && $password === $admin_password) {
            // Success - login the admin
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username'] = $username;
            $_SESSION['admin_login_time'] = time();
            
            header('Location: admin_panel.php');
            exit;
        } else {
            $error = 'Invalid admin credentials.';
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
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="assets/images/favicon/letter-k.png">
    <link rel="shortcut icon" type="image/png" href="assets/images/favicon/letter-k.png">
    <link rel="apple-touch-icon" href="assets/images/favicon/letter-k.png">
    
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
            overflow-x: hidden;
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
            backdrop-filter: blur(10px);
            width: 100%;
            max-width: 420px;
            overflow: hidden;
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .admin-header {
            background: var(--admin-gradient);
            color: white;
            padding: 2rem 1.5rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .admin-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: pulse 3s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .admin-header h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 2;
        }

        .admin-header p {
            font-size: 0.9rem;
            opacity: 0.9;
            margin: 0;
            position: relative;
            z-index: 2;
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
            transition: all 0.3s ease;
            padding-left: 3rem;
        }

        .form-floating .form-control:focus {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
            transform: translateY(-2px);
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

        .password-toggle {
            position: absolute;
            right: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            z-index: 4;
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .password-toggle:hover {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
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
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(220, 53, 69, 0.3);
        }

        .btn-admin:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 53, 69, 0.4);
            color: white;
        }

        .btn-admin:active {
            transform: translateY(0);
        }

        .alert {
            border: none;
            border-radius: 12px;
            padding: 1rem 1.25rem;
            margin-bottom: 1.5rem;
            animation: fadeIn 0.5s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .back-link {
            color: #6c757d;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1rem;
            border-radius: 8px;
        }

        .back-link:hover {
            color: #dc3545;
            background: rgba(220, 53, 69, 0.1);
            transform: translateX(-5px);
        }

        .divider {
            margin: 2rem 0;
            border: 0;
            height: 1px;
            background: linear-gradient(to right, transparent, #dee2e6, transparent);
        }

        .credentials-info {
            background: #e3f2fd;
            border: 1px solid #2196f3;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            text-align: center;
        }

        /* Mobile optimizations */
        @media (max-width: 576px) {
            body {
                padding: 0.25rem;
            }

            .admin-container {
                padding: 0.5rem 0;
            }

            .admin-header {
                padding: 1.5rem 1rem;
            }

            .admin-header h3 {
                font-size: 1.3rem;
            }

            .admin-body {
                padding: 1.5rem 1rem;
            }

            .form-floating .form-control {
                height: 56px;
                font-size: 16px;
            }

            .btn-admin {
                font-size: 1rem;
                padding: 0.75rem 1.5rem;
            }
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
            <p>Secure login to Khrua Khun Maem PayTrack</p>
        </div>
        
        <div class="admin-body">
            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-center" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <span><?= SecurityHelper::sanitizeOutput($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate autocomplete="off">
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
                        autofocus
                        autocomplete="username"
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
                        autocomplete="current-password"
                    />
                    <label for="password">Admin Password</label>
                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Toggle password visibility"
                        tabindex="-1"
                    >
                        <i class="fas fa-eye"></i>
                    </button>
                </div>

                <button type="submit" class="btn btn-admin">
                    <i class="fas fa-sign-in-alt me-2"></i>
                    Login as Admin
                </button>
            </form>

            <hr class="divider">
            
            <div class="text-center">
                <a href="index.php" class="back-link">
                    <i class="fas fa-arrow-left me-2"></i>
                    Back to Main Site
                </a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Password toggle functionality
    const toggleButton = document.getElementById('togglePassword');
    const passwordField = document.getElementById('password');
    
    if (toggleButton && passwordField) {
        toggleButton.addEventListener('click', function() {
            const icon = this.querySelector('i');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                icon.className = 'fas fa-eye-slash';
                this.setAttribute('aria-label', 'Hide password');
            } else {
                passwordField.type = 'password';
                icon.className = 'fas fa-eye';
                this.setAttribute('aria-label', 'Show password');
            }
        });
    }

    // Enhanced form validation
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function(event) {
            if (!this.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            this.classList.add('was-validated');
        });
    }

    // Auto-focus on username field for better UX
    const usernameField = document.getElementById('username');
    if (usernameField && !usernameField.value) {
        setTimeout(() => {
            usernameField.focus();
        }, 100);
    }

    // Prevent form submission when clicking password toggle
    const passwordToggle = document.getElementById('togglePassword');
    if (passwordToggle) {
        passwordToggle.addEventListener('mousedown', function(e) {
            e.preventDefault();
        });
    }
});
</script>

</body>
</html>