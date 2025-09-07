<?php
// Try to load database configuration with fallbacks
try {
    require_once __DIR__ . '/../../../config/database.php';
} catch (Exception $e) {
    // Fallback to direct configuration if main config fails
    try {
        require_once __DIR__ . '/../../../config/database_direct.php';
    } catch (Exception $e2) {
        // Last resort: minimal error handling
        error_log("Critical: Database configuration failed to load");
        die("Database configuration error. Please contact administrator.");
    }
}

// Try to load security configuration
try {
    require_once __DIR__ . '/../../../config/security.php';
    // Session is already configured by security.php, just ensure it's started
    SecurityHelper::configureSession();
} catch (Exception $e) {
    // Fallback security functions if security.php fails
    class SecurityHelper {
        public static function sanitizeOutput($data) {
            if (is_array($data)) {
                return array_map([self::class, 'sanitizeOutput'], $data);
            }
            return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        }
        
        public static function configureSession() {
            if (session_status() === PHP_SESSION_NONE) {
                ini_set('session.cookie_httponly', 1);
                if (isset($_SERVER['HTTPS'])) {
                    ini_set('session.cookie_secure', 1);
                }
                session_start();
            }
        }
    }
    
    // Basic session configuration
    SecurityHelper::configureSession();
}

$pendingCount = 0;
$pendingPaymentsCount = 0;

// Only run database queries if we have a valid connection
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        if (isset($_SESSION['user_id'])) {
            $userId = $_SESSION['user_id'];

            // Pending Orders
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM group_orders
                WHERE user_id = ? AND (status IS NULL OR status != 'Paid')
            ");
            $stmt->execute([$userId]);
            $pendingCount = (int)$stmt->fetchColumn();

            // Payments Pending Verification
            $paymentsStmt = $pdo->prepare("
                SELECT COUNT(*) FROM payments p
                JOIN group_menu_items mi ON p.group_menu_item_id = mi.id
                JOIN group_meals m ON mi.group_meal_id = m.id
                JOIN `groups` g ON m.group_id = g.id
                JOIN group_members gm ON gm.group_id = g.id
                WHERE gm.user_id = ? AND gm.role = 'owner'
                AND (p.verified IS NULL OR p.verified = 0)
                AND (p.rejected IS NULL OR p.rejected = 0)
            ");
            $paymentsStmt->execute([$userId]);
            $pendingPaymentsCount = (int)$paymentsStmt->fetchColumn();
        }
    } catch (PDOException $e) {
        // Silently handle database errors for navigation counts
        error_log("Header navigation query failed: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= isset($pageTitle) ? SecurityHelper::sanitizeOutput($pageTitle) : 'Khrua Khun Maem PayTrack' ?></title>

<!-- Favicon -->
<link rel="icon" type="image/png" href="assets/images/favicon/letter-k.png">
<link rel="shortcut icon" type="image/png" href="assets/images/favicon/letter-k.png">
<link rel="apple-touch-icon" href="assets/images/favicon/letter-k.png">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
<style>
    /* Make navbar sticky for quick access */
    .navbar {
        position: sticky;
        top: 0;
        z-index: 1030;
    }
    /* Badge spacing fix */
    .nav-link {
        position: relative;
        padding-right: 1.5rem;
    }
    .nav-link .badge {
        font-size: 0.7rem;
        padding: 0.3em 0.45em;
    }
    /* Mobile avatar smaller */
    @media (max-width: 576px) {
        .navbar-brand {
            font-size: 1rem;
        }
        .nav-link {
            font-size: 0.9rem;
        }
        .dropdown-toggle img {
            width: 26px;
            height: 26px;
        }
    }
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-light bg-light shadow-sm">
    <div class="container">
        <!-- Brand -->
        <a class="navbar-brand fw-bold" href="index.php">
            🍲 Khrua Khun Maem PayTrack
        </a>

        <!-- Mobile menu toggle -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
            aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Menu items -->
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">🏠 Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="show_groups.php">👥 My Groups</a>
                </li>

                <!-- Pending Orders -->
                <li class="nav-item">
                    <a class="nav-link" href="pending_orders.php">
                        📦 Pending Orders
                        <?php if ($pendingCount > 0): ?>
                            <span class="badge bg-danger rounded-pill position-absolute top-0 start-100 translate-middle">
                                <?= $pendingCount ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>

                <!-- Payment Verification -->
                <li class="nav-item">
                    <a class="nav-link" href="payment_verify.php">
                        💳 Verify Payments
                        <?php if ($pendingPaymentsCount > 0): ?>
                            <span class="badge bg-warning text-dark rounded-pill position-absolute top-0 start-100 translate-middle">
                                <?= $pendingPaymentsCount ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>

                <!-- Admin Panel Link -->
                <?php if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true): ?>
                    <li class="nav-item">
                        <a class="nav-link text-danger fw-bold" href="admin_panel.php">🔐 Admin Panel</a>
                    </li>
                <?php endif; ?>

                <!-- Profile / Login -->
                <?php if (isset($_SESSION['user_id'])): ?>
                    <?php $username = SecurityHelper::sanitizeOutput($_SESSION['username'] ?? 'User'); ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="profileDropdown"
                           role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <img src="assets/images/user.png" alt="Profile" width="30" height="30" class="rounded-circle me-2" 
                                 onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzAiIGhlaWdodD0iMzAiIHZpZXdCb3g9IjAgMCAzMCAzMCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGnpcmNsZSBjeD0iMTUiIGN5PSIxNSIgcj0iMTUiIGZpbGw9IiM2NjY2NjYiLz4KPHN2ZyB3aWR0aD0iMzAiIGhlaWdodD0iMzAiIHZpZXdCb3g9IjAgMCAzMCAzMCIgZmlsbD0ibm9uZSIgeG1zbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGnpcmNsZSBjeD0iMTUiIGN5PSIxNSIgcj0iMTUiIGZpbGw9IiM2NjY2NjYiLz4KPGnpcmNsZSBjeD0iMTUiIGN5PSIxMiIgcj0iNSIgZmlsbD0id2hpdGUiLz4KPHBhdGggZD0iTTUgMjQuNjc1QzUgMjAuMjMzIDguNTM0IDE2LjcgMTMgMTYuN0gxN0MyMS40NjYgMTYuNyAyNSAyMC4yMzMgMjUgMjQuNjc1QzI1IDI1LjU1MSAyNC4zMjggMjYuMjUgMjMuNSAyNi4yNUg2LjVDNS42NzIgMjYuMjUgNSAyNS41NTEgNSAyNC42NzVaIiBmaWxsPSJ3aGl0ZSIvPgo8L3N2Zz4K';">
                            <span class="d-none d-lg-inline"><?= $username ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
                            <li><a class="dropdown-item" href="profile.php">Profile</a></li>
                            <li><hr class="dropdown-divider" /></li>
                            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link" href="login.php">🔑 Login</a>
                    </li>
                    <!-- Admin Login Link for non-logged users -->
                    <li class="nav-item">
                        <a class="nav-link text-danger" href="admin_login.php" title="Admin Access">🔐 Admin</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
