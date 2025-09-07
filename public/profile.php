<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$updateMsg = '';
$passwordMsg = '';
$bankMsg = '';

// Handle success messages from redirects
if (isset($_GET['bank_success'])) {
    $bankMsg = '<div class="alert alert-success mb-3">Bank account added successfully!</div>';
} elseif (isset($_GET['bank_updated'])) {
    $bankMsg = '<div class="alert alert-success mb-3">Bank account updated successfully!</div>';
} elseif (isset($_GET['bank_deleted'])) {
    $bankMsg = '<div class="alert alert-success mb-3">Bank account deleted successfully!</div>';
} elseif (isset($_GET['default_set'])) {
    $bankMsg = '<div class="alert alert-success mb-3">Default bank account updated!</div>';
}

// Handle username update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_username'])) {
    $new_username = trim($_POST['new_username']);
    if ($new_username !== '') {
        // Check if username is taken
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$new_username, $_SESSION['user_id']]);
        if ($stmt->fetch()) {
            $updateMsg = '<div class="alert alert-danger mb-3">Username is already taken.</div>';
        } else {
            $stmt = $pdo->prepare("UPDATE users SET username = ? WHERE id = ?");
            if ($stmt->execute([$new_username, $_SESSION['user_id']])) {
                $updateMsg = '<div class="alert alert-success mb-3">Username updated successfully.</div>';
                // Update session or reload user info
                $_SESSION['username'] = $new_username;
            } else {
                $updateMsg = '<div class="alert alert-danger mb-3">Failed to update username.</div>';
            }
        }
    } else {
        $updateMsg = '<div class="alert alert-danger mb-3">Username cannot be empty.</div>';
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Fetch current password hash
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user_data) {
        $passwordMsg = '<div class="alert alert-danger mb-3">User not found.</div>';
    } elseif (!password_verify($current_password, $user_data['password_hash'])) {
        $passwordMsg = '<div class="alert alert-danger mb-3">Current password is incorrect.</div>';
    } elseif (strlen($new_password) < 6) {
        $passwordMsg = '<div class="alert alert-danger mb-3">New password must be at least 6 characters long.</div>';
    } elseif ($new_password !== $confirm_password) {
        $passwordMsg = '<div class="alert alert-danger mb-3">New passwords do not match.</div>';
    } else {
        // Update password
        $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        if ($stmt->execute([$new_password_hash, $_SESSION['user_id']])) {
            $passwordMsg = '<div class="alert alert-success mb-3">Password updated successfully.</div>';
        } else {
            $passwordMsg = '<div class="alert alert-danger mb-3">Failed to update password.</div>';
        }
    }
}

// Fetch user bank accounts for summary display only
$user_bank_accounts = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM user_bank_accounts WHERE user_id = ? ORDER BY is_default DESC, created_at DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $user_bank_accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $user_bank_accounts = [];
}

// Fetch Thai banks data from database (for display purposes)
$thai_banks = [];
try {
    $stmt = $pdo->prepare("SELECT name, short_code, color, icon_path FROM thai_banks ORDER BY name");
    $stmt->execute();
    $banks_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Convert to associative array for easier access
    foreach ($banks_data as $bank) {
        $thai_banks[$bank['name']] = [
            'color' => $bank['color'],
            'short' => $bank['short_code'],
            'icon' => $bank['icon_path']
        ];
    }
} catch (PDOException $e) {
    // Fallback to basic array if database query fails
    $thai_banks = [
        'Bangkok Bank' => ['color' => '#1e3a8a', 'short' => 'BBL', 'icon' => ''],
        'Kasikorn Bank' => ['color' => '#059669', 'short' => 'KBANK', 'icon' => ''],
        'Other' => ['color' => '#6b7280', 'short' => 'OTHER', 'icon' => '']
    ];
}

// Fetch user info
$stmt = $pdo->prepare("SELECT username, email, created_at FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Groups you own
$stmt = $pdo->prepare("SELECT id, group_name, created_at FROM `groups` WHERE created_by = ?");
$stmt->execute([$_SESSION['user_id']]);
$groups_own = $stmt->fetchAll(PDO::FETCH_ASSOC);

// // Groups you are a member of but not owned by yourself
$stmt = $pdo->prepare("
    SELECT g.id, g.group_name, g.created_at, gm.last_viewed_at, u.username AS owner_name
    FROM group_members gm
    JOIN `groups` g ON gm.group_id = g.id
    JOIN group_members gm_owner ON gm_owner.group_id = g.id AND gm_owner.role = 'owner'
    JOIN users u ON gm_owner.user_id = u.id
    WHERE gm.user_id = ? 
      AND gm.role != 'owner'
      AND u.username != (
          SELECT username FROM users WHERE id = ?
      )
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$groups_member = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Profile - Khrua Khun Maem PayTrack";
include __DIR__ . '/../app/views/layouts/header.php';
?>

<link rel="stylesheet" href="assets/css/profile.css">

<div class="container py-4">
    <!-- Profile Info -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h4 mb-3 text-primary fw-bold">
                <i class="fas fa-user-circle me-2"></i>
                User Profile
            </h2>
            <?= $updateMsg ?>
            <form method="post" class="mb-2">
                <div class="row g-2">
                    <div class="col-12 col-sm-6 col-md-4">
                        <label for="new_username" class="form-label"><strong>Username:</strong></label>
                        <input type="text" id="new_username" name="new_username" value="<?= htmlspecialchars($user['username']) ?>" class="form-control" required>
                    </div>
                    <div class="col-12 col-sm-6 col-md-auto d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100 w-sm-auto">
                            <i class="fas fa-save me-1"></i>
                            Update Username
                        </button>
                    </div>
                </div>
            </form>
            <p class="mb-1"><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
            <p class="mb-0"><strong>Member since:</strong> <?= date('F d, Y', strtotime($user['created_at'])) ?></p>
        </div>
    </div>

    <!-- Password Change Section -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h3 class="h5 mb-3 text-warning fw-bold">
                <i class="fas fa-key me-2"></i>
                Change Password
            </h3>
            <?= $passwordMsg ?>
            
            <form method="post" id="passwordChangeForm" novalidate>
                <input type="hidden" name="change_password" value="1">
                
                <div class="row">
                    <div class="col-12 col-md-6 mb-3">
                        <label for="current_password" class="form-label">
                            <i class="fas fa-lock me-1"></i>
                            Current Password
                        </label>
                        <div class="input-group">
                            <input 
                                type="password" 
                                class="form-control" 
                                id="current_password" 
                                name="current_password" 
                                required
                                autocomplete="current-password"
                            >
                            <button 
                                class="btn btn-outline-secondary" 
                                type="button" 
                                onclick="togglePassword('current_password')"
                                aria-label="Toggle current password visibility"
                            >
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-12 col-md-6 mb-3">
                        <label for="new_password" class="form-label">
                            <i class="fas fa-key me-1"></i>
                            New Password
                        </label>
                        <div class="input-group">
                            <input 
                                type="password" 
                                class="form-control" 
                                id="new_password" 
                                name="new_password" 
                                required
                                minlength="6"
                                autocomplete="new-password"
                            >
                            <button 
                                class="btn btn-outline-secondary" 
                                type="button" 
                                onclick="togglePassword('new_password')"
                                aria-label="Toggle new password visibility"
                            >
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="form-text">
                            <i class="fas fa-info-circle me-1"></i>
                            Password must be at least 6 characters long
                        </div>
                    </div>
                    
                    <div class="col-12 col-md-6 mb-3">
                        <label for="confirm_password" class="form-label">
                            <i class="fas fa-check-double me-1"></i>
                            Confirm New Password
                        </label>
                        <div class="input-group">
                            <input 
                                type="password" 
                                class="form-control" 
                                id="confirm_password" 
                                name="confirm_password" 
                                required
                                minlength="6"
                                autocomplete="new-password"
                            >
                            <button 
                                class="btn btn-outline-secondary" 
                                type="button" 
                                onclick="togglePassword('confirm_password')"
                                aria-label="Toggle confirm password visibility"
                            >
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div id="password-match-feedback" class="form-text"></div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-sm-flex gap-2">
                            <button type="submit" class="btn btn-warning" id="changePasswordBtn">
                                <i class="fas fa-key me-1"></i>
                                Change Password
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="resetPasswordForm()">
                                <i class="fas fa-undo me-1"></i>
                                Reset Form
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Bank Accounts Quick Access -->
    <div class="bank-accounts-section mb-4">
        <div class="section-header">
            <div class="section-title-wrapper">
                <div class="section-icon bank-icon-header">
                    <i class="fas fa-university"></i>
                </div>
                <div class="section-title-content">
                    <h4 class="section-title">My Bank Accounts</h4>
                    <p class="section-subtitle">Quick access to your payment methods</p>
                </div>
            </div>
        </div>
        
        <?= $bankMsg ?>
        
        <!-- Bank Accounts Summary -->
        <?php if (!empty($user_bank_accounts)): ?>
            <div class="bank-summary-container">
                <div class="row">
                    <div class="col-md-6">
                        <div class="summary-card">
                            <div class="summary-content">
                                <div class="summary-icon">
                                    <i class="fas fa-credit-card"></i>
                                </div>
                                <div class="summary-info">
                                    <h5 class="summary-number"><?= count($user_bank_accounts) ?></h5>
                                    <p class="summary-label">Bank Accounts</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="summary-card">
                            <div class="summary-content">
                                <div class="summary-icon default-icon">
                                    <i class="fas fa-star"></i>
                                </div>
                                <div class="summary-info">
                                    <?php 
                                    $default_account = array_filter($user_bank_accounts, function($acc) { return $acc['is_default']; });
                                    $default_account = !empty($default_account) ? array_values($default_account)[0] : null;
                                    ?>
                                    <h6 class="summary-bank"><?= $default_account ? htmlspecialchars($default_account['bank_name']) : 'None Set' ?></h6>
                                    <p class="summary-label">Default Account</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="quick-actions mt-3">
                    <a href="bank_accounts.php" class="quick-action-btn">
                        <i class="fas fa-cog"></i>
                        Manage Banks
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="empty-banks-state">
                <div class="empty-illustration">
                    <i class="fas fa-university"></i>
                </div>
                <h5 class="empty-title">No Bank Accounts Yet</h5>
                <p class="empty-description">Add your bank accounts to make payment processing easier when uploading payment slips.</p>
                <a href="bank_accounts.php" class="empty-action-btn">
                    <i class="fas fa-plus"></i>
                    Add Your First Bank Account
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Groups You Own -->
    <div class="groups-section mb-4">
        <div class="section-header">
            <div class="section-title-wrapper">
                <div class="section-icon owned-icon">
                    <i class="fas fa-crown"></i>
                </div>
                <div class="section-title-content">
                    <h4 class="section-title">Groups You Own</h4>
                    <p class="section-subtitle">Manage and control your groups</p>
                </div>
            </div>
            <a href="create_group.php" class="create-group-btn">
                <i class="fas fa-plus"></i>
                <span>Create Group</span>
            </a>
        </div>

        <?php if ($groups_own): ?>
            <div class="groups-container">
                <?php foreach ($groups_own as $group): ?>
                    <div class="modern-group-card owned-card">
                        <div class="card-top">
                            <div class="group-avatar owned-avatar">
                                <i class="fas fa-crown"></i>
                            </div>
                            <div class="group-badge owned-badge">Owner</div>
                        </div>
                        <div class="card-content">
                            <h5 class="group-title"><?= htmlspecialchars($group['group_name']) ?></h5>
                            <div class="group-meta">
                                <span class="meta-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    Created <?= date('M j, Y', strtotime($group['created_at'])) ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-actions">
                            <a href="group_detail.php?group_id=<?= $group['id'] ?>" class="primary-action">
                                <i class="fas fa-cog"></i>
                                Manage
                            </a>
                            <button class="secondary-action" onclick="if(confirm('Delete this group permanently?')) window.location.href='delete_group.php?group_id=<?= $group['id'] ?>'">
                                <i class="fas fa-trash-alt"></i>
                                Delete
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-groups-state">
                <div class="empty-illustration">
                    <i class="fas fa-crown"></i>
                </div>
                <h5 class="empty-title">Create Your First Group</h5>
                <p class="empty-description">Start managing shared expenses by creating a group and inviting your friends!</p>
                <a href="create_group.php" class="empty-action-btn">
                    <i class="fas fa-plus"></i>
                    Create Your First Group
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Groups You're a Member Of -->
    <div class="groups-section mb-4">
        <div class="section-header">
            <div class="section-title-wrapper">
                <div class="section-icon member-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="section-title-content">
                    <h4 class="section-title">Groups You're a Member Of</h4>
                    <p class="section-subtitle">Groups where you participate</p>
                </div>
            </div>
        </div>
        
        <?php if ($groups_member): ?>            
            <div class="groups-container">
                <?php foreach ($groups_member as $group): ?>
                    <?php
                    $is_new = empty($group['last_viewed_at']) || strtotime($group['last_viewed_at']) < strtotime($group['created_at']);
                    ?>
                    <div class="modern-group-card member-card <?= $is_new ? 'has-new-badge' : '' ?>">
                        <div class="card-top">
                            <div class="group-avatar member-avatar">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="group-badge member-badge">
                                <?= $is_new ? 'New' : 'Member' ?>
                            </div>
                        </div>
                        <div class="card-content">
                            <h5 class="group-title"><?= htmlspecialchars($group['group_name']) ?></h5>
                            <div class="group-meta">
                                <span class="meta-item">
                                    <i class="fas fa-user-crown"></i>
                                    Owner: <?= htmlspecialchars($group['owner_name']) ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    Created <?= date('M j, Y', strtotime($group['created_at'])) ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-actions">
                            <a href="group_detail.php?group_id=<?= $group['id'] ?>" class="primary-action member-action">
                                <i class="fas fa-eye"></i>
                                View Details
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-groups-state">
                <div class="empty-illustration">
                    <i class="fas fa-user-friends"></i>
                </div>
                <h5 class="empty-title">No Group Memberships</h5>
                <p class="empty-description">You haven't joined any groups yet. Ask friends to invite you to their groups!</p>
            </div>
        <?php endif; ?>
    </div>
</div>


<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>

<script>
// Reset password form function
function resetPasswordForm() {
    document.getElementById('current_password').value = ''
    document.getElementById('new_password').value = ''
    document.getElementById('confirm_password').value = ''
}

// Form validation and submission
document.addEventListener('DOMContentLoaded', function() {
    // Add any additional initialization here
    console.log('Profile page loaded successfully')
})
</script>


