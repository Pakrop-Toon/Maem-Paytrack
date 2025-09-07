<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

// Configure and start session securely
SecurityHelper::configureSession();

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$group_id = SecurityHelper::validateInput($_GET['group_id'] ?? 0, 'int', ['options' => ['min_range' => 1]]);
$meal_id = SecurityHelper::validateInput($_GET['meal_id'] ?? 0, 'int', ['options' => ['min_range' => 1]]);
$user_id = $_SESSION['user_id'];

if (!$group_id || !$meal_id) {
    header('Location: groups.php');
    exit;
}

// Check if current user is the owner of the group
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$role = $stmt->fetchColumn();

if ($role !== 'owner') {
    echo "Access denied. Only the group owner can manage the menu.";
    exit;
}

// Handle delete dish request
if (isset($_GET['action'], $_GET['dish_id']) && $_GET['action'] === 'delete') {
    // CSRF protection for GET requests
    if (!isset($_GET['token']) || !SecurityHelper::validateCSRFToken($_GET['token'])) {
        echo "Invalid security token.";
        exit;
    }
    
    $dish_id = SecurityHelper::validateInput($_GET['dish_id'], 'int', ['options' => ['min_range' => 1]]);
    if ($dish_id) {
        $stmt = $pdo->prepare("SELECT id FROM group_menu_items WHERE id = ? AND group_id = ? AND group_meal_id = ?");
        $stmt->execute([$dish_id, $group_id, $meal_id]);
        if ($stmt->fetch()) {
            $del_orders = $pdo->prepare("DELETE FROM group_orders WHERE group_menu_item_id = ?");
            $del_orders->execute([$dish_id]);

            $del_dish = $pdo->prepare("DELETE FROM group_menu_items WHERE id = ?");
            $del_dish->execute([$dish_id]);
        }
    }
    header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id");
    exit;
}

// Handle delete bill image request
if (isset($_GET['delete_bill'])) {
    // CSRF protection for GET requests
    if (!isset($_GET['token']) || !SecurityHelper::validateCSRFToken($_GET['token'])) {
        echo "Invalid security token.";
        exit;
    }
    
    $bill_id = SecurityHelper::validateInput($_GET['delete_bill'], 'int', ['options' => ['min_range' => 1]]);
    if ($bill_id) {
        // Get bill info and verify it belongs to this meal
        $stmt = $pdo->prepare("SELECT file_path FROM group_meal_bills WHERE id = ? AND group_meal_id = ?");
        $stmt->execute([$bill_id, $meal_id]);
        $bill = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($bill) {
            // Delete file from filesystem
            $full_path = __DIR__ . '/' . $bill['file_path'];
            if (file_exists($full_path)) {
                unlink($full_path);
            }
            
            // Delete from database
            $del_stmt = $pdo->prepare("DELETE FROM group_meal_bills WHERE id = ?");
            $del_stmt->execute([$bill_id]);
        }
    }
    header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id");
    exit;
}

// Verify meal belongs to this group
$stmt = $pdo->prepare("SELECT * FROM group_meals WHERE id = ? AND group_id = ?");
$stmt->execute([$meal_id, $group_id]);
$meal = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$meal) {
    echo "Meal not found or does not belong to this group.";
    exit;
}

// Handle new dish submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF protection
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!SecurityHelper::validateCSRFToken($csrf_token)) {
        $error = "Invalid security token. Please try again.";
    } else {
        if (isset($_POST['new_dish'], $_POST['new_price'])) {
            $dish_name = SecurityHelper::validateInput($_POST['new_dish'], 'string');
            $price = SecurityHelper::validateInput($_POST['new_price'], 'float', ['options' => ['min_range' => 0.01]]);
            
            if ($dish_name && $price) {
                $stmt = $pdo->prepare("INSERT INTO group_menu_items (group_id, group_meal_id, dish_name, price) VALUES (?, ?, ?, ?)");
                $stmt->execute([$group_id, $meal_id, $dish_name, $price]);

                header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id");
                exit;
            } else {
                $error = "Please enter a valid dish name and price.";
            }
        }

        if (isset($_POST['dish_id'], $_POST['member_ids']) && is_array($_POST['member_ids'])) {
            $dish_id = SecurityHelper::validateInput($_POST['dish_id'], 'int', ['options' => ['min_range' => 1]]);
            $member_ids = array_filter(array_map(function($id) {
                return SecurityHelper::validateInput($id, 'int', ['options' => ['min_range' => 1]]);
            }, $_POST['member_ids']));

            if ($dish_id && !empty($member_ids)) {
                $insert_stmt = $pdo->prepare("INSERT IGNORE INTO group_orders (group_menu_item_id, user_id) VALUES (?, ?)");
                foreach ($member_ids as $member_id) {
                    $insert_stmt->execute([$dish_id, $member_id]);
                }
            }
            header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id");
            exit;
        }

        // Handle bill image upload
        if (isset($_FILES['bill_images']) && is_array($_FILES['bill_images']['name'])) {
            $upload_errors = [];
            $upload_success = [];
            
            // Check current number of uploaded bills
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM group_meal_bills WHERE group_meal_id = ?");
            $stmt->execute([$meal_id]);
            $current_count = (int)$stmt->fetchColumn();
            
            $files = $_FILES['bill_images'];
            $file_count = count(array_filter($files['name']));
            
            // Check if adding new files would exceed the limit
            if ($current_count + $file_count > 3) {
                $upload_errors[] = "Cannot upload more than 3 bill images total. Currently have {$current_count} images.";
            } else {
                $upload_dir = __DIR__ . '/uploads/images/bills/' . $meal_id . '/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                for ($i = 0; $i < count($files['name']); $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_OK && !empty($files['name'][$i])) {
                        $file_info = pathinfo($files['name'][$i]);
                        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                        $extension = strtolower($file_info['extension'] ?? '');
                        
                        if (!in_array($extension, $allowed_extensions)) {
                            $upload_errors[] = "File {$files['name'][$i]}: Only JPG, PNG, GIF, and WebP images are allowed.";
                            continue;
                        }
                        
                        if ($files['size'][$i] > 5 * 1024 * 1024) { // 5MB limit
                            $upload_errors[] = "File {$files['name'][$i]}: File size must be less than 5MB.";
                            continue;
                        }
                        
                        // Generate unique filename
                        $filename = 'bill_' . $meal_id . '_' . time() . '_' . $i . '.' . $extension;
                        $full_path = $upload_dir . $filename;
                        $relative_path = 'uploads/images/bills/' . $meal_id . '/' . $filename;
                        
                        if (move_uploaded_file($files['tmp_name'][$i], $full_path)) {
                            // Save to database
                            $stmt = $pdo->prepare("INSERT INTO group_meal_bills (group_meal_id, file_path, uploaded_at) VALUES (?, ?, NOW())");
                            $stmt->execute([$meal_id, $relative_path]);
                            $upload_success[] = $files['name'][$i];
                        } else {
                            $upload_errors[] = "File {$files['name'][$i]}: Failed to upload.";
                        }
                    }
                }
            }
            
            if (!empty($upload_success)) {
                $success_message = "Successfully uploaded: " . implode(', ', $upload_success);
            }
            if (!empty($upload_errors)) {
                $error = implode('<br>', $upload_errors);
            }
            
            // Redirect to prevent form resubmission
            if (!empty($upload_success) && empty($upload_errors)) {
                header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id&upload_success=1");
                exit;
            } elseif (!empty($upload_errors)) {
                // Redirect with error message
                $error_msg = urlencode(implode(' ', $upload_errors));
                header("Location: manage_menu.php?group_id=$group_id&meal_id=$meal_id&upload_error=" . $error_msg);
                exit;
            }
        }
    }
}

// Fetch group info
$stmt = $pdo->prepare("SELECT group_name FROM `groups` WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    echo "Group not found.";
    exit;
}

// Fetch menu items
$stmt = $pdo->prepare("SELECT * FROM group_menu_items WHERE group_id = ? AND group_meal_id = ? ORDER BY dish_name ASC");
$stmt->execute([$group_id, $meal_id]);
$menu_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch group members
$stmt = $pdo->prepare("
    SELECT u.id, u.username 
    FROM group_members gm 
    JOIN users u ON gm.user_id = u.id 
    WHERE gm.group_id = ? 
    ORDER BY u.username ASC
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch existing orders
$stmt = $pdo->prepare("
    SELECT group_menu_item_id, user_id, status
    FROM group_orders
    WHERE group_menu_item_id IN (
        SELECT id FROM group_menu_items WHERE group_id = ? AND group_meal_id = ?
    )
");
$stmt->execute([$group_id, $meal_id]);
$orders_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

$orders = [];
foreach ($orders_raw as $order) {
    $orders[$order['group_menu_item_id']][$order['user_id']] = $order['status'];
}

// Generate CSRF token
$csrf_token = SecurityHelper::generateCSRFToken();

// Handle success message from redirect
if (isset($_GET['upload_success']) && $_GET['upload_success'] == '1') {
    $success_message = "Bill images uploaded successfully!";
}

// Handle error message from redirect
if (isset($_GET['upload_error'])) {
    $error = urldecode($_GET['upload_error']);
}

// Fetch existing bill images (after all POST processing)
$stmt = $pdo->prepare("SELECT * FROM group_meal_bills WHERE group_meal_id = ? ORDER BY uploaded_at ASC");
$stmt->execute([$meal_id]);
$bill_images = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Manage Menu - " . SecurityHelper::sanitizeOutput($group['group_name']);
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<div class="container py-4">
    <h2 class="mb-2 text-center text-md-start fw-bold">
        Manage Menu: <?= SecurityHelper::sanitizeOutput($group['group_name']) ?>
    </h2>
    <p class="text-muted small mb-4 text-center text-md-start">
        Meal on <?= SecurityHelper::sanitizeOutput(date('Y-m-d H:i', strtotime($meal['meal_datetime']))) ?>
    </p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= SecurityHelper::sanitizeOutput($error) ?></div>
    <?php endif; ?>

    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success"><?= SecurityHelper::sanitizeOutput($success_message) ?></div>
    <?php endif; ?>

    <!-- Add Dish -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-primary text-white fw-semibold">Add New Dish</div>
        <div class="card-body">
            <form method="post" class="row g-2 g-md-3">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="col-12 col-md-5">
                    <input type="text" name="new_dish" class="form-control" placeholder="Dish name" required maxlength="255">
                </div>
                <div class="col-6 col-md-3">
                    <input type="number" step="0.01" min="0.01" max="9999.99" name="new_price" class="form-control" placeholder="Price" required>
                </div>
                <div class="col-6 col-md-2">
                    <button type="submit" class="btn btn-success w-100">Add</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Food Bill Images -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-info text-white fw-semibold d-flex justify-content-between align-items-center">
            <span>Food Bill Images</span>
            <span class="badge bg-light text-dark"><?= count($bill_images) ?>/3</span>
        </div>
        <div class="card-body">
            <?php if (count($bill_images) < 3): ?>
                <form method="post" enctype="multipart/form-data" class="mb-3">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-8">
                            <label class="form-label small fw-semibold">Upload Bill Images (Max <?= 3 - count($bill_images) ?> more)</label>
                            <input type="file" name="bill_images[]" class="form-control" accept="image/*" multiple 
                                   onchange="validateFileCountAndPreview(this)" max-files="<?= 3 - count($bill_images) ?>" id="billFileInput">
                            <small class="text-muted">JPG, PNG, GIF, WebP only. Max 5MB per file.</small>
                        </div>
                        <div class="col-12 col-md-4">
                            <button type="submit" class="btn btn-info w-100" id="uploadBtn">
                                <i class="fas fa-upload me-1"></i>Upload Bills
                            </button>
                        </div>
                    </div>
                    
                    <!-- Image Preview Section -->
                    <div id="imagePreviewContainer" class="mt-3" style="display: none;">
                        <label class="form-label small fw-semibold">Preview Selected Images:</label>
                        <div id="imagePreviewGrid" class="row g-2"></div>
                        <div class="mt-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearPreviews()">
                                <i class="fas fa-times me-1"></i>Clear Selection
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>

            <!-- Display Existing Bill Images -->
            <?php if (!empty($bill_images)): ?>
                <div class="row g-3">
                    <?php foreach ($bill_images as $index => $bill): ?>
                        <div class="col-12 col-md-6 col-lg-4">
                            <div class="card">
                                <div class="card-header p-2 d-flex justify-content-between align-items-center">
                                    <small class="fw-semibold">Bill <?= $index + 1 ?></small>
                                    <a href="?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>&delete_bill=<?= $bill['id'] ?>&token=<?= $csrf_token ?>" 
                                       class="btn btn-danger btn-sm" onclick="return confirm('Delete this bill image?');">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                                <div class="card-body p-2">
                                    <img src="<?= SecurityHelper::sanitizeOutput($bill['file_path']) ?>" 
                                         class="img-fluid rounded cursor-pointer bill-thumbnail" 
                                         data-bs-toggle="modal" data-bs-target="#billModal" 
                                         data-img="<?= SecurityHelper::sanitizeOutput($bill['file_path']) ?>"
                                         style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <small class="text-muted d-block mt-1">
                                        Uploaded: <?= date('M j, Y H:i', strtotime($bill['uploaded_at'])) ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="fas fa-receipt fa-3x text-muted mb-3"></i>
                    <p class="text-muted">No bill images uploaded yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Menu Items -->
    <?php if ($menu_items): ?>
        <?php foreach ($menu_items as $item): ?>
            <?php $has_orders = !empty($orders[$item['id']]); ?>
            <div class="card shadow-sm mb-3">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <div class="fw-bold">
                        <?= SecurityHelper::sanitizeOutput($item['dish_name']) ?>
                        <?php if (!$has_orders): ?>
                            <span class="badge bg-danger ms-2">No orders yet</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-primary fw-semibold">
                        <?= SecurityHelper::sanitizeOutput(number_format($item['price'], 2)) ?> ฿
                    </div>
                </div>
                <div class="card-body">
                    <!-- Add Orders -->
                    <form method="post" class="mb-3">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <input type="hidden" name="dish_id" value="<?= $item['id'] ?>">
                        <label class="form-label fw-semibold small">Add Members to Order:</label>
                        <div class="border rounded p-2" style="max-height: 180px; overflow-y: auto;">
                            <?php
                            $no_available = true;
                            foreach ($members as $member):
                                if ($member['id'] == $_SESSION['user_id']) continue;
                                if (isset($orders[$item['id']][$member['id']])) continue;
                                $no_available = false;
                            ?>
                                <div class="form-check small">
                                    <input class="form-check-input" type="checkbox" name="member_ids[]" value="<?= $member['id'] ?>" id="member_<?= $item['id'] ?>_<?= $member['id'] ?>">
                                    <label class="form-check-label" for="member_<?= $item['id'] ?>_<?= $member['id'] ?>">
                                        <?= SecurityHelper::sanitizeOutput($member['username']) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($no_available): ?>
                                <p class="text-muted small m-0">All members already ordered this dish.</p>
                            <?php endif; ?>
                        </div>
                        <div class="mt-2">
                            <button type="submit" class="btn btn-success btn-sm">Add Orders</button>
                            <a href="edit_menu_item.php?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>&dish_id=<?= $item['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                            <a href="manage_menu.php?group_id=<?= $group_id ?>&meal_id=<?= $meal_id ?>&action=delete&dish_id=<?= $item['id'] ?>&token=<?= $csrf_token ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this dish?');">Delete</a>
                        </div>
                    </form>

                    <!-- Current Orders -->
                    <h6 class="fw-bold small mb-1">Current Orders:</h6>
                    <?php if (!empty($orders[$item['id']])): ?>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach ($orders[$item['id']] as $userId => $status): ?>
                                <?php
                                $username = '';
                                foreach ($members as $m) {
                                    if ($m['id'] == $userId) {
                                        $username = $m['username'];
                                        break;
                                    }
                                }
                                ?>
                                <span class="badge <?= $status === 'Paid' ? 'bg-success' : ($status === 'Cancelled' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                                    <?= SecurityHelper::sanitizeOutput($username) ?> — <?= SecurityHelper::sanitizeOutput($status) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small">No orders yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <p class="alert alert-info">No dishes added yet.</p>
    <?php endif; ?>

    <div class="mt-4 d-flex flex-wrap gap-2">
        <a href="group_detail.php?group_id=<?= $group_id ?>" class="btn btn-secondary">Group Details</a>
        <a href="meals.php?group_id=<?= $group_id ?>" class="btn btn-secondary">Meal List</a>
    </div>
</div>

<!-- Bill Image Modal -->
<div class="modal fade" id="billModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content bg-transparent border-0 position-relative">
            <button type="button" class="btn position-absolute top-0 end-0 m-3 p-0 bg-transparent border-0" data-bs-dismiss="modal" style="z-index: 1050;">
                <i class="fas fa-times fa-2x text-white" style="text-shadow: 2px 2px 4px rgba(0,0,0,0.5);"></i>
            </button>
            <img id="billModalImage" class="img-fluid rounded shadow">
        </div>
    </div>
</div>

<script>
// Handle bill image modal
document.addEventListener('DOMContentLoaded', function() {
    const billModal = document.getElementById('billModal');
    const billModalImage = document.getElementById('billModalImage');
    
    if (billModal && billModalImage) {
        billModal.addEventListener('show.bs.modal', function(event) {
            const trigger = event.relatedTarget;
            const imgSrc = trigger.getAttribute('data-img');
            billModalImage.src = imgSrc;
        });
    }
});

// Validate file count and size
function validateFileCount(input) {
    const maxFiles = parseInt(input.getAttribute('max-files')) || 3;
    const files = input.files;
    
    if (files.length > maxFiles) {
        alert(`You can only upload up to ${maxFiles} more images.`);
        input.value = '';
        return false;
    }
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        
        // Check file size (5MB = 5 * 1024 * 1024 bytes)
        if (file.size > 5 * 1024 * 1024) {
            alert(`File "${file.name}" is too large. Maximum size is 5MB.`);
            input.value = '';
            return false;
        }
        
        // Check file type
        const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        if (!allowedTypes.includes(file.type)) {
            alert(`File "${file.name}" is not a valid image type. Only JPG, PNG, GIF, and WebP are allowed.`);
            input.value = '';
            return false;
        }
    }
    
    return true;
}

// Enhanced validation with preview functionality
function validateFileCountAndPreview(input) {
    const isValid = validateFileCount(input);
    const uploadBtn = document.getElementById('uploadBtn');
    const previewContainer = document.getElementById('imagePreviewContainer');
    const previewGrid = document.getElementById('imagePreviewGrid');
    
    if (!isValid) {
        hidePreview();
        return false;
    }
    
    const files = input.files;
    
    if (files.length === 0) {
        hidePreview();
        return false;
    }
    
    // Clear previous previews
    previewGrid.innerHTML = '';
    
    // Create previews for each selected file
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        const reader = new FileReader();
        
        reader.onload = function(e) {
            const previewCol = document.createElement('div');
            previewCol.className = 'col-6 col-md-4 col-lg-3';
            
            const previewCard = document.createElement('div');
            previewCard.className = 'card preview-card';
            
            const previewImg = document.createElement('img');
            previewImg.src = e.target.result;
            previewImg.className = 'card-img-top preview-img';
            previewImg.style.height = '120px';
            previewImg.style.objectFit = 'cover';
            
            const cardBody = document.createElement('div');
            cardBody.className = 'card-body p-2';
            
            const fileName = document.createElement('small');
            fileName.className = 'text-muted d-block text-truncate';
            fileName.textContent = file.name;
            fileName.title = file.name;
            
            const fileSize = document.createElement('small');
            fileSize.className = 'text-muted d-block';
            fileSize.textContent = formatFileSize(file.size);
            
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-danger btn-sm mt-1 w-100';
            removeBtn.innerHTML = '<i class="fas fa-times"></i> Remove';
            removeBtn.onclick = function() {
                removePreviewFile(i, input);
            };
            
            cardBody.appendChild(fileName);
            cardBody.appendChild(fileSize);
            cardBody.appendChild(removeBtn);
            
            previewCard.appendChild(previewImg);
            previewCard.appendChild(cardBody);
            previewCol.appendChild(previewCard);
            previewGrid.appendChild(previewCol);
        };
        
        reader.readAsDataURL(file);
    }
    
    // Show preview container (upload button is always enabled for normal form submission)
    previewContainer.style.display = 'block';
    
    return true;
}

// Remove specific file from preview and file input
function removePreviewFile(indexToRemove, input) {
    const dt = new DataTransfer();
    const files = input.files;
    
    for (let i = 0; i < files.length; i++) {
        if (i !== indexToRemove) {
            dt.items.add(files[i]);
        }
    }
    
    input.files = dt.files;
    
    // Re-validate and update preview
    if (input.files.length === 0) {
        clearPreviews();
    } else {
        validateFileCountAndPreview(input);
    }
}

// Clear all previews and reset form
function clearPreviews() {
    const input = document.getElementById('billFileInput');
    const previewContainer = document.getElementById('imagePreviewContainer');
    const previewGrid = document.getElementById('imagePreviewGrid');
    
    input.value = '';
    previewGrid.innerHTML = '';
    previewContainer.style.display = 'none';
}

// Hide preview container
function hidePreview() {
    const previewContainer = document.getElementById('imagePreviewContainer');
    
    if (previewContainer) {
        previewContainer.style.display = 'none';
    }
}

// Format file size for display
function formatFileSize(bytes) {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}
</script>

<style>
.bill-thumbnail {
    transition: transform 0.2s ease;
    cursor: pointer;
}

.bill-thumbnail:hover {
    transform: scale(1.02);
}

.cursor-pointer {
    cursor: pointer;
}

.preview-card {
    transition: all 0.3s ease;
    border: 2px solid #e9ecef;
}

.preview-card:hover {
    border-color: #007bff;
    box-shadow: 0 4px 8px rgba(0,123,255,0.15);
    transform: translateY(-2px);
}

.preview-img {
    transition: transform 0.2s ease;
}

.preview-img:hover {
    transform: scale(1.05);
}

#imagePreviewContainer {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 1rem;
}

.preview-card .card-body {
    background: rgba(255, 255, 255, 0.9);
}

@media (max-width: 576px) {
    .preview-img {
        height: 100px !important;
    }
    
    #imagePreviewContainer {
        padding: 0.75rem;
    }
}
</style>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>
