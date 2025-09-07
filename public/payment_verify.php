<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$msg = '';

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $bulkAction = $_POST['bulk_action'];
    $paymentIds = $_POST['payment_ids'] ?? [];
    
    if (!empty($paymentIds) && in_array($bulkAction, ['verify_all', 'reject_all'])) {
        try {
            $pdo->beginTransaction();
            
            $processedCount = 0;
            foreach ($paymentIds as $paymentId) {
                $paymentId = (int)$paymentId;
                
                if ($bulkAction === 'verify_all') {
                    $verified = 1;
                    $reject = 0;
                    $updateSlip = false;
                } else { // reject_all
                    $verified = 0;
                    $reject = 1;
                    $updateSlip = true;
                }

                if ($updateSlip) {
                    // Delete slip and update payments table with slip_filename = NULL
                    $stmt = $pdo->prepare("SELECT p.slip_filename FROM payments p WHERE p.id = ?");
                    $stmt->execute([$paymentId]);
                    $data = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($data && $data['slip_filename']) {
                        $filePath = __DIR__ . '/' . $data['slip_filename'];
                        if (file_exists($filePath)) {
                            unlink($filePath);
                        }
                    }

                    $stmt = $pdo->prepare("UPDATE payments SET verified = ?, rejected = ?, slip_filename = NULL, uploaded_at = NULL WHERE id = ?");
                    $stmt->execute([$verified, $reject, $paymentId]);
                } else {
                    // Update verified/rejected status, keep slip_filename
                    $stmt = $pdo->prepare("UPDATE payments SET verified = ?, rejected = ? WHERE id = ?");
                    $stmt->execute([$verified, $reject, $paymentId]);

                    // Update related group_orders to status = 'Paid'
                    $stmt = $pdo->prepare("SELECT group_menu_item_id, user_id FROM payments WHERE id = ?");
                    $stmt->execute([$paymentId]);
                    $paymentInfo = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($paymentInfo) {
                        $updateOrdersStmt = $pdo->prepare("
                            UPDATE group_orders 
                            SET status = 'Paid' 
                            WHERE user_id = ? AND group_menu_item_id = ? AND (status IS NULL OR status != 'Paid')
                        ");
                        $updateOrdersStmt->execute([$paymentInfo['user_id'], $paymentInfo['group_menu_item_id']]);
                    }
                }
                $processedCount++;
            }
            
            $pdo->commit();
            $action = ($bulkAction === 'verify_all') ? 'verified' : 'rejected';
            $msg = "Successfully {$action} {$processedCount} payment(s).";
            
        } catch (Exception $e) {
            $pdo->rollback();
            $msg = "Error processing bulk action: " . $e->getMessage();
        }
    }
}

// Handle individual payment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_id'], $_POST['action'])) {
    $paymentId = (int)$_POST['payment_id'];
    $action = $_POST['action'];

    if (in_array($action, ['verify', 'reject'])) {
        if ($action === 'verify') {
            $verified = 1;
            $reject = 0;
            $updateSlip = false;
        } else { // reject
            $verified = 0;
            $reject = 1;
            $updateSlip = true;
        }

        if ($updateSlip) {
            // Existing code to delete slip and update payments table with slip_filename = NULL
            $stmt = $pdo->prepare("SELECT p.slip_filename, u.username FROM payments p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
            $stmt->execute([$paymentId]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($data && $data['slip_filename']) {
                $filePath = __DIR__ . '/' . $data['slip_filename'];
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            $stmt = $pdo->prepare("UPDATE payments SET verified = ?, rejected = ?, slip_filename = NULL, uploaded_at = NULL WHERE id = ?");
            $stmt->execute([$verified, $reject, $paymentId]);
        } else {
            // Update verified/rejected status, keep slip_filename
            $stmt = $pdo->prepare("UPDATE payments SET verified = ?, rejected = ? WHERE id = ?");
            $stmt->execute([$verified, $reject, $paymentId]);

            // ADD THIS: Update related group_orders to status = 'Paid'
            // First, get group_menu_item_id from payments to find related orders
            $stmt = $pdo->prepare("SELECT group_menu_item_id, user_id FROM payments WHERE id = ?");
            $stmt->execute([$paymentId]);
            $paymentInfo = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($paymentInfo) {
                // Update orders for that user and group_menu_item_id that are unpaid
                $updateOrdersStmt = $pdo->prepare("
                UPDATE group_orders 
                SET status = 'Paid' 
                WHERE user_id = ? AND group_menu_item_id = ? AND (status IS NULL OR status != 'Paid')
            ");
                $updateOrdersStmt->execute([$paymentInfo['user_id'], $paymentInfo['group_menu_item_id']]);
            }
        }

        $msg = ($verified) ? "Payment verified successfully." : "Payment rejected.";
    }
}

// Get groups owned by user
$ownerGroupsStmt = $pdo->prepare("
    SELECT g.id, g.group_name
    FROM `groups` g
    JOIN group_members gm ON gm.group_id = g.id
    WHERE gm.user_id = ? AND gm.role = 'owner'
    ORDER BY g.group_name
");
$ownerGroupsStmt->execute([$user_id]);
$ownerGroups = $ownerGroupsStmt->fetchAll(PDO::FETCH_ASSOC);

$selectedGroup = isset($_GET['group_id']) ? (int)$_GET['group_id'] : null;
$selectedMeal  = isset($_GET['meal_id']) ? (int)$_GET['meal_id'] : null;

$meals = [];
if ($selectedGroup) {
    $mealsStmt = $pdo->prepare("
        SELECT id, meal_datetime
        FROM group_meals
        WHERE group_id = ?
        ORDER BY meal_datetime DESC
    ");
    $mealsStmt->execute([$selectedGroup]);
    $meals = $mealsStmt->fetchAll(PDO::FETCH_ASSOC);
}

$limit = 10;
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

if (!$ownerGroups) {
    $noGroupsMessage = "You are not an owner of any groups.";
    $payments = [];
    $totalPayments = 0;
} else {
    $groupIds = array_column($ownerGroups, 'id');
    $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
    $conditions = [
        "g.id IN ($placeholders)",
        "(p.verified IS NULL OR p.verified = 0)",
        "(p.rejected IS NULL OR p.rejected = 0)"
    ];
    $params = $groupIds;

    if ($selectedGroup) {
        $conditions[] = "g.id = ?";
        $params[] = $selectedGroup;
    }
    if ($selectedMeal) {
        $conditions[] = "m.id = ?";
        $params[] = $selectedMeal;
    }

    $whereSQL = implode(' AND ', $conditions);

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM payments p
        JOIN group_menu_items mi ON p.group_menu_item_id = mi.id
        JOIN group_meals m ON mi.group_meal_id = m.id
        JOIN `groups` g ON m.group_id = g.id
        JOIN users u ON p.user_id = u.id
        WHERE $whereSQL
    ");
    $countStmt->execute($params);
    $totalPayments = $countStmt->fetchColumn();    

    $paymentsStmt = $pdo->prepare("
        SELECT DISTINCT p.id AS payment_id, p.user_id, p.amount, p.slip_filename, p.uploaded_at, p.verified,
            p.payment_method,
            g.group_name, m.meal_datetime,
            u.username, u.email,
            go.cash_notes
        FROM payments p
        JOIN group_menu_items mi ON p.group_menu_item_id = mi.id
        JOIN group_meals m ON mi.group_meal_id = m.id
        JOIN `groups` g ON m.group_id = g.id
        JOIN users u ON p.user_id = u.id
        LEFT JOIN group_orders go ON (go.user_id = p.user_id AND go.group_menu_item_id = p.group_menu_item_id)
        WHERE $whereSQL
        ORDER BY p.uploaded_at DESC
        LIMIT $limit OFFSET $offset
    ");
    $paymentsStmt->execute($params);
    $payments = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = "Verify Payment Slips";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
    .slip-thumb {
        transition: transform 0.2s ease-in-out;
    }

    .slip-thumb:hover {
        transform: scale(1.03);
    }

    /* Payment method badge styling */
    .payment-method-badge {
        font-size: 0.9rem;
        padding: 0.4rem 0.8rem;
        border-radius: 20px;
    }

    /* Cash payment placeholder styling */
    .cash-payment-placeholder {
        background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
        border: 2px dashed #ffc107;
        border-radius: 12px;
        transition: all 0.3s ease;
    }

    .cash-payment-placeholder:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(255, 193, 7, 0.3);
    }

    /* Cash notes styling */
    .cash-notes {
        background: #f8f9fa;
        border-left: 4px solid #ffc107;
        font-size: 0.9rem;
        line-height: 1.4;
    }

    /* Emphasized amount styling */
    .amount-highlight {
        font-size: 1.25rem;
        font-weight: 700;
        color: #198754;
        background: linear-gradient(135deg, #d1f2d1 0%, #e8f5e8 100%);
        padding: 0.5rem 1rem;
        border-radius: 8px;
        border-left: 4px solid #198754;
        text-align: center;
        margin: 0.5rem 0;
        box-shadow: 0 2px 4px rgba(25, 135, 84, 0.1);
    }

    /* Bulk action buttons */
    .bulk-actions {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        border: 1px solid #dee2e6;
        border-radius: 12px;
        padding: 1rem;
        margin-bottom: 1.5rem;
    }

    .bulk-btn {
        padding: 0.6rem 1.5rem;
        font-weight: 600;
        border-radius: 8px;
        border: none;
        transition: all 0.3s ease;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-size: 0.9rem;
    }

    .bulk-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }

    .bulk-verify {
        background: linear-gradient(135deg, #198754 0%, #20c997 100%);
        color: white;
    }

    .bulk-reject {
        background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
        color: white;
    }

    @media (max-width: 576px) {
        .slip-thumb {
            max-height: 220px;
        }
        
        .payment-method-badge {
            font-size: 0.8rem;
            padding: 0.3rem 0.6rem;
        }
        
        .cash-payment-placeholder {
            padding: 2rem 1rem !important;
        }
        
        .cash-payment-placeholder .fa-3x {
            font-size: 2rem !important;
        }

        .amount-highlight {
            font-size: 1.1rem;
            padding: 0.4rem 0.8rem;
        }

        .bulk-actions {
            padding: 0.75rem;
        }

        .bulk-actions .d-flex {
            flex-direction: column;
            gap: 1rem;
        }

        .bulk-actions .d-flex.gap-3 {
            flex-direction: row;
            gap: 0.5rem;
        }

        .bulk-btn {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
            flex: 1;
        }
    }
</style>

<div class="container py-4">
    <h2 class="mb-4 text-center fw-bold">Verify Payment Slips</h2>

    <?php if (!empty($ownerGroups)): ?>
        <?php
        // Keep original selected values so we can reset in Cancel
        $originalGroup = $selectedGroup;
        $originalMeal  = $selectedMeal;
        ?>
        <form method="get" class="row g-3 mb-4" id="filterForm">
            <div class="col-md-5">
                <label class="fw-semibold">Filter By Group</label>
                <select name="group_id" id="groupSelect" class="form-select">
                    <option value="">All Groups</option>
                    <?php foreach ($ownerGroups as $group): ?>
                        <option value="<?= $group['id'] ?>" <?= ($selectedGroup == $group['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($group['group_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label class="fw-semibold">Filter by Meal</label>
                <select name="meal_id" id="mealSelect" class="form-select" <?= !$selectedGroup ? 'disabled' : '' ?>>
                    <option value="">All Meals</option>
                    <?php foreach ($meals as $meal): ?>
                        <option value="<?= $meal['id'] ?>" <?= ($selectedMeal == $meal['id']) ? 'selected' : '' ?>>
                            <?= date('Y-m-d H:i', strtotime($meal['meal_datetime'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary w-50">Apply</button>
            </div>
        </form>
    <?php endif; ?>


    <?php if (!empty($msg)): ?>
        <div class="alert <?= (stripos($msg, 'rejected') !== false) ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($noGroupsMessage)): ?>
        <div class="alert alert-warning text-center fs-5 py-4"><?= htmlspecialchars($noGroupsMessage) ?></div>
    <?php elseif (!$payments): ?>
        <div class="alert alert-info text-center py-4">No pending payment slips to verify.</div>
    <?php else: ?>
        <!-- Bulk Action Buttons -->
        <div class="bulk-actions">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h6 class="mb-1 fw-bold text-muted">Bulk Actions</h6>
                    <small class="text-muted">Apply actions to all visible payment slips</small>
                </div>
                <div class="d-flex gap-3">
                    <form method="post" class="d-inline" onsubmit="return confirm('Are you sure you want to verify ALL visible payment slips?')">
                        <input type="hidden" name="bulk_action" value="verify_all">
                        <?php foreach ($payments as $p): ?>
                            <input type="hidden" name="payment_ids[]" value="<?= $p['payment_id'] ?>">
                        <?php endforeach; ?>
                        <button type="submit" class="bulk-btn bulk-verify">
                            <i class="fas fa-check-double me-2"></i>Verify All (<?= count($payments) ?>)
                        </button>
                    </form>
                    <form method="post" class="d-inline" onsubmit="return confirm('Are you sure you want to reject ALL visible payment slips?')">
                        <input type="hidden" name="bulk_action" value="reject_all">
                        <?php foreach ($payments as $p): ?>
                            <input type="hidden" name="payment_ids[]" value="<?= $p['payment_id'] ?>">
                        <?php endforeach; ?>
                        <button type="submit" class="bulk-btn bulk-reject">
                            <i class="fas fa-times-circle me-2"></i>Reject All (<?= count($payments) ?>)
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <?php foreach ($payments as $p): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-light">
                            <h5 class="mb-1"><?= htmlspecialchars($p['group_name']) ?></h5>
                            <small>Meal: <?= date('Y-m-d H:i', strtotime($p['meal_datetime'])) ?></small>
                        </div>
                        <div class="card-body d-flex flex-column">
                            <p><strong>User:</strong> <?= htmlspecialchars($p['username']) ?><br><small><?= htmlspecialchars($p['email']) ?></small></p>
                            
                            <!-- Emphasized Amount Display -->
                            <div class="amount-highlight">
                                <i class="fas fa-coins me-2"></i><?= number_format($p['amount'], 2) ?> ฿
                            </div>
                            
                            <!-- Payment Method Badge -->
                            <div class="mb-2">
                                <strong>Payment Method:</strong>
                                <?php 
                                $paymentMethod = $p['payment_method'] ?? 'bank_transfer'; // Default to bank_transfer for older records
                                if ($paymentMethod === 'cash'): ?>
                                    <span class="badge bg-warning text-dark ms-1 payment-method-badge">
                                        <i class="fas fa-money-bill-wave me-1"></i>Cash Payment
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-primary ms-1 payment-method-badge">
                                        <i class="fas fa-university me-1"></i>Bank Transfer
                                    </span>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Cash Notes (if available) -->
                            <?php if ($paymentMethod === 'cash' && !empty($p['cash_notes'])): ?>
                                <div class="mb-2">
                                    <strong>Payment Notes:</strong>
                                    <div class="cash-notes p-2 rounded mt-1">
                                        <?= nl2br(htmlspecialchars($p['cash_notes'])) ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <p><strong>Uploaded At:</strong> <?= date('Y-m-d H:i', strtotime($p['uploaded_at'])) ?></p>
                            
                            <?php if ($paymentMethod === 'bank_transfer' && $p['slip_filename']): ?>
                                <div class="mb-3 text-center" style="background: #f8f9fa; border: 1px solid #ddd; border-radius: 8px;">
                                    <img src="<?= htmlspecialchars($p['slip_filename']) ?>" class="img-fluid slip-thumb" style="max-height: 300px; object-fit: contain; cursor: zoom-in;"
                                        data-bs-toggle="modal" data-bs-target="#slipModal" data-img="<?= htmlspecialchars($p['slip_filename']) ?>">
                                </div>
                            <?php elseif ($paymentMethod === 'cash'): ?>
                                <div class="mb-3 text-center p-4 cash-payment-placeholder">
                                    <i class="fas fa-money-bill-wave fa-3x text-warning mb-2"></i>
                                    <div class="text-muted fw-medium">Cash Payment - No slip required</div>
                                </div>
                            <?php endif; ?>
                            <form method="post" class="mt-auto d-flex gap-2">
                                <input type="hidden" name="payment_id" value="<?= $p['payment_id'] ?>">
                                <button type="submit" name="action" value="verify" class="btn btn-success flex-fill"><i class="bi bi-check-circle me-1"></i>Verify</button>
                                <button type="submit" name="action" value="reject" class="btn btn-danger flex-fill"><i class="bi bi-x-circle me-1"></i>Reject</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPayments > $limit):
            $totalPages = ceil($totalPayments / $limit);
        ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php for ($i = 1; $i <= $totalPages; $i++):
                        $query = $_GET;
                        $query['page'] = $i; ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query($query) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Slip Modal -->
<div class="modal fade" id="slipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content bg-transparent border-0 position-relative">
            <button type="button" class="btn position-absolute top-0 end-0 m-3 p-0 bg-transparent border-0" data-bs-dismiss="modal">
                <img src="assets/images/icons/cross.png" style="width: 32px; height: 32px;">
            </button>
            <img id="slipModalImage" class="img-fluid rounded shadow">
        </div>
    </div>
</div>

<script>
    document.querySelectorAll('.slip-thumb').forEach(img => {
        img.addEventListener('click', () => {
            document.getElementById('slipModalImage').src = img.dataset.img;
        });
    });

    // Store original values for cancel action
    const originalGroup = "<?= $originalGroup ?>";
    const originalMeal = "<?= $originalMeal ?>";

    document.getElementById('cancelBtn').addEventListener('click', function() {
        document.getElementById('groupSelect').value = originalGroup;
        document.getElementById('mealSelect').value = originalMeal;
    });

    // Enable/disable meal dropdown based on group selection
    document.getElementById('groupSelect').addEventListener('change', function() {
        const mealSelect = document.getElementById('mealSelect');
        if (this.value === '') {
            mealSelect.value = '';
            mealSelect.disabled = true;
        } else {
            mealSelect.disabled = false;
        }
    });
</script>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>