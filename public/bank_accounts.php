<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$bankMsg = '';

// Handle bank account management
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_bank_account'])) {
        $bank_name = trim($_POST['bank_name'] ?? '');
        $account_number = trim($_POST['account_number'] ?? '');
        $account_name = trim($_POST['account_name'] ?? '');
      
        if (!empty($bank_name) && !empty($account_number)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO user_bank_accounts (user_id, bank_name, account_number, account_name) VALUES (?, ?, ?, ?)");
                $result = $stmt->execute([$_SESSION['user_id'], $bank_name, $account_number, $account_name]);
                
                if ($result) {
                    header("Location: bank_accounts.php?bank_success=1");
                    exit;
                } else {
                    $bankMsg = '<div class="alert alert-danger">Failed to add bank account.</div>';
                }
            } catch (PDOException $e) {
                $bankMsg = '<div class="alert alert-danger">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        } else {
            $bankMsg = '<div class="alert alert-danger">Please fill in bank name and account number.</div>';
        }
    }
    
    if (isset($_POST['set_default_account'])) {
        $account_id = (int)$_POST['account_id'];
        try {
            // First, remove default from all user accounts
            $stmt = $pdo->prepare("UPDATE user_bank_accounts SET is_default = 0 WHERE user_id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            
            // Then set the selected account as default
            $stmt = $pdo->prepare("UPDATE user_bank_accounts SET is_default = 1 WHERE id = ? AND user_id = ?");
            if ($stmt->execute([$account_id, $_SESSION['user_id']])) {
                header("Location: bank_accounts.php?default_set=1");
                exit;
            } else {
                $bankMsg = '<div class="alert alert-danger">Failed to set default account.</div>';
            }
        } catch (PDOException $e) {
            $bankMsg = '<div class="alert alert-danger">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
    
    if (isset($_POST['delete_bank_account'])) {
        $account_id = (int)$_POST['account_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM user_bank_accounts WHERE id = ? AND user_id = ?");
            if ($stmt->execute([$account_id, $_SESSION['user_id']])) {
                header("Location: bank_accounts.php?bank_deleted=1");
                exit;
            } else {
                $bankMsg = '<div class="alert alert-danger">Failed to delete bank account.</div>';
            }
        } catch (PDOException $e) {
            $bankMsg = '<div class="alert alert-danger">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
}

// Handle success messages
if (isset($_GET['bank_success'])) {
    $bankMsg = '<div class="alert alert-success">Bank account added successfully!</div>';
} elseif (isset($_GET['bank_deleted'])) {
    $bankMsg = '<div class="alert alert-success">Bank account deleted successfully!</div>';
} elseif (isset($_GET['default_set'])) {
    $bankMsg = '<div class="alert alert-success">Default bank account updated!</div>';
}

// Fetch user bank accounts
$user_bank_accounts = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM user_bank_accounts WHERE user_id = ? ORDER BY is_default DESC, created_at DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $user_bank_accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $user_bank_accounts = [];
}

// Fetch Thai banks from database
$thai_banks = [];
try {
    $stmt = $pdo->query("SELECT name, short_code, color, icon_path FROM thai_banks ORDER BY name");
    $banks_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($banks_data as $bank) {
        $thai_banks[$bank['name']] = [
            'color' => $bank['color'],
            'short' => $bank['short_code'],
            'icon' => $bank['icon_path']
        ];
    }
} catch (PDOException $e) {
    // Fallback to hardcoded banks if database query fails
    $thai_banks = [
        'Bangkok Bank' => ['color' => '#1e3a8a', 'short' => 'BBL', 'icon' => ''],
        'Kasikorn Bank' => ['color' => '#16a34a', 'short' => 'KBANK', 'icon' => ''],
        'Siam Commercial Bank' => ['color' => '#7c3aed', 'short' => 'SCB', 'icon' => ''],
        'Krung Thai Bank' => ['color' => '#0ea5e9', 'short' => 'KTB', 'icon' => ''],
        'TMBThanachart Bank' => ['color' => '#ea580c', 'short' => 'TTB', 'icon' => ''],
    ];
}

$pageTitle = "Manage Account - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
    /* Enhanced Mobile Responsiveness */
    .bank-card { 
        border-left: 4px solid #007bff; 
        transition: all 0.3s ease;
        margin-bottom: 1rem;
    }
    
    .bank-card:hover { 
        transform: translateY(-2px); 
        box-shadow: 0 4px 12px rgba(0,0,0,0.1); 
    }
    
    .default-account { 
        border-left-color: #28a745 !important; 
        background: linear-gradient(135deg, #f8fff8 0%, #f0fff0 100%);
    }
    
    .alert { 
        border-radius: 8px; 
        margin-bottom: 1rem;
    }
    
    /* Mobile-specific improvements */
    @media (max-width: 768px) {
        .container {
            padding-left: 8px;
            padding-right: 8px;
        }
        
        .card-body {
            padding: 1rem 0.75rem;
        }
        
        .btn {
            font-size: 0.9rem;
            padding: 0.6rem 1.2rem;
            min-height: 44px; /* Better touch targets */
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            min-height: 40px;
        }
        
        h2, .h2 {
            font-size: 1.4rem;
            margin-bottom: 0.5rem;
        }
        
        h5, .h5 {
            font-size: 1.1rem;
            margin-bottom: 0.75rem;
        }
        
        .form-control {
            font-size: 16px; /* Prevents zoom on iOS */
            padding: 0.875rem;
            border-radius: 8px;
            border: 2px solid #e9ecef;
            transition: border-color 0.2s ease;
        }
        
        .form-control:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.15);
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }
        
        /* Stack form elements on mobile */
        .row.g-3 > div {
            margin-bottom: 1.25rem;
        }
        
        .row.g-3 > div:last-child {
            margin-bottom: 0;
        }
        
        /* Better button spacing on mobile */
        .btn-group-mobile {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            width: 100%;
        }
        
        .btn-group-mobile .btn {
            width: 100%;
            justify-content: center;
        }
        
        /* Improve readability */
        .card-title {
            font-size: 1.05rem;
            line-height: 1.4;
            margin-bottom: 0.75rem;
        }
        
        .font-monospace {
            font-size: 0.95rem;
            word-break: break-all;
            line-height: 1.4;
        }
        
        /* Touch-friendly targets */
        .btn-group .btn {
            min-height: 44px;
            min-width: 44px;
        }
        
        /* Better card spacing */
        .bank-card {
            margin-bottom: 1.25rem;
        }
        
        /* Improve account number display */
        .account-number {
            padding: 0.75rem;
            font-size: 0.95rem;
            margin-bottom: 0.75rem;
        }
    }
    
    /* Extra small devices */
    @media (max-width: 576px) {
        .container {
            padding-left: 5px;
            padding-right: 5px;
        }
        
        .card {
            border-radius: 12px;
            margin-bottom: 1rem;
        }
        
        .card-body {
            padding: 1rem;
        }
        
        .card-header {
            padding: 0.875rem 1rem;
        }
        
        /* Header responsive design */
        .page-header .d-flex {
            flex-direction: column;
            gap: 1rem;
            align-items: flex-start !important;
        }
        
        .page-header h2 {
            font-size: 1.25rem;
            margin-bottom: 0.25rem;
        }
        
        .page-header .btn {
            align-self: stretch;
            text-align: center;
        }
        
        /* Form improvements */
        .form-control {
            padding: 1rem;
            font-size: 16px;
            border-radius: 10px;
        }
        
        .btn {
            padding: 0.875rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
        }
        
        /* Bank card mobile layout */
        .bank-card .d-flex {
            flex-direction: column !important;
            gap: 1rem !important;
        }
        
        .bank-card .flex-grow-1 {
            width: 100%;
        }
        
        .bank-card form {
            width: 100%;
        }
        
        .bank-card .btn {
            width: 100%;
            justify-content: center;
        }
        
        /* Bank indicator mobile sizing */
        .bank-indicator {
            width: 80px;
            height: 80px;
            margin-right: 0.75rem;
        }
        
        /* Typography adjustments */
        .card-title {
            font-size: 1rem;
            margin-bottom: 0.5rem;
        }
        
        .card-text {
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        /* Alert spacing */
        .alert {
            margin-bottom: 1rem;
            padding: 0.875rem;
            border-radius: 10px;
        }
    }
    
    /* Account number styling */
    .account-number {
        font-family: 'Monaco', 'Courier New', monospace;
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        padding: 0.75rem;
        border-radius: 8px;
        cursor: pointer;
        word-break: break-all;
        font-size: 0.9rem;
        transition: all 0.3s ease;
        border: 1px solid #dee2e6;
        position: relative;
        overflow: hidden;
    }
    
    .account-number:hover {
        background: linear-gradient(135deg, #e9ecef 0%, #dee2e6 100%);
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    
    .account-number:active {
        transform: translateY(0);
        background: linear-gradient(135deg, #dee2e6 0%, #ced4da 100%);
    }
    
    /* Bank indicator circle */
    .bank-indicator {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 0.8rem;
        font-weight: bold;
        margin-right: 0.5rem;
        flex-shrink: 0;
        overflow: hidden;
        border: 2px solid #e9ecef;
        position: relative;
    }
    
    .bank-indicator img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 50%;
    }
    
    .bank-indicator.fallback {
        background-color: var(--bank-color, #6c757d);
    }
    
    /* Better spacing */
    .mb-custom {
        margin-bottom: 2rem;
    }
    
    /* Default badge styling */
    .default-badge {
        background: linear-gradient(135deg, #28a745, #20c997);
        color: white;
        padding: 0.25rem 0.5rem;
        border-radius: 12px;
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        white-space: nowrap;
    }
    
    /* Mobile interaction improvements */
    @media (max-width: 768px) {
        .bank-name {
            word-break: break-word;
            line-height: 1.3;
        }
        
        .card-title {
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        
        .default-badge {
            font-size: 0.7rem;
            padding: 0.2rem 0.4rem;
        }
        
        /* Improve touch targets */
        .account-number {
            min-height: 44px;
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
        }
        
        /* Better button layout on mobile */
        .btn-group-mobile {
            margin-top: 1rem;
        }
        
        .btn-group-mobile .btn {
            margin-bottom: 0.5rem;
        }
        
        .btn-group-mobile .btn:last-child {
            margin-bottom: 0;
        }
    }
    
    /* Loading state for copy action */
    .account-number.copying {
        background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
        border-color: #28a745;
    }
    
    /* Smooth transitions */
    .bank-card, .btn, .form-control, .account-number {
        transition: all 0.3s ease;
    }
    
    /* Focus states for accessibility */
    .btn:focus, .form-control:focus, .account-number:focus {
        outline: 2px solid #007bff;
        outline-offset: 2px;
    }
</style>

<body>
    <div class="container py-4">
        <div class="row">
            <div class="col-12">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-start mb-4 page-header">
                    <div>
                        <h2><i class="fas fa-university text-primary me-2"></i>Bank Accounts</h2>
                        <p class="text-muted mb-0 d-none d-md-block">Manage your payment methods for easier transactions</p>
                    </div>
                    <a href="profile.php" class="btn btn-outline-primary">
                        <i class="fas fa-arrow-left me-1"></i>
                        <span class="d-none d-sm-inline">Back to Profile</span>
                        <span class="d-sm-none">Back</span>
                    </a>
                </div>

                <?= $bankMsg ?>

                <!-- Add Form -->
                <div class="card mb-custom">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add New Bank Account</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="add_bank_account" value="1">
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Bank *</label>
                                    <select class="form-control" name="bank_name" required>
                                        <option value="">Select Bank</option>
                                        <?php foreach ($thai_banks as $bank => $info): ?>
                                            <option value="<?= htmlspecialchars($bank) ?>"><?= htmlspecialchars($bank) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Account Number *</label>
                                    <input type="text" class="form-control" name="account_number" 
                                           placeholder="123-4-56789-0" required maxlength="50">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Account Name</label>
                                    <input type="text" class="form-control" name="account_name" 
                                           placeholder="Optional" maxlength="100">
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-plus me-1"></i> Add Bank Account
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Accounts List -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-credit-card me-2"></i>Your Bank Accounts (<?= count($user_bank_accounts) ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($user_bank_accounts)): ?>
                            <div class="row">
                                <?php foreach ($user_bank_accounts as $account): ?>
                                    <div class="col-12 col-lg-6 mb-3">
                                        <div class="card bank-card <?= $account['is_default'] ? 'default-account' : '' ?>" 
                                             style="border-left-color: <?= $thai_banks[$account['bank_name']]['color'] ?? '#6c757d' ?>">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div class="flex-grow-1">
                                                        <h6 class="card-title mb-2 d-flex align-items-center flex-wrap">
                                                            <div class="bank-indicator" 
                                                                 style="--bank-color: <?= $thai_banks[$account['bank_name']]['color'] ?? '#6c757d' ?>">
                                                                <?php if (isset($thai_banks[$account['bank_name']]['icon']) && !empty($thai_banks[$account['bank_name']]['icon'])): ?>
                                                                    <img src="<?= htmlspecialchars($thai_banks[$account['bank_name']]['icon']) ?>" 
                                                                         alt="<?= htmlspecialchars($account['bank_name']) ?>"
                                                                         onerror="this.style.display='none'; this.parentElement.classList.add('fallback'); this.parentElement.innerHTML='<?= $thai_banks[$account['bank_name']]['short'] ?? 'B' ?>';">
                                                                <?php else: ?>
                                                                    <span class="fallback" style="background-color: <?= $thai_banks[$account['bank_name']]['color'] ?? '#6c757d' ?>">
                                                                        <?= $thai_banks[$account['bank_name']]['short'] ?? 'B' ?>
                                                                    </span>
                                                                <?php endif; ?>
                                                            </div>
                                                            <span class="bank-name"><?= htmlspecialchars($account['bank_name']) ?></span>
                                                            <?php if ($account['is_default']): ?>
                                                                <span class="default-badge ms-2">
                                                                    <i class="fas fa-star"></i> Default
                                                                </span>
                                                            <?php endif; ?>
                                                        </h6>
                                                        
                                                        <div class="account-number mb-2" 
                                                             onclick="copyToClipboard('<?= htmlspecialchars($account['account_number']) ?>')" 
                                                             title="Tap to copy">
                                                            <i class="fas fa-credit-card me-2 text-muted"></i>
                                                            <?= htmlspecialchars($account['account_number']) ?>
                                                            <i class="fas fa-copy ms-2 text-muted"></i>
                                                        </div>
                                                        
                                                        <div class="mb-2">
                                                                <small class="text-muted">
                                                                    <i class="fas fa-user me-1"></i><?= htmlspecialchars($account['account_name']) ?>
                                                                </small>
                                                        </div>
                                                        
                                                        <small class="text-muted">
                                                            <i class="fas fa-calendar-plus me-1"></i>
                                                            Added <?= date('M j, Y', strtotime($account['created_at'])) ?>
                                                        </small>
                                                    </div>
                                                    
                                                    <!-- Action Buttons -->
                                                    <div class="btn-group-mobile d-lg-flex gap-2">
                                                        <?php if (!$account['is_default']): ?>
                                                            <form method="POST" style="display: inline;">
                                                                <input type="hidden" name="account_id" value="<?= $account['id'] ?>">
                                                                <input type="hidden" name="set_default_account" value="<?= "1" ?>">
                                                                <button type="submit" name="set_default_account" class="btn btn-sm btn-outline-warning">
                                                                    <i class="fas fa-star"></i> 
                                                                    <span class="d-none d-md-inline">Set Default</span>
                                                                    <span class="d-md-none">Default</span>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                        
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="account_id" value="<?= $account['id'] ?>">
                                                            <input type="hidden" name="delete_bank_account" value="<?= "1" ?>">
                                                            <button type="submit" name="delete_bank_account" class="btn btn-sm btn-outline-danger" 
                                                                    onclick="return confirm('Are you sure you want to delete this bank account?')">
                                                                <i class="fas fa-trash"></i>
                                                                <span class="d-none d-md-inline">Delete</span>
                                                                <span class="d-md-none">Delete</span>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-university fa-4x text-muted mb-3"></i>
                                <h5 class="text-muted">No Bank Accounts Yet</h5>
                                <p class="text-muted">Add your first bank account above to get started.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Copy to clipboard function with mobile improvements
        function copyToClipboard(text) {
            const element = event.target.closest('.account-number');
            element.classList.add('copying');
            
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(() => {
                    showCopySuccess(element, text);
                }).catch(() => {
                    fallbackCopy(text, element);
                });
            } else {
                fallbackCopy(text, element);
            }
        }

        function showCopySuccess(element, text) {
            const originalHtml = element.innerHTML;
            element.innerHTML = `<i class="fas fa-credit-card me-2 text-success"></i>${text}<i class="fas fa-check text-success ms-2"></i>`;
            
            setTimeout(() => {
                element.innerHTML = originalHtml;
                element.classList.remove('copying');
            }, 2000);
        }

        function fallbackCopy(text, element) {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.opacity = '0';
            document.body.appendChild(textArea);
            textArea.select();
            
            try {
                document.execCommand('copy');
                showCopySuccess(element, text);
            } catch (err) {
                alert('Account number: ' + text);
                element.classList.remove('copying');
            }
            
            document.body.removeChild(textArea);
        }

        
        // Mobile improvements
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Bank accounts page loaded successfully');
            
            // Prevent zoom on iOS form inputs
            if (/iPad|iPhone|iPod/.test(navigator.userAgent)) {
                document.querySelectorAll('input, select, textarea').forEach(element => {
                    if (element.style.fontSize !== '16px') {
                        element.style.fontSize = '16px';
                    }
                });
            }
            
            // Add touch feedback for mobile
            if ('ontouchstart' in window) {
                document.querySelectorAll('.btn, .account-number').forEach(element => {
                    element.addEventListener('touchstart', function() {
                        this.style.opacity = '0.8';
                    });
                    
                    element.addEventListener('touchend', function() {
                        setTimeout(() => {
                            this.style.opacity = '1';
                        }, 150);
                    });
                });
            }
            
            // Improve form validation feedback
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    const submitBtn = this.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = submitBtn.innerHTML.replace(/(<i[^>]*><\/i>)/, '$1 <span class="spinner-border spinner-border-sm"></span>');
                        
                        setTimeout(() => {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = submitBtn.innerHTML.replace(/ <span class="spinner-border spinner-border-sm"><\/span>/, '');
                        }, 3000);
                    }
                });
            });
        });
    </script>

    <?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
</body>
</html>
