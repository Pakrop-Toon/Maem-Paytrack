<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['order_id'])) {
    header("Location: pending_orders.php");
    exit;
}

$order_id = $_GET['order_id'];
$user_id = $_SESSION['user_id'];

// Fetch order details
$stmt = $pdo->prepare("
    SELECT o.*, gmi.dish_name as meal_name, gmi.price as total_amount, m.meal_datetime, g.group_name, g.created_by as owner_id,
           u.username as group_owner_name, uba.bank_name, uba.account_number, uba.account_name
    FROM group_orders o
    JOIN group_menu_items gmi ON o.group_menu_item_id = gmi.id
    JOIN group_meals m ON gmi.group_id = m.group_id
    JOIN `groups` g ON m.group_id = g.id
    JOIN users u ON g.created_by = u.id
    LEFT JOIN user_bank_accounts uba ON g.created_by = uba.user_id AND uba.is_default = 1
    WHERE o.id = ? AND o.user_id = ?
");
$stmt->execute([$order_id, $user_id]);
$order = $stmt->fetch();

if (!$order) {
    header("Location: pending_orders.php");
    exit;
}

// Check if order is already paid
$is_paid = !empty($order['slip_path']) && $order['status'] === 'Paid';

if ($is_paid) {
    header("Location: pending_orders.php?already_paid=1");
    exit;
}

$pageTitle = "Payment Method - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<style>
    .payment-method-card {
        border: 2px solid #e9ecef;
        transition: all 0.3s ease;
        cursor: pointer;
        height: 100%;
        border-radius: 12px;
    }

    .payment-method-card:hover {
        border-color: #007bff;
        box-shadow: 0 4px 12px rgba(0,123,255,0.15);
        transform: translateY(-2px);
    }

    .payment-icon {
        font-size: 2.5rem;
        margin-bottom: 0.75rem;
    }

    .feature-list {
        list-style: none;
        padding: 0;
    }

    .feature-list li {
        padding: 0.25rem 0;
        display: flex;
        align-items: center;
        font-size: 0.9rem;
    }

    .feature-list li i {
        margin-right: 0.5rem;
        width: 16px;
    }

    .order-summary {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        border-radius: 12px;
        border: 1px solid #dee2e6;
    }

    /* Modern layout without row/col classes */
    .payment-container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 2rem 1rem;
    }

    .header-section {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .payment-methods {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 2rem;
        margin-bottom: 2rem;
    }

    .payment-card {
        background: white;
        border: 2px solid #e9ecef;
        border-radius: 16px;
        padding: 2rem;
        text-align: center;
        transition: all 0.3s ease;
        cursor: pointer;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    }

    .payment-card:hover {
        border-color: #007bff;
        box-shadow: 0 8px 25px rgba(0,123,255,0.15);
        transform: translateY(-4px);
    }

    .payment-card.disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .payment-card.disabled:hover {
        transform: none;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    }

    @media (max-width: 768px) {
        .payment-container {
            padding: 1rem 0.5rem;
        }

        .header-section {
            flex-direction: column;
            align-items: stretch;
            text-align: center;
        }

        .payment-methods {
            grid-template-columns: 1fr;
            gap: 1.5rem;
        }

        .payment-card {
            padding: 1.5rem;
        }

        .payment-icon {
            font-size: 2rem;
        }

        h2 {
            font-size: 1.5rem;
        }

        .btn-payment {
            font-size: 0.95rem;
            padding: 0.75rem 1.5rem;
        }
    }

    @media (max-width: 480px) {
        .payment-container {
            padding: 1rem 0.25rem;
        }

        .payment-card {
            padding: 1.25rem;
        }

        .header-section h2 {
            font-size: 1.25rem;
        }
    }

    .btn-payment {
        padding: 1rem 2rem;
        font-size: 1rem;
        font-weight: 600;
        border-radius: 10px;
        transition: all 0.3s ease;
        width: 100%;
        border: none;
    }

    .btn-payment:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .btn-payment.btn-success {
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        color: white;
    }

    .btn-payment.btn-primary {
        background: linear-gradient(135deg, #007bff 0%, #6f42c1 100%);
        color: white;
    }

    .btn-payment.btn-secondary {
        background: #6c757d;
        color: white;
    }

    .payment-details {
        margin-top: 1rem;
        padding: 0.75rem;
        background: rgba(0,0,0,0.02);
        border-radius: 8px;
        font-size: 0.9rem;
        color: #6c757d;
    }
</style>

<div class="payment-container">
    <!-- Header -->
    <div class="header-section">
        <h2><i class="fas fa-credit-card text-primary me-2"></i>Choose Payment Method</h2>
        <a href="pending_orders.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i>Back to Orders
        </a>
    </div>          

    <!-- Payment Method Selection -->
    <div class="payment-methods">
        <!-- Cash Payment Option -->
        <div class="payment-card" id="cash-card">
            <i class="fas fa-money-bill-wave payment-icon text-success"></i>
            <h4>Cash Payment</h4>
            <p class="text-muted mb-5">
                Pay with cash directly to the group owner
            </p>        
            
            <a href="pay_order.php?order_id=<?= urlencode($order_id) ?>&method=cash" 
               class="btn-payment btn-success">
                <i class="fas fa-money-bill-wave me-2"></i>Pay with Cash
            </a>
            
            <div class="payment-details">

            </div>
        </div>

        <!-- Bank Transfer Option -->
        <div class="payment-card" id="bank-card">
            <i class="fas fa-university payment-icon text-primary"></i>
            <h4>Bank Transfer</h4>
            <p class="text-muted mb-5">
                Transfer money through your banking app
            </p>        
            <a href="pay_order.php?order_id=<?= urlencode($order_id) ?>&method=bank" 
               class="btn-payment btn-primary">
                <i class="fas fa-university me-2"></i>Pay with Bank Transfer
            </a>
            
            <div class="payment-details">

            </div>
        </div>

    </div>
</div>

<script>
// Add click handlers to payment method cards
document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.payment-card:not(.disabled)');
    
    cards.forEach(card => {
        card.addEventListener('click', function(e) {
            // Prevent double-clicking if user clicks on button/link directly
            if (e.target.tagName === 'A' || e.target.tagName === 'BUTTON' || e.target.closest('a, button')) {
                return;
            }
            
            const link = this.querySelector('a:not([disabled])');
            if (link && !link.hasAttribute('disabled')) {
                link.click();
            }
        });

        // Add visual feedback for clickable cards
        card.style.cursor = 'pointer';
    });

    // Handle disabled cards
    const disabledCards = document.querySelectorAll('.payment-card.disabled');
    disabledCards.forEach(card => {
        card.style.cursor = 'not-allowed';
    });
});
</script>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
