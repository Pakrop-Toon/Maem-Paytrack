<?php
session_start();
require_once __DIR__ . '/../config/database.php';

$userId = $_SESSION['user_id'];

if (empty($_GET['order_id'])) {
    header("Location: pending_orders.php?error=invalid_request");
    exit;
}

$orderId = intval($_GET['order_id']);

// Get payment method from URL parameter
$paymentMethod = isset($_GET['method']) ? $_GET['method'] : 'bank';
if (!in_array($paymentMethod, ['bank', 'cash'])) {
    $paymentMethod = 'bank'; // Default to bank if invalid method
}

// Fetch order info to confirm ownership and unpaid status
$stmt = $pdo->prepare("
    SELECT o.id AS order_id, o.group_menu_item_id, mi.price, mi.dish_name, g.group_name, g.created_by
    FROM group_orders o
    JOIN group_menu_items mi ON o.group_menu_item_id = mi.id
    JOIN group_meals m ON mi.group_id = m.group_id
    JOIN `groups` g ON m.group_id = g.id
    WHERE o.id = ? AND o.user_id = ? AND (o.status IS NULL OR o.status != 'Paid')
");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);


if (!$order) {
    header("Location: pending_orders.php?error=order_not_found");
    exit;
}

// Fetch group owner's default bank account information
$bankAccount = null;
$ownerName = null;
if ($order['created_by']) {
    // Get owner's username
    $ownerStmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
    $ownerStmt->execute([$order['created_by']]);
    $ownerName = $ownerStmt->fetchColumn();

    // Get bank account details
    $bankStmt = $pdo->prepare("
        SELECT bank_name, account_number, account_name 
        FROM user_bank_accounts 
        WHERE user_id = ? AND is_default = 1 
        LIMIT 1
    ");
    $bankStmt->execute([$order['created_by']]);
    $bankAccount = $bankStmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch Thai banks data from database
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
        'Bangkok Bank' => ['short' => 'BBL', 'color' => '#1e4d8b', 'icon' => ''],
        'Kasikorn Bank' => ['short' => 'KBANK', 'color' => '#4e9668', 'icon' => ''],
        'Other' => ['short' => 'OTHER', 'color' => '#6c757d', 'icon' => '']
    ];
}


// Fetch username
$stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
$stmt->execute([$userId]);
$username = $stmt->fetchColumn();
if (!$username) {
    die("User not found.");
}

$errorMsg = '';

// Check if payment record already exists for this user and group_menu_item_id
$checkStmt = $pdo->prepare("SELECT id, slip_filename FROM payments WHERE user_id = ? AND group_menu_item_id = ? LIMIT 1");
$checkStmt->execute([$userId, $order['group_menu_item_id']]);
$existingPayment = $checkStmt->fetch(PDO::FETCH_ASSOC);

// Handle cash payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_method']) && $_POST['payment_method'] === 'cash') {
    $cash_notes = trim($_POST['cash_notes'] ?? '');
    $order_id = (int)$_POST['order_id'];

    if ($order_id === $orderId) {
        try {
            $pdo->beginTransaction();

            // Update order with cash payment info
            $stmt = $pdo->prepare("
                UPDATE group_orders 
                SET payment_method = 'cash', 
                    cash_notes = ?,
                    status = 'pending'
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$cash_notes, $orderId, $userId]);
            $pdo->commit();

            if ($existingPayment) {
                // Update existing payment
                $updateStmt = $pdo->prepare("
                        UPDATE payments 
                        SET amount = ?, payment_method = ?, slip_filename = ?, verified = 0, rejected = 0, uploaded_at = NOW() 
                        WHERE id = ?
                    ");
                $updateStmt->execute([$order['price'], 'cash', $relativePath, $existingPayment['id']]);
            } else {
                // Insert new payment record
                $insertStmt = $pdo->prepare("
                        INSERT INTO payments (user_id, amount, payment_method, group_menu_item_id, uploaded_at, slip_filename, verified, created_at) 
                        VALUES (?, ?, ?, ?, NOW(), NULL, 0, NOW())
                    ");

                $insertStmt->execute([$userId, $order['price'], 'cash', $order['group_menu_item_id']]);
            }

            header("Location: pending_orders.php?cash_success=1");
            exit;
        } catch (PDOException $e) {
            $pdo->rollback();
            $errorMsg = "Failed to record cash payment: " . $e->getMessage();
        }
    } else {
        $errorMsg = "Invalid order ID.";
    }
}

// Handle bank transfer file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['payment_slip'])) {
    $file = $_FILES['payment_slip'];
    if ($file['error'] === UPLOAD_ERR_OK) {
        $tmpName = $file['tmp_name'];
        $filename = basename($file['name']);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png'];

        if (!in_array($ext, $allowedExts)) {
            $errorMsg = 'Invalid file type. Allowed: jpg, jpeg, png';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errorMsg = 'File size exceeds 2MB limit.';
        } else {
            // Create user folder if not exists
            $uploadDir = __DIR__ . "/uploads/images/slip/$username/";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $newFilename = 'slip_' . time() . '.' . $ext;
            $destPath = $uploadDir . $newFilename;

            if (move_uploaded_file($tmpName, $destPath)) {
                // Save relative path for DB
                $relativePath = "uploads/images/slip/$username/$newFilename";

                if ($existingPayment) {
                    // Update existing payment
                    $updateStmt = $pdo->prepare("
                        UPDATE payments 
                        SET amount = ?, payment_method = ?, slip_filename = ?, verified = 0, rejected = 0, uploaded_at = NOW() 
                        WHERE id = ?
                    ");
                    $updateStmt->execute([$order['price'], 'bank_transfer', $relativePath, $existingPayment['id']]);
                } else {
                    // Insert new payment record
                    $insertStmt = $pdo->prepare("
                        INSERT INTO payments (user_id, amount, group_menu_item_id, uploaded_at, slip_filename, verified, created_at) 
                        VALUES (?, ?, ?, NOW(), ?, 0, NOW())
                    ");
                    $insertStmt->execute([$userId, $order['price'], $order['group_menu_item_id'], $relativePath]);
                }

                // Success - redirect or message
                header("Location: pending_orders.php");
                exit;
            } else {
                $errorMsg = 'Failed to move uploaded file.';
            }
        }
    } else {
        $errorMsg = 'File upload error.';
    }
}

$pageTitle = "Pay Order";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
    /* Enhanced Mobile-First Styles */
    .payment-container {
        min-height: 100vh;
        background: #f8f9fa;
        padding: 1rem;
    }

    .payment-card {
        background: white;
        border-radius: 20px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        max-width: 500px;
        margin: 0 auto;
        position: relative;
        border: 1px solid #e9ecef;
    }

    .card-header-custom {
        background: white;
        color: #343a40;
        padding: 2rem 1.5rem 1.5rem;
        text-align: center;
        position: relative;
        border-bottom: 2px solid #f8f9fa;
    }

    .card-header-custom::before {
        display: none;
    }

    .order-title {
        font-size: 1.5rem;
        font-weight: 700;
        margin: 0;
        color: #343a40;
    }

    .order-price {
        font-size: 1.8rem;
        font-weight: 800;
        color: #28a745;
        margin: 0.5rem 0;
    }

    .card-body-custom {
        padding: 2rem 1.5rem;
    }

    .group-info {
        background: #f8f9fa;
        border-radius: 15px;
        padding: 1rem;
        margin-bottom: 1.5rem;
        border-left: 4px solid #28a745;
    }

    .bank-info-card {
        background: #f8f9fa;
        border: 2px solid #dee2e6;
        border-radius: 15px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
        position: relative;
    }

    .bank-info-header {
        display: flex;
        align-items: center;
        margin-bottom: 1rem;
        color: #495057;
        font-weight: 600;
    }

    .bank-info-header i {
        font-size: 1.2rem;
        margin-right: 0.5rem;
    }

    .owner-info {
        background: white;
        border-radius: 10px;
        padding: 1rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    }

    .owner-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: #28a745;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        margin-right: 1rem;
        font-size: 0.9rem;
    }

    .owner-details {
        flex: 1;
    }

    .owner-name {
        font-weight: 600;
        color: #343a40;
        margin: 0;
    }

    .owner-label {
        font-size: 0.85rem;
        color: #6c757d;
        margin: 0;
    }

    .bank-header-row {
        display: flex;
        align-items: center;
        margin-bottom: 1rem;
    }

    .bank-icon {
        width: 45px;
        height: 45px;
        border-radius: 8px;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 0.8rem;
        margin-right: 1rem;
        min-width: 45px;
    }

    .bank-icon-img {
        width: 32px;
        height: 32px;
        object-fit: contain;
        border-radius: 4px;
    }

    .bank-title-info {
        flex: 1;
    }

    .bank-title {
        font-weight: 600;
        margin: 0;
        color: #495057;
    }

    .bank-subtitle {
        font-size: 0.85rem;
        color: #6c757d;
        margin: 0;
    }

    .account-number-container {
        background: white;
        border-radius: 10px;
        padding: 1rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        margin: 0.5rem 0;
    }

    .account-number {
        font-family: 'Courier New', monospace;
        font-weight: 600;
        font-size: 1.1rem;
        color: #333;
        letter-spacing: 1px;
    }

    .copy-btn-enhanced {
        background: #343a40;
        color: white;
        border: none;
        border-radius: 8px;
        padding: 0.5rem 1rem;
        font-size: 0.9rem;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 0.3rem;
    }

    .copy-btn-enhanced:hover {
        background: #495057;
        transform: translateY(-1px);
    }

    .copy-btn-enhanced.copied {
        background: #28a745;
        transform: scale(0.95);
    }

    .warning-card {
        background: #fff3cd;
        border-radius: 15px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
        border-left: 4px solid #ffc107;
        color: #856404;
    }

    .upload-section {
        margin-top: 1.5rem;
    }

    .file-input-container {
        position: relative;
        margin-bottom: 1.5rem;
    }

    .file-input-enhanced {
        width: 100%;
        padding: 1rem;
        border: 2px dashed #dee2e6;
        border-radius: 15px;
        background: #f8f9fa;
        cursor: pointer;
        transition: all 0.3s ease;
        text-align: center;
        color: #6c757d;
        font-weight: 500;
    }

    .file-input-enhanced:hover {
        border-color: #adb5bd;
        background: #e9ecef;
    }

    .file-input-enhanced.dragover {
        border-color: #28a745;
        background: #d4edda;
        color: #155724;
    }

    .file-input-enhanced input[type="file"] {
        position: absolute;
        opacity: 0;
        width: 100%;
        height: 100%;
        cursor: pointer;
    }

    .preview-container-enhanced {
        margin: 1rem 0;
        text-align: center;
    }

    .preview-image-enhanced {
        max-width: 100%;
        max-height: 250px;
        border-radius: 15px;
        box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        object-fit: contain;
        transition: transform 0.2s ease;
    }

    .preview-image-enhanced:hover {
        transform: scale(1.02);
    }

    .preview-image-wrapper {
        position: relative;
        display: inline-block;
    }

    .preview-hint {
        position: absolute;
        bottom: 8px;
        right: 8px;
        background: rgba(0, 0, 0, 0.7);
        color: white;
        padding: 4px 8px;
        border-radius: 8px;
        font-size: 0.75rem;
        display: flex;
        align-items: center;
        gap: 4px;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .preview-image-wrapper:hover .preview-hint {
        opacity: 1;
    }

    /* Image Modal Styles */
    .image-modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.9);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        animation: fadeIn 0.3s ease;
    }

    .modal-content-image {
        position: relative;
        max-width: 95%;
        max-height: 95%;
        display: flex;
        flex-direction: column;
        align-items: center;
    }

    .close-btn {
        position: absolute;
        top: -40px;
        right: 0;
        color: white;
        font-size: 2rem;
        font-weight: bold;
        cursor: pointer;
        z-index: 10000;
        background: rgba(0, 0, 0, 0.5);
        border-radius: 50%;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: background 0.3s ease;
    }

    .close-btn:hover {
        background: rgba(255, 255, 255, 0.2);
    }

    .enlarged-image {
        max-width: 100%;
        max-height: 85vh;
        object-fit: contain;
        border-radius: 8px;
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.5);
    }

    .modal-footer {
        margin-top: 1rem;
        text-align: center;
    }

    .modal-hint {
        color: rgba(255, 255, 255, 0.8);
        font-size: 0.9rem;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
        }

        to {
            opacity: 1;
        }
    }

    .submit-btn-enhanced {
        background: #28a745;
        border: none;
        color: white;
        padding: 1rem 2rem;
        border-radius: 15px;
        font-size: 1.1rem;
        font-weight: 600;
        width: 100%;
        margin-bottom: 1rem;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
    }

    .submit-btn-enhanced:hover {
        background: #218838;
        transform: translateY(-2px);
        box-shadow: 0 8px 16px rgba(40, 167, 69, 0.3);
    }

    .cancel-btn-enhanced {
        background: transparent;
        border: 2px solid #ddd;
        color: #666;
        padding: 1rem 2rem;
        border-radius: 15px;
        font-size: 1rem;
        font-weight: 500;
        width: 100%;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-block;
        text-align: center;
    }

    .cancel-btn-enhanced:hover {
        border-color: #999;
        color: #333;
        text-decoration: none;
    }

    .alert-enhanced {
        border-radius: 15px;
        padding: 1rem 1.5rem;
        margin-bottom: 1.5rem;
        border: none;
        font-weight: 500;
    }

    .alert-danger-enhanced {
        background: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    /* Mobile Optimizations */
    @media (max-width: 768px) {
        .payment-container {
            padding: 0.5rem;
        }

        .payment-card {
            border-radius: 15px;
            margin: 0.5rem auto;
        }

        .card-header-custom {
            padding: 1.5rem 1rem 1rem;
        }

        .order-title {
            font-size: 1.3rem;
        }

        .order-price {
            font-size: 1.6rem;
        }

        .card-body-custom {
            padding: 1.5rem 1rem;
        }

        .account-number-container {
            flex-direction: column;
            gap: 0.8rem;
            align-items: stretch;
        }

        .copy-btn-enhanced {
            width: 100%;
            justify-content: center;
        }

        .bank-info-card,
        .group-info,
        .warning-card {
            padding: 1rem;
        }

        .owner-info {
            padding: 0.8rem;
        }

        .owner-avatar {
            width: 35px;
            height: 35px;
            font-size: 0.8rem;
            margin-right: 0.8rem;
        }

        .bank-icon {
            width: 40px;
            height: 40px;
            font-size: 0.7rem;
            margin-right: 0.8rem;
        }

        .bank-icon-img {
            width: 28px;
            height: 28px;
        }

        .bank-header-row {
            margin-bottom: 0.8rem;
        }

        .preview-hint {
            font-size: 0.7rem;
            padding: 3px 6px;
        }

        .close-btn {
            width: 35px;
            height: 35px;
            font-size: 1.5rem;
            top: -35px;
        }

        .modal-content-image {
            max-width: 98%;
            max-height: 98%;
        }
    }

    @media (max-width: 480px) {
        .order-title {
            font-size: 1.1rem;
        }

        .order-price {
            font-size: 1.4rem;
        }

        .account-number {
            font-size: 1rem;
        }
    }

    /* Loading and Success States */
    .loading {
        opacity: 0.7;
        pointer-events: none;
    }

    .success-animation {
        animation: successPulse 0.6s ease-in-out;
    }

    @keyframes successPulse {
        0% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.05);
        }

        100% {
            transform: scale(1);
        }
    }

    /* Cash Payment Styles */
    .cash-payment-section .alert {
        border-left: 4px solid #17a2b8;
    }

    .owner-contact-card {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        border: 1px solid #dee2e6;
        border-radius: 12px;
        padding: 1rem;
    }

    .owner-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: bold;
        font-size: 1.2rem;
    }

    #cashPaymentForm .form-check-label {
        font-size: 0.95rem;
        line-height: 1.4;
    }

    #cashPaymentForm .btn {
        padding: 0.75rem 1.5rem;
        font-weight: 600;
    }

    @media (max-width: 576px) {
        .cash-payment-section .d-flex {
            flex-direction: column;
            gap: 0.75rem;
        }

        .cash-payment-section .btn {
            width: 100%;
        }
    }
</style>

<body>
    <div class="payment-container">
        <div class="payment-card">
            <div class="payment-card">
                <!-- Header Section -->
                <div class="card-header-custom">
                    <!-- Back Button -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <a href="payment_method.php?order_id=<?= urlencode($orderId) ?>" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-arrow-left me-1"></i>Change Payment Method
                        </a>
                        <span class="badge bg-<?= $paymentMethod === 'bank' ? 'primary' : 'success' ?> fs-6">
                            <i class="fas fa-<?= $paymentMethod === 'bank' ? 'university' : 'money-bill-wave' ?> me-1"></i>
                            <?= ucfirst($paymentMethod) ?> Payment
                        </span>
                    </div>
                    <h1 class="order-title"><?= htmlspecialchars($order['dish_name']) ?></h1>
                    <div class="order-price"><?= number_format($order['price'], 2) ?> ฿</div>
                </div>

                <!-- Body Section -->
                <div class="card-body-custom">
                    <!-- Group Information -->
                    <div class="group-info">
                        <strong><i class="bi bi-people-fill me-2"></i>Group:</strong>
                        <span class="text-primary fw-semibold"><?= htmlspecialchars($order['group_name']) ?></span>
                    </div>

                    <!-- Payment Method Specific Content -->
                    <?php if ($paymentMethod === 'bank'): ?>
                        <!-- Bank Account Information -->
                        <?php if ($bankAccount): ?>
                            <div class="bank-info-card">
                                <!-- Owner Information -->
                                <?php if ($ownerName): ?>
                                    <div class="owner-info">
                                        <div class="owner-avatar">
                                            <?= strtoupper(substr($ownerName, 0, 2)) ?>
                                        </div>
                                        <div class="owner-details">
                                            <div class="owner-name"><?= htmlspecialchars($ownerName) ?></div>
                                            <div class="owner-label">Group Owner</div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Bank Header with Icon -->
                                <div class="bank-header-row">
                                    <div class="bank-icon" style="background-color: <?= $thai_banks[$bankAccount['bank_name']]['color'] ?? '#6c757d' ?>">
                                        <?php if (!empty($thai_banks[$bankAccount['bank_name']]['icon'])): ?>
                                            <img src="<?= htmlspecialchars($thai_banks[$bankAccount['bank_name']]['icon']) ?>"
                                                alt="<?= htmlspecialchars($bankAccount['bank_name']) ?>"
                                                class="bank-icon-img">
                                        <?php else: ?>
                                            <?= $thai_banks[$bankAccount['bank_name']]['short'] ?? 'BANK' ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bank-title-info">
                                        <div class="bank-title">Payment Information</div>
                                        <div class="bank-subtitle"><?= htmlspecialchars($bankAccount['bank_name']) ?></div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <strong>Account Number:</strong>
                                    <div class="account-number-container">
                                        <span class="account-number"><?= htmlspecialchars($bankAccount['account_number']) ?></span>
                                        <button type="button" class="copy-btn-enhanced" onclick="copyToClipboard('<?= htmlspecialchars($bankAccount['account_number']) ?>')" title="Copy account number">
                                            <i class="bi bi-clipboard"></i>
                                            <span>Copy</span>
                                        </button>
                                    </div>
                                </div>
                                <?php if (!empty($bankAccount['account_name'])): ?>
                                    <div class="mb-0">
                                        <strong>Account Name:</strong>
                                        <span class="text-dark"><?= htmlspecialchars($bankAccount['account_name']) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="warning-card">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-exclamation-triangle me-2"></i>
                                    <div>
                                        <strong>Note:</strong> Group owner hasn't set up a default bank account yet.
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($paymentMethod === 'cash'): ?>
                        <!-- Cash Payment Section -->
                        <div class="cash-payment-section">
                            <div class="alert alert-info">
                                <h5><i class="fas fa-money-bill-wave me-2"></i>Cash Payment Instructions</h5>
                                <ol class="mb-0">
                                    <li>Meet with <strong><?= htmlspecialchars($ownerName ?: 'the group owner') ?></strong> in person</li>
                                    <li>Pay <strong><?= number_format($order['price'], 2) ?> ฿</strong> in cash</li>
                                    <li>Record the payment details below</li>
                                    <li>Wait for the group owner to confirm your payment</li>
                                </ol>
                            </div>

                            <?php if ($ownerName): ?>
                                <div class="owner-contact-card mb-4">
                                    <div class="d-flex align-items-center">
                                        <div class="owner-avatar me-3">
                                            <?= strtoupper(substr($ownerName, 0, 2)) ?>
                                        </div>
                                        <div>
                                            <h6 class="mb-1"><?= htmlspecialchars($ownerName) ?></h6>
                                            <small class="text-muted">Group Owner - Contact for cash payment</small>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                    <?php endif; // End payment method condition 
                    ?>

                    <?php if ($paymentMethod === 'bank'): ?>
                        <!-- Instructions -->
                        <div class="text-muted small mb-4 text-center">
                            <i class="bi bi-info-circle me-1"></i>
                            Upload your transfer slip for admin verification. Max size 2MB.
                        </div>
                    <?php endif; ?>

                    <!-- Error Message -->
                    <?php if ($errorMsg): ?>
                        <div class="alert-enhanced alert-danger-enhanced" role="alert">
                            <i class="bi bi-exclamation-circle me-2"></i>
                            <?= htmlspecialchars($errorMsg) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Upload Form -->
                    <?php if ($paymentMethod === 'bank'): ?>
                        <form method="post" enctype="multipart/form-data" class="needs-validation" novalidate id="paymentForm">
                            <div class="upload-section">
                                <div class="file-input-container">
                                    <div class="file-input-enhanced" id="fileDropZone">
                                        <input type="file" name="payment_slip" id="payment_slip" accept=".jpg,.jpeg,.png,.pdf" required>
                                        <div id="fileInputContent">
                                            <i class="bi bi-cloud-upload" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                                            <div>Click to browse or drag & drop</div>
                                            <small class="text-muted">JPG, JPEG, PNG, PDF (Max 2MB)</small>
                                        </div>
                                    </div>
                                    <div class="invalid-feedback">
                                        Please select a valid payment slip file.
                                    </div>
                                </div>

                                <!-- Preview -->
                                <div id="previewContainer" class="preview-container-enhanced" style="display:none;">
                                    <div class="mb-2 fw-semibold text-muted">Preview:</div>
                                    <div class="preview-image-wrapper">
                                        <img id="previewImage" src="#" alt="Slip Preview" class="preview-image-enhanced" onclick="enlargeImage()" style="cursor: pointer;" title="Click to enlarge">
                                        <div class="preview-hint">
                                            <i class="bi bi-zoom-in"></i>
                                            <span>Click to enlarge</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Submit Button -->
                                <button type="submit" class="submit-btn-enhanced" id="submitBtn">
                                    <i class="bi bi-upload"></i>
                                    <span>Submit Payment Slip</span>
                                </button>

                                <!-- Cancel Button -->
                                <a href="pending_orders.php" class="cancel-btn-enhanced">
                                    <i class="bi bi-arrow-left me-2"></i>Back to Orders
                                </a>
                            </div>
                        </form>

                    <?php elseif ($paymentMethod === 'cash'): ?>
                        <!-- Cash Payment Form -->
                        <form method="post" class="needs-validation" novalidate id="cashPaymentForm">
                            <input type="hidden" name="payment_method" value="cash">
                            <input type="hidden" name="order_id" value="<?= $orderId ?>">

                            <div class="mb-4">
                                <label for="cash_notes" class="form-label">Payment Notes (Optional)</label>
                                <textarea class="form-control" id="cash_notes" name="cash_notes" rows="3"
                                    placeholder="Add any notes about the cash payment (time, location, etc.)"></textarea>
                            </div>
                            <div class="d-flex gap-3">
                                <button type="submit" class="btn btn-success flex-fill">
                                    <i class="fas fa-money-bill-wave me-2"></i>Record Cash Payment
                                </button>
                                <a href="pending_orders.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Orders
                                </a>
                            </div>
                        </form>

                    <?php endif; // End payment method forms 
                    ?>
                </div>
            </div>
        </div>

        <!-- Image Enlargement Modal -->
        <div id="imageModal" class="image-modal" onclick="closeModal()" style="display: none;">
            <div class="modal-content-image">
                <span class="close-btn" onclick="closeModal()">&times;</span>
                <img id="enlargedImage" src="#" alt="Enlarged Preview" class="enlarged-image">
                <div class="modal-footer">
                    <span class="modal-hint">Click anywhere to close</span>
                </div>
            </div>
        </div>

        <script>
            (() => {
                'use strict'
                const form = document.getElementById('paymentForm')
                const fileInput = document.getElementById('payment_slip')
                const previewContainer = document.getElementById('previewContainer')
                const previewImage = document.getElementById('previewImage')
                const fileDropZone = document.getElementById('fileDropZone')
                const fileInputContent = document.getElementById('fileInputContent')
                const submitBtn = document.getElementById('submitBtn')

                // Drag and drop functionality
                let dragCounter = 0

                fileDropZone.addEventListener('dragenter', (e) => {
                    e.preventDefault()
                    dragCounter++
                    fileDropZone.classList.add('dragover')
                })

                fileDropZone.addEventListener('dragleave', (e) => {
                    e.preventDefault()
                    dragCounter--
                    if (dragCounter === 0) {
                        fileDropZone.classList.remove('dragover')
                    }
                })

                fileDropZone.addEventListener('dragover', (e) => {
                    e.preventDefault()
                })

                fileDropZone.addEventListener('drop', (e) => {
                    e.preventDefault()
                    dragCounter = 0
                    fileDropZone.classList.remove('dragover')

                    const files = e.dataTransfer.files
                    if (files.length > 0) {
                        fileInput.files = files
                        handleFileSelection(files[0])
                    }
                })

                // File selection handling
                fileInput.addEventListener('change', function() {
                    const file = this.files[0]
                    handleFileSelection(file)
                })

                function handleFileSelection(file) {
                    if (!file) {
                        resetFileInput()
                        return
                    }

                    // Check file size
                    if (file.size > 2 * 1024 * 1024) {
                        showAlert('File size exceeds 2MB limit.', 'error')
                        fileInput.value = ''
                        resetFileInput()
                        return
                    }

                    // Check file type
                    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf']
                    if (!allowedTypes.includes(file.type)) {
                        showAlert('Invalid file type. Please select JPG, JPEG, PNG, or PDF.', 'error')
                        fileInput.value = ''
                        resetFileInput()
                        return
                    }

                    // Update UI
                    updateFileInputDisplay(file)

                    // Show preview for images
                    if (file.type.startsWith('image/')) {
                        const reader = new FileReader()
                        reader.onload = e => {
                            previewImage.src = e.target.result
                            previewContainer.style.display = 'block'
                            previewContainer.scrollIntoView({
                                behavior: 'smooth',
                                block: 'nearest'
                            })
                        }
                        reader.readAsDataURL(file)
                    } else {
                        previewContainer.style.display = 'none'
                    }
                }

                function updateFileInputDisplay(file) {
                    const fileSize = (file.size / 1024 / 1024).toFixed(2)
                    fileInputContent.innerHTML = `
                    <i class="bi bi-file-earmark-check" style="font-size: 2rem; margin-bottom: 0.5rem; color: #28a745;"></i>
                    <div class="fw-semibold">${file.name}</div>
                    <small class="text-muted">${fileSize} MB</small>
                `
                    fileDropZone.style.borderColor = '#28a745'
                    fileDropZone.style.background = '#d4edda'
                }

                function resetFileInput() {
                    fileInputContent.innerHTML = `
                    <i class="bi bi-cloud-upload" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                    <div>Click to browse or drag & drop</div>
                    <small class="text-muted">JPG, JPEG, PNG, PDF (Max 2MB)</small>
                `
                    fileDropZone.style.borderColor = '#dee2e6'
                    fileDropZone.style.background = '#f8f9fa'
                    previewContainer.style.display = 'none'
                }

                function showAlert(message, type) {
                    // Remove existing alerts
                    const existingAlerts = document.querySelectorAll('.alert-enhanced')
                    existingAlerts.forEach(alert => alert.remove())

                    // Create new alert
                    const alertDiv = document.createElement('div')
                    alertDiv.className = `alert-enhanced ${type === 'error' ? 'alert-danger-enhanced' : 'alert-success-enhanced'}`
                    alertDiv.innerHTML = `
                    <i class="bi bi-${type === 'error' ? 'exclamation-circle' : 'check-circle'} me-2"></i>
                    ${message}
                `

                    // Insert before form
                    form.parentNode.insertBefore(alertDiv, form)

                    // Auto remove after 5 seconds
                    setTimeout(() => {
                        alertDiv.remove()
                    }, 5000)
                }

                // Form submission handling
                form.addEventListener('submit', function(event) {
                    event.preventDefault()

                    if (!form.checkValidity()) {
                        event.stopPropagation()
                        form.classList.add('was-validated')
                        return
                    }

                    // Add loading state
                    submitBtn.classList.add('loading')
                    submitBtn.innerHTML = `
                    <div class="spinner-border spinner-border-sm me-2" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    Uploading...
                `

                    // Submit form
                    form.submit()
                })
            })()

            // Enhanced copy function
            function copyToClipboard(text) {
                const button = event.target.closest('button')
                const originalContent = button.innerHTML

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(() => {
                        showCopySuccess(button, originalContent)
                    }).catch(err => {
                        showCopyFallback(text, button, originalContent)
                    })
                } else {
                    showCopyFallback(text, button, originalContent)
                }
            }

            function showCopySuccess(button, originalContent) {
                button.innerHTML = '<i class="bi bi-check"></i><span>Copied!</span>'
                button.classList.add('copied')

                setTimeout(() => {
                    button.innerHTML = originalContent
                    button.classList.remove('copied')
                }, 2000)
            }

            function showCopyFallback(text, button, originalContent) {
                const textArea = document.createElement('textarea')
                textArea.value = text
                textArea.style.position = 'fixed'
                textArea.style.opacity = '0'
                document.body.appendChild(textArea)
                textArea.focus()
                textArea.select()

                try {
                    document.execCommand('copy')
                    showCopySuccess(button, originalContent)
                } catch (err) {
                    button.innerHTML = '<i class="bi bi-x"></i><span>Failed</span>'
                    setTimeout(() => {
                        button.innerHTML = originalContent
                    }, 2000)
                }

                document.body.removeChild(textArea)
            }

            // Smooth scrolling for mobile
            function smoothScrollToTop() {
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                })
            }

            // Image enlargement functions
            function enlargeImage() {
                const previewImage = document.getElementById('previewImage')
                const enlargedImage = document.getElementById('enlargedImage')
                const modal = document.getElementById('imageModal')

                if (previewImage.src && previewImage.src !== '#') {
                    enlargedImage.src = previewImage.src
                    modal.style.display = 'flex'
                    document.body.style.overflow = 'hidden' // Prevent background scrolling
                }
            }

            function closeModal() {
                const modal = document.getElementById('imageModal')
                modal.style.display = 'none'
                document.body.style.overflow = '' // Restore scrolling
            }

            // Close modal on Escape key
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeModal()
                }
            })

            // Auto-focus on file input for better UX
            document.addEventListener('DOMContentLoaded', function() {
                // Add some entrance animation
                const card = document.querySelector('.payment-card')
                card.style.opacity = '0'
                card.style.transform = 'translateY(20px)'

                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease'
                    card.style.opacity = '1'
                    card.style.transform = 'translateY(0)'
                }, 100)
            })
        </script>
        </script>
</body>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>

</html>