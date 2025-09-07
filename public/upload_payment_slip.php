<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/bank_account_helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Get user's bank accounts
$user_bank_accounts = getUserBankAccounts($pdo, $user_id);
$thai_banks = getThaiBanks();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $user_bank_account_id = (int)($_POST['user_bank_account_id'] ?? 0);
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_date = $_POST['payment_date'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    
    // Validate inputs
    if (!$order_id || !$user_bank_account_id || !$amount || !$payment_date) {
        $error = 'Please fill in all required fields.';
    } else {
        // Verify the bank account belongs to the user
        $stmt = $pdo->prepare("SELECT * FROM user_bank_accounts WHERE id = ? AND user_id = ?");
        $stmt->execute([$user_bank_account_id, $user_id]);
        $selected_account = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$selected_account) {
            $error = 'Invalid bank account selected.';
        } else {
            // Handle file upload (if any)
            $slip_filename = null;
            if (isset($_FILES['payment_slip']) && $_FILES['payment_slip']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = __DIR__ . '/uploads/payment_slips/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_extension = strtolower(pathinfo($_FILES['payment_slip']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'pdf'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $slip_filename = 'slip_' . $order_id . '_' . time() . '.' . $file_extension;
                    $slip_path = $upload_dir . $slip_filename;
                    
                    if (!move_uploaded_file($_FILES['payment_slip']['tmp_name'], $slip_path)) {
                        $error = 'Failed to upload payment slip.';
                    }
                } else {
                    $error = 'Invalid file type. Please upload JPG, PNG, or PDF files only.';
                }
            }
            
            if (!$error) {
                try {
                    // Create payments table if it doesn't exist
                    $createTable = "CREATE TABLE IF NOT EXISTS payments (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        order_id INT NOT NULL,
                        user_id INT NOT NULL,
                        user_bank_account_id INT NOT NULL,
                        amount DECIMAL(10, 2) NOT NULL,
                        payment_date DATE NOT NULL,
                        slip_filename VARCHAR(255),
                        notes TEXT,
                        status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
                        verified_by INT NULL,
                        verified_at TIMESTAMP NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_order_id (order_id),
                        INDEX idx_user_id (user_id),
                        FOREIGN KEY (user_bank_account_id) REFERENCES user_bank_accounts(id)
                    )";
                    $pdo->exec($createTable);
                    
                    // Insert payment record
                    $stmt = $pdo->prepare("INSERT INTO payments (order_id, user_id, user_bank_account_id, amount, payment_date, slip_filename, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    
                    if ($stmt->execute([$order_id, $user_id, $user_bank_account_id, $amount, $payment_date, $slip_filename, $notes])) {
                        $success = 'Payment slip uploaded successfully! Your payment is now pending verification.';
                        
                        // Clear form data
                        $_POST = [];
                    } else {
                        $error = 'Failed to save payment information.';
                    }
                } catch (PDOException $e) {
                    $error = 'Database error: ' . $e->getMessage();
                    error_log("Payment upload error: " . $e->getMessage());
                }
            }
        }
    }
}

// Sample order for demonstration (replace with actual order fetching)
$sample_order = [
    'id' => 1,
    'dish_name' => 'Pad Thai',
    'price' => 85.00,
    'group_name' => 'Office Lunch Group'
];

$pageTitle = "Upload Payment Slip - Khrua Khun Maem PayTrack";
include __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0">
                <i class="fas fa-receipt me-2"></i>
                Upload Payment Slip
            </h4>
        </div>
        <div class="card-body">
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>
                    <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>
            
            <!-- Order Information -->
            <div class="alert alert-info mb-4">
                <h5 class="alert-heading">
                    <i class="fas fa-info-circle me-2"></i>
                    Order Information
                </h5>
                <p class="mb-1"><strong>Dish:</strong> <?= htmlspecialchars($sample_order['dish_name']) ?></p>
                <p class="mb-1"><strong>Group:</strong> <?= htmlspecialchars($sample_order['group_name']) ?></p>
                <p class="mb-0"><strong>Amount:</strong> ?<?= number_format($sample_order['price'], 2) ?></p>
            </div>
            
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                <input type="hidden" name="order_id" value="<?= $sample_order['id'] ?>">
                
                <!-- Bank Account Selection -->
                <?= renderBankAccountSelector($user_bank_accounts, $thai_banks, $_POST['user_bank_account_id'] ?? null) ?>
                
                <!-- Payment Amount -->
                <div class="mb-3">
                    <label for="amount" class="form-label">
                        <i class="fas fa-money-bill-wave me-2"></i>
                        Payment Amount *
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">?</span>
                        <input type="number" step="0.01" min="0.01" class="form-control" 
                               id="amount" name="amount" required
                               value="<?= htmlspecialchars($_POST['amount'] ?? $sample_order['price']) ?>">
                    </div>
                </div>
                
                <!-- Payment Date -->
                <div class="mb-3">
                    <label for="payment_date" class="form-label">
                        <i class="fas fa-calendar-day me-2"></i>
                        Payment Date *
                    </label>
                    <input type="date" class="form-control" id="payment_date" name="payment_date" 
                           required value="<?= htmlspecialchars($_POST['payment_date'] ?? date('Y-m-d')) ?>">
                </div>
                
                <!-- Payment Slip Upload -->
                <div class="mb-3">
                    <label for="payment_slip" class="form-label">
                        <i class="fas fa-file-upload me-2"></i>
                        Payment Slip (optional)
                    </label>
                    <input type="file" class="form-control" id="payment_slip" name="payment_slip" 
                           accept=".jpg,.jpeg,.png,.pdf">
                    <div class="form-text">
                        <i class="fas fa-info-circle me-1"></i>
                        Upload your payment slip image or PDF. Supported formats: JPG, PNG, PDF (Max 5MB)
                    </div>
                </div>
                
                <!-- Notes -->
                <div class="mb-3">
                    <label for="notes" class="form-label">
                        <i class="fas fa-sticky-note me-2"></i>
                        Additional Notes (optional)
                    </label>
                    <textarea class="form-control" id="notes" name="notes" rows="3" 
                              placeholder="Any additional information about your payment..."><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                </div>
                
                <!-- Submit Button -->
                <div class="d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-upload me-2"></i>
                        Upload Payment
                    </button>
                    <a href="profile.php" class="btn btn-outline-secondary">
                        <i class="fas fa-user-cog me-2"></i>
                        Manage Bank Accounts
                    </a>
                    <a href="javascript:history.back()" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>
                        Back
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.bank-icon-small {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: bold;
    font-size: 0.7rem;
    flex-shrink: 0;
}

.form-check-label {
    cursor: pointer;
    width: 100%;
}

.form-check-input:checked + .form-check-label {
    background-color: #f8f9fa;
    border-radius: 8px;
    padding: 0.5rem;
    margin: -0.5rem;
}

/* File upload styling */
.form-control[type="file"]:focus {
    border-color: #86b7fe;
    box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
}

/* Mobile improvements */
@media (max-width: 576px) {
    .d-flex.gap-2 {
        flex-direction: column;
    }
    
    .d-flex.gap-2 .btn {
        width: 100%;
    }
    
    .bank-icon-small {
        width: 24px;
        height: 24px;
        font-size: 0.6rem;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Form validation
    const form = document.querySelector('.needs-validation');
    
    if (form) {
        form.addEventListener('submit', function(event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    }
    
    // File size validation
    const fileInput = document.getElementById('payment_slip');
    if (fileInput) {
        fileInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file && file.size > 5 * 1024 * 1024) { // 5MB limit
                alert('File size must be less than 5MB');
                this.value = '';
            }
        });
    }
    
    // Auto-set payment amount when order amount changes
    const amountInput = document.getElementById('amount');
    if (amountInput) {
        amountInput.addEventListener('input', function() {
            // You can add logic here to validate the amount against the order total
        });
    }
});
</script>

<?php include __DIR__ . '/../app/views/layouts/footer.php'; ?>