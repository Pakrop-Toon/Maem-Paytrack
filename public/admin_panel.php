<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$pageTitle = "Admin Panel - Khrua Khun Maem PayTrack";
$message = '';
$messageType = '';

// Handle password reset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $userId = (int)($_POST['user_id'] ?? 0);
    
    if ($userId > 0) {
        try {
            // Hash the new password "123456"
            $newPasswordHash = password_hash('123456', PASSWORD_DEFAULT);
            
            $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $result = $stmt->execute([$newPasswordHash, $userId]);
            
            if ($result && $stmt->rowCount() > 0) {
                // Get username for confirmation
                $userStmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
                $userStmt->execute([$userId]);
                $username = $userStmt->fetchColumn();
                
                $message = "Password reset successful for user '{$username}'. New password: 123456";
                $messageType = 'success';
            } else {
                $message = "User not found or password unchanged.";
                $messageType = 'warning';
            }
        } catch (PDOException $e) {
            $message = "Error resetting password: " . $e->getMessage();
            $messageType = 'danger';
        }
    } else {
        $message = "Invalid user ID.";
        $messageType = 'danger';
    }
}

// Handle admin logout
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_logged_in']);
    unset($_SESSION['admin_username']);
    header('Location: admin_login.php');
    exit;
}

// Get statistics
try {
    $totalUsersStmt = $pdo->query("SELECT COUNT(*) FROM users");
    $totalUsers = $totalUsersStmt->fetchColumn();
    
    $totalGroupsStmt = $pdo->query("SELECT COUNT(*) FROM `groups`");
    $totalGroups = $totalGroupsStmt->fetchColumn();
    
    $totalMealsStmt = $pdo->query("SELECT COUNT(*) FROM group_meals");
    $totalMeals = $totalMealsStmt->fetchColumn();
    
    // Get all users with their details
    $usersStmt = $pdo->query("
        SELECT id, username, email, created_at 
        FROM users 
        ORDER BY created_at DESC
    ");
    $users = $usersStmt->fetchAll();
    
} catch (PDOException $e) {
    $message = "Error loading data: " . $e->getMessage();
    $messageType = 'danger';
    $totalUsers = $totalGroups = $totalMeals = 0;
    $users = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --admin-gradient: linear-gradient(45deg, #dc3545, #c82333);
            --admin-light: #f8d7da;
            --shadow-light: rgba(0, 0, 0, 0.1);
            --shadow-medium: rgba(0, 0, 0, 0.15);
            --shadow-strong: rgba(0, 0, 0, 0.25);
            --border-radius: 16px;
            --border-radius-sm: 12px;
        }

        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }

        /* Enhanced Admin Header */
        .admin-header {
            background: var(--admin-gradient);
            color: white;
            padding: 1.5rem 0;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 20px var(--shadow-medium);
        }

        .admin-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.1'%3E%3Ccircle cx='30' cy='30' r='4'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E") repeat;
        }

        .admin-header .container {
            position: relative;
            z-index: 2;
        }

        .admin-title {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 0;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }

        .admin-subtitle {
            opacity: 0.9;
            font-size: 0.95rem;
            margin: 0;
        }

        .admin-welcome {
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .btn-logout {
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: white;
            font-weight: 600;
            padding: 0.5rem 1rem;
            border-radius: var(--border-radius-sm);
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .btn-logout:hover {
            background: rgba(255, 255, 255, 0.25);
            border-color: rgba(255, 255, 255, 0.5);
            color: white;
            transform: translateY(-2px);
        }

        /* Enhanced Statistics Cards */
        .stat-card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: 0 8px 25px var(--shadow-light);
            transition: all 0.3s ease;
            background: white;
            overflow: hidden;
            position: relative;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--card-color, #007bff), transparent);
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 35px var(--shadow-medium);
        }

        .stat-card.users::before { --card-color: #007bff; }
        .stat-card.groups::before { --card-color: #28a745; }
        .stat-card.meals::before { --card-color: #ffc107; }

        .stat-card .card-body {
            padding: 2rem 1.5rem;
        }

        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
            opacity: 0.8;
        }

        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            line-height: 1;
        }

        .stat-label {
            font-size: 0.9rem;
            color: #6c757d;
            font-weight: 500;
            margin: 0;
        }

        /* Enhanced Alert Messages */
        .alert {
            border: none;
            border-radius: var(--border-radius);
            padding: 1rem 1.25rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 15px var(--shadow-light);
            animation: slideDown 0.5s ease-out;
            position: relative;
            overflow: hidden;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Enhanced Table Container */
        .table-container {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: 0 8px 25px var(--shadow-light);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .table-header {
            background: linear-gradient(135deg, #343a40, #495057);
            color: white;
            padding: 1rem 1.5rem;
            border: none;
        }

        .table-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
        }

        /* Search Box Styles */
        .search-container {
            position: relative;
        }

        .search-container .input-group {
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border-radius: var(--border-radius-sm);
            overflow: hidden;
            background: white;
        }

        .search-container .form-control {
            border: none;
            font-size: 0.9rem;
            padding: 0.75rem 0.5rem;
            background: transparent;
        }

        .search-container .form-control:focus {
            box-shadow: none;
            border-color: transparent;
            background: white;
        }

        .search-container .input-group-text {
            border: none;
            padding: 0.75rem 1rem;
        }

        .search-container #clearSearch {
            border: none;
            background: white;
            color: #6c757d;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }

        .search-container #clearSearch:hover {
            color: #dc3545;
            background: #f8f9fa;
        }

        .search-info {
            text-align: center;
        }

        /* No Results State */
        .no-results {
            background: #fff3cd !important;
            animation: fadeIn 0.3s ease-out;
        }

        .search-highlight {
            background: #fff3cd;
            font-weight: 600;
            padding: 0.1rem 0.2rem;
            border-radius: 3px;
        }

        /* Loading states */
        .loading {
            opacity: 0.6;
            pointer-events: none;
            position: relative;
        }

        .loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid #dc3545;
            border-top-color: transparent;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Accessibility improvements */
        @media (prefers-reduced-motion: reduce) {
            * {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* Mobile Optimizations */
        @media (max-width: 768px) {
            .admin-header {
                padding: 1rem 0;
            }

            .admin-title {
                font-size: 1.4rem;
            }

            .admin-welcome {
                font-size: 0.8rem;
                margin-bottom: 0.75rem;
            }

            .btn-logout {
                padding: 0.4rem 0.8rem;
                font-size: 0.85rem;
            }

            .stat-card .card-body {
                padding: 1.5rem 1rem;
            }

            .stat-icon {
                font-size: 2rem;
            }

            .stat-number {
                font-size: 1.8rem;
            }

            .table-responsive {
                border-radius: 0;
            }

            .table th,
            .table td {
                padding: 0.75rem 0.5rem;
                font-size: 0.8rem;
            }

            .btn-reset {
                font-size: 0.75rem;
                padding: 0.4rem 0.8rem;
                min-width: 100px;
            }

            .user-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.25rem;
            }

            /* Mobile Search Styles */
            .table-header .d-flex {
                flex-direction: column;
                align-items: stretch !important;
            }

            .search-container {
                margin-top: 1rem !important;
            }

            .search-container .input-group {
                width: 100% !important;
            }
        }

        @media (max-width: 576px) {
            .container {
                padding-left: 0.75rem;
                padding-right: 0.75rem;
            }

            .admin-header .row {
                text-align: center;
            }

            .admin-header .col-md-6:last-child {
                margin-top: 1rem;
            }

            .table th:nth-child(3),
            .table td:nth-child(3) {
                display: none; /* Hide email column on very small screens */
            }

            .stat-card .card-body {
                padding: 1.25rem 0.75rem;
            }

            /* Ultra-mobile search adjustments */
            .search-container .input-group {
                font-size: 0.85rem;
            }

            .search-container .form-control,
            .search-container .input-group-text,
            .search-container #clearSearch {
                padding: 0.6rem 0.75rem;
            }
        }
    </style>
</head>
<body>

<!-- Enhanced Admin Header -->
<div class="admin-header">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="admin-title">
                    <i class="fas fa-shield-alt me-2"></i>
                    Admin Panel
                </h1>
                <p class="admin-subtitle">Khrua Khun Maem PayTrack Management</p>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="admin-welcome">
                    <i class="fas fa-user-shield me-1"></i>
                    Welcome, <?= htmlspecialchars($_SESSION['admin_username']) ?>
                </div>
                <a href="?logout=1" class="btn btn-logout">
                    <i class="fas fa-sign-out-alt me-1"></i>
                    <span class="d-none d-sm-inline">Logout</span>
                </a>
            </div>
        </div>
    </div>
</div>

<div class="container mt-4 pb-4">
    <!-- Enhanced Alert Messages -->
    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <i class="fas fa-info-circle me-2"></i>
            <span><?= htmlspecialchars($message) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Enhanced Statistics Cards -->
    <div class="row mb-4">
        <div class="col-lg-4 col-md-6 mb-3">
            <div class="card stat-card users">
                <div class="card-body text-center">
                    <i class="fas fa-users stat-icon text-primary"></i>
                    <div class="stat-number text-primary"><?= number_format($totalUsers) ?></div>
                    <p class="stat-label">Total Users</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6 mb-3">
            <div class="card stat-card groups">
                <div class="card-body text-center">
                    <i class="fas fa-layer-group stat-icon text-success"></i>
                    <div class="stat-number text-success"><?= number_format($totalGroups) ?></div>
                    <p class="stat-label">Total Groups</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-md-12 mb-3">
            <div class="card stat-card meals">
                <div class="card-body text-center">
                    <i class="fas fa-utensils stat-icon text-warning"></i>
                    <div class="stat-number text-warning"><?= number_format($totalMeals) ?></div>
                    <p class="stat-label">Total Meals</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Enhanced User Management Table -->
    <div class="table-container">
        <div class="table-header">
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <h5 class="table-title mb-0">
                    <i class="fas fa-users-cog me-2"></i>
                    User Management
                    <span class="badge bg-light text-dark ms-2" id="userCount"><?= count($users) ?></span>
                </h5>
                
                <!-- Search Box -->
                <div class="search-container mt-2 mt-md-0">
                    <div class="input-group" style="width: 280px;">
                        <span class="input-group-text bg-white border-end-0">
                            <i class="fas fa-search text-muted"></i>
                        </span>
                        <input 
                            type="text" 
                            class="form-control border-start-0 ps-0" 
                            id="userSearch" 
                            placeholder="Search users..."
                            autocomplete="off"
                        >
                        <button 
                            class="btn btn-outline-secondary" 
                            type="button" 
                            id="clearSearch"
                            style="display: none;"
                            title="Clear search"
                        >
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="search-info mt-1">
                        <small class="text-muted" id="searchResults"></small>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 80px;">ID</th>
                        <th>Username</th>
                        <th class="d-none d-md-table-cell">Email</th>
                        <th class="d-none d-lg-table-cell">Join Date</th>
                        <th class="text-center" style="width: 140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fas fa-users-slash fa-3x mb-3 d-block"></i>
                                <h6>No users found</h6>
                                <small>Users will appear here once they register</small>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-primary">#<?= htmlspecialchars($user['id']) ?></span>
                                </td>
                                <td>
                                    <div class="user-info">
                                        <i class="fas fa-user user-icon"></i>
                                        <span class="fw-medium"><?= htmlspecialchars($user['username']) ?></span>
                                    </div>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <div class="user-info">
                                        <i class="fas fa-envelope user-icon"></i>
                                        <span class="text-muted"><?= htmlspecialchars($user['email']) ?></span>
                                    </div>
                                </td>
                                <td class="d-none d-lg-table-cell">
                                    <div class="user-info">
                                        <i class="fas fa-calendar user-icon"></i>
                                        <span class="text-muted"><?= date('M j, Y', strtotime($user['created_at'])) ?></span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button 
                                        type="button" 
                                        class="btn btn-reset btn-sm"
                                        onclick="resetPassword(<?= $user['id'] ?>, '<?= htmlspecialchars($user['username'], ENT_QUOTES) ?>')"
                                        title="Reset password to 123456"
                                        aria-label="Reset password for <?= htmlspecialchars($user['username']) ?>"
                                    >
                                        <i class="fas fa-key me-1"></i>
                                        <span class="d-none d-sm-inline">Reset</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Enhanced Navigation -->
    <div class="text-center">
        <a href="index.php" class="btn btn-outline-secondary btn-lg">
            <i class="fas fa-arrow-left me-2"></i>
            Back to Main Site
        </a>
    </div>
</div>

<!-- Enhanced Confirmation Modal -->
<div class="modal fade custom-modal" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmModalLabel">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Confirm Password Reset
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <i class="fas fa-key fa-3x text-warning mb-3"></i>
                    <h6>Reset Password</h6>
                </div>
                <p>Are you sure you want to reset the password for user <strong id="modalUsername"></strong>?</p>
                <div class="alert alert-warning">
                    <i class="fas fa-info-circle me-2"></i>
                    The password will be changed to: <strong>123456</strong>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmResetBtn">
                    <i class="fas fa-key me-1"></i>
                    Reset Password
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Password Reset Form (Hidden) -->
<form id="resetPasswordForm" method="post" style="display: none;">
    <input type="hidden" name="reset_password" value="1">
    <input type="hidden" name="user_id" id="resetUserId">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Enhanced password reset functionality
let currentUserId = null;
let currentUsername = null;

function resetPassword(userId, username) {
    currentUserId = userId;
    currentUsername = username;
    
    // Update modal content
    document.getElementById('modalUsername').textContent = username;
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('confirmModal'));
    modal.show();
}

// Handle confirm button click
document.getElementById('confirmResetBtn').addEventListener('click', function() {
    if (currentUserId) {
        // Add loading state
        this.classList.add('loading');
        this.disabled = true;
        
        // Set form values and submit
        document.getElementById('resetUserId').value = currentUserId;
        document.getElementById('resetPasswordForm').submit();
    }
});

// Enhanced User Search Functionality
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('userSearch');
    const clearButton = document.getElementById('clearSearch');
    const searchResults = document.getElementById('searchResults');
    const userCount = document.getElementById('userCount');
    const tableBody = document.querySelector('.table tbody');
    const allRows = Array.from(tableBody.querySelectorAll('tr'));
    const totalUsers = allRows.length;

    // Initialize search info
    updateSearchInfo(totalUsers, totalUsers);

    // Search functionality
    function performSearch() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        let visibleCount = 0;

        if (searchTerm === '') {
            // Show all rows
            allRows.forEach(row => {
                row.style.display = '';
                removeHighlights(row);
            });
            visibleCount = totalUsers;
            clearButton.style.display = 'none';
        } else {
            // Filter rows
            allRows.forEach(row => {
                const username = row.querySelector('td:nth-child(2) .fw-medium')?.textContent?.toLowerCase() || '';
                const email = row.querySelector('td:nth-child(3) .text-muted')?.textContent?.toLowerCase() || '';
                const userId = row.querySelector('td:nth-child(1) .fw-bold')?.textContent?.toLowerCase() || '';
                
                const matches = username.includes(searchTerm) || 
                               email.includes(searchTerm) || 
                               userId.includes(searchTerm);

                if (matches) {
                    row.style.display = '';
                    highlightMatches(row, searchTerm);
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                    removeHighlights(row);
                }
            });
            clearButton.style.display = 'inline-block';
        }

        updateSearchInfo(visibleCount, totalUsers);
        
        // Show no results message if needed
        showNoResultsMessage(visibleCount === 0 && searchTerm !== '');
    }

    // Highlight matching text
    function highlightMatches(row, searchTerm) {
        removeHighlights(row);
        
        const textElements = row.querySelectorAll('.fw-medium, .text-muted, .fw-bold');
        textElements.forEach(element => {
            const text = element.textContent;
            const regex = new RegExp(`(${escapeRegex(searchTerm)})`, 'gi');
            
            if (regex.test(text)) {
                element.innerHTML = text.replace(regex, '<span class="search-highlight">$1</span>');
            }
        });
    }

    // Remove highlights
    function removeHighlights(row) {
        const highlightedElements = row.querySelectorAll('.search-highlight');
        highlightedElements.forEach(element => {
            const parent = element.parentNode;
            parent.replaceChild(document.createTextNode(element.textContent), element);
            parent.normalize();
        });
    }

    // Escape regex special characters
    function escapeRegex(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    // Update search information
    function updateSearchInfo(visible, total) {
        userCount.textContent = visible;
        
        if (visible === total) {
            searchResults.textContent = '';
        } else if (visible === 0) {
            searchResults.textContent = 'No users found';
            searchResults.className = 'text-danger';
        } else {
            searchResults.textContent = `Showing ${visible} of ${total} users`;
            searchResults.className = 'text-info';
        }
    }

    // Show/hide no results message
    function showNoResultsMessage(show) {
        let noResultsRow = tableBody.querySelector('.no-results-row');
        
        if (show && !noResultsRow) {
            noResultsRow = document.createElement('tr');
            noResultsRow.className = 'no-results-row no-results';
            noResultsRow.innerHTML = `
                <td colspan="5" class="text-center py-5 text-muted">
                    <i class="fas fa-search-minus fa-3x mb-3 d-block"></i>
                    <h6>No users found</h6>
                    <small>Try adjusting your search terms</small>
                </td>
            `;
            tableBody.appendChild(noResultsRow);
        } else if (!show && noResultsRow) {
            noResultsRow.remove();
        }
    }

    // Event listeners
    searchInput.addEventListener('input', performSearch);
    searchInput.addEventListener('keyup', function(e) {
        if (e.key === 'Escape') {
            this.value = '';
            performSearch();
            this.blur();
        }
    });

    clearButton.addEventListener('click', function() {
        searchInput.value = '';
        performSearch();
        searchInput.focus();
    });

    // Focus search on Ctrl+F or Cmd+F
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
            e.preventDefault();
            searchInput.focus();
            searchInput.select();
        }
    });
});

// Auto-hide alerts after 8 seconds
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
    alerts.forEach(function(alert) {
        if (bootstrap.Alert.getInstance(alert)) {
            bootstrap.Alert.getInstance(alert).close();
        } else {
            new bootstrap.Alert(alert).close();
        }
    });
}, 8000);
</script>

</body>
</html>