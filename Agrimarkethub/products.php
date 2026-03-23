<?php
require_once 'config/auth.php';
$auth = new Auth();

// Check if user is logged in and is a farmer
if (!$auth->isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$current_user = $auth->getCurrentUser();

// Redirect if not farmer
if ($current_user['user_type'] !== 'farmer') {
    header("Location: index.php");
    exit();
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'get_products':
            $products = $auth->query(
                "SELECT fp.*, p.name as product_name, p.price, p.unit, p.category 
                 FROM farmer_products fp
                 JOIN products p ON fp.product_id = p.id
                 WHERE fp.farmer_id = ?
                 ORDER BY fp.created_at DESC",
                [$current_user['id']]
            );
            
            // Decode images JSON
            if ($products) {
                foreach ($products as &$product) {
                    $product['images'] = json_decode($product['image'] ?? '[]', true) ?: [];
                }
            }
            
            echo json_encode(['success' => true, 'data' => $products ?: []]);
            break;
            
        case 'get_available_products':
            // Get products that the farmer hasn't added yet
            $products = $auth->query(
                "SELECT p.id, p.name, p.price, p.unit, p.category 
                 FROM products p
                 WHERE p.id NOT IN (
                     SELECT product_id FROM farmer_products WHERE farmer_id = ?
                 )
                 ORDER BY p.name ASC",
                [$current_user['id']]
            );
            echo json_encode(['success' => true, 'data' => $products ?: []]);
            break;
            
        case 'add_product':
            try {
                $product_id = intval($_POST['product_id']);
                $stock = !empty($_POST['stock']) ? floatval($_POST['stock']) : null;
                $description = trim($_POST['description'] ?? '');
                $status = $_POST['status'] ?? 'available';
                
                // Check if farmer already has this product
                $existing = $auth->query(
                    "SELECT id FROM farmer_products WHERE farmer_id = ? AND product_id = ?",
                    [$current_user['id'], $product_id]
                );
                
                if ($existing && count($existing) > 0) {
                    echo json_encode(['success' => false, 'message' => 'You already have this product in your list']);
                    break;
                }
                
                // Handle image uploads
                $uploaded_images = [];
                if (isset($_FILES['images'])) {
                    $uploaded_images = uploadImages($_FILES['images'], $current_user['id']);
                    if (isset($uploaded_images['error'])) {
                        echo json_encode(['success' => false, 'message' => $uploaded_images['error']]);
                        break;
                    }
                }
                
                $images_json = json_encode($uploaded_images);
                
                $success = $auth->execute(
                    "INSERT INTO farmer_products (farmer_id, product_id, image, description, stock, status) 
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$current_user['id'], $product_id, $images_json, $description, $stock, $status]
                );
                
                echo json_encode([
                    'success' => $success !== false,
                    'message' => $success ? 'Product added successfully' : 'Failed to add product'
                ]);
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
            }
            break;
            
        case 'edit_product':
            try {
                $id = intval($_POST['id']);
                $stock = !empty($_POST['stock']) ? floatval($_POST['stock']) : null;
                $description = trim($_POST['description'] ?? '');
                $status = $_POST['status'] ?? 'available';
                
                // Get current product to merge images
                $current = $auth->query(
                    "SELECT image FROM farmer_products WHERE id = ? AND farmer_id = ?",
                    [$id, $current_user['id']]
                );
                
                if (!$current || count($current) == 0) {
                    echo json_encode(['success' => false, 'message' => 'Product not found']);
                    break;
                }
                
                $current_images = json_decode($current[0]['image'] ?? '[]', true) ?: [];
                
                // Handle image uploads
                $uploaded_images = [];
                if (isset($_FILES['new_images'])) {
                    $uploaded_images = uploadImages($_FILES['new_images'], $current_user['id']);
                    if (isset($uploaded_images['error'])) {
                        echo json_encode(['success' => false, 'message' => $uploaded_images['error']]);
                        break;
                    }
                }
                
                // Handle removed images
                $removed_images = isset($_POST['removed_images']) ? json_decode($_POST['removed_images'], true) : [];
                
                // Delete removed image files
                foreach ($removed_images as $img) {
                    $filepath = 'uploads/product_images/' . $img;
                    if (file_exists($filepath)) {
                        unlink($filepath);
                    }
                }
                
                // Merge remaining current images with new uploads
                $remaining_images = array_values(array_diff($current_images, $removed_images));
                $all_images = array_merge($remaining_images, $uploaded_images);
                
                // Limit to 3 images
                if (count($all_images) > 3) {
                    $all_images = array_slice($all_images, 0, 3);
                }
                
                $images_json = json_encode($all_images);
                
                $success = $auth->execute(
                    "UPDATE farmer_products SET image = ?, description = ?, stock = ?, status = ? 
                     WHERE id = ? AND farmer_id = ?",
                    [$images_json, $description, $stock, $status, $id, $current_user['id']]
                );
                
                echo json_encode([
                    'success' => $success !== false,
                    'message' => $success ? 'Product updated successfully' : 'Failed to update product'
                ]);
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
            }
            break;
            
        case 'delete_product':
            try {
                $id = intval($_POST['id']);
                
                // Get images to delete files
                $product = $auth->query(
                    "SELECT image FROM farmer_products WHERE id = ? AND farmer_id = ?",
                    [$id, $current_user['id']]
                );
                
                if ($product && count($product) > 0) {
                    $images = json_decode($product[0]['image'] ?? '[]', true) ?: [];
                    
                    // Delete image files
                    foreach ($images as $img) {
                        $filepath = 'uploads/product_images/' . $img;
                        if (file_exists($filepath)) {
                            unlink($filepath);
                        }
                    }
                }
                
                $success = $auth->execute(
                    "DELETE FROM farmer_products WHERE id = ? AND farmer_id = ?",
                    [$id, $current_user['id']]
                );
                
                echo json_encode([
                    'success' => $success !== false,
                    'message' => $success ? 'Product deleted successfully' : 'Failed to delete product'
                ]);
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
            }
            break;
            
        case 'update_status':
            $id = intval($_POST['id']);
            $status = $_POST['status'];
            
            $success = $auth->execute(
                "UPDATE farmer_products SET status = ? WHERE id = ? AND farmer_id = ?",
                [$status, $id, $current_user['id']]
            );
            
            echo json_encode([
                'success' => $success !== false,
                'message' => $success ? 'Status updated successfully' : 'Failed to update status'
            ]);
            break;
    }
    exit();
}

// Helper function to upload images
function uploadImages($files, $user_id) {
    $uploaded = [];
    $target_dir = "uploads/product_images/";
    
    // Create directory if it doesn't exist
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/webp'];
    $max_size = 5 * 1024 * 1024; // 5MB
    $max_files = 3;
    
    // Count total files
    $file_count = count($files['name']);
    
    if ($file_count > $max_files) {
        return ['error' => "Maximum $max_files images allowed"];
    }
    
    for ($i = 0; $i < $file_count; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_OK) {
            // Check file size
            if ($files['size'][$i] > $max_size) {
                return ['error' => "File " . $files['name'][$i] . " exceeds 5MB limit"];
            }
            
            // Check file type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $files['tmp_name'][$i]);
            finfo_close($finfo);
            
            if (!in_array($mime_type, $allowed_types)) {
                return ['error' => "File " . $files['name'][$i] . " is not an allowed image type"];
            }
            
            // Generate unique filename
            $extension = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
            $filename = 'product_' . $user_id . '_' . time() . '_' . $i . '.' . $extension;
            $target_file = $target_dir . $filename;
            
            if (move_uploaded_file($files['tmp_name'][$i], $target_file)) {
                $uploaded[] = $filename;
            }
        }
    }
    
    return $uploaded;
}

include "includes/header.php";
?>

<style>
    /* Products Page Specific Styles */
    .main-content {
        flex: 1;
        padding: 15px;
        padding-bottom: 70px;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
    }

    /* Header Actions */
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .page-header h2 {
        font-size: 20px;
        color: var(--dark-gray);
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .page-header h2 i {
        font-size: 18px;
    }

    .btn-add {
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 25px;
        font-weight: 600;
        font-size: 13px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 5px;
        transition: all 0.3s;
    }

    .btn-add:hover {
        background: var(--light-orange);
        transform: scale(1.05);
    }

    .btn-add i {
        font-size: 12px;
    }

    /* Product Grid */
    .products-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 12px;
        margin-top: 15px;
    }

    .product-card {
        background: var(--white);
        border-radius: 14px;
        overflow: hidden;
        box-shadow: var(--shadow);
        transition: transform 0.2s;
        border: 1px solid rgba(0,0,0,0.05);
    }

    .product-card:active {
        transform: scale(0.98);
    }

    /* Product Image Gallery */
    .product-gallery {
        position: relative;
        height: 140px;
        background: var(--light-gray);
    }

    .gallery-main {
        width: 100%;
        height: 100%;
        overflow: hidden;
    }

    .gallery-main img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .gallery-thumbnails {
        position: absolute;
        bottom: 8px;
        left: 8px;
        display: flex;
        gap: 4px;
    }

    .thumbnail {
        width: 28px;
        height: 28px;
        border-radius: 4px;
        overflow: hidden;
        cursor: pointer;
        border: 2px solid white;
        opacity: 0.8;
        transition: opacity 0.3s;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .thumbnail:hover,
    .thumbnail.active {
        opacity: 1;
    }

    .thumbnail img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .no-image {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--light-gray);
        color: var(--medium-gray);
    }

    .no-image i {
        font-size: 40px;
    }

    /* Status Badge */
    .status-badge {
        position: absolute;
        top: 8px;
        right: 8px;
        padding: 4px 8px;
        border-radius: 16px;
        font-size: 9px;
        font-weight: 600;
        text-transform: capitalize;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .status-available {
        background: var(--soft-green);
        color: var(--primary-green);
    }

    .status-sold_out {
        background: #ffebee;
        color: var(--danger);
    }

    .status-hidden {
        background: var(--light-gray);
        color: var(--medium-gray);
    }

    /* Product Info */
    .product-info {
        padding: 12px;
    }

    .product-title {
        font-size: 15px;
        font-weight: 700;
        margin-bottom: 3px;
        color: var(--dark-gray);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .product-category {
        color: var(--primary-orange);
        font-size: 10px;
        font-weight: 600;
        text-transform: capitalize;
        margin-bottom: 5px;
    }

    .product-price {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-green);
        margin-bottom: 5px;
    }

    .product-price small {
        font-size: 10px;
        font-weight: 400;
        color: var(--medium-gray);
    }

    .product-stock {
        margin-bottom: 8px;
        color: var(--medium-gray);
        font-size: 11px;
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .product-stock i {
        color: var(--primary-orange);
        font-size: 10px;
    }

    .product-description {
        font-size: 11px;
        color: var(--medium-gray);
        margin-bottom: 10px;
        line-height: 1.4;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    /* Action Buttons */
    .product-actions {
        display: flex;
        gap: 6px;
        margin-top: 10px;
    }

    .action-btn {
        flex: 1;
        padding: 6px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 10px;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 3px;
        transition: all 0.3s;
    }

    .action-btn i {
        font-size: 10px;
    }

    .btn-edit {
        background: var(--soft-orange);
        color: var(--primary-orange);
    }

    .btn-edit:hover {
        background: var(--primary-orange);
        color: white;
    }

    .btn-delete {
        background: #ffebee;
        color: var(--danger);
    }

    .btn-delete:hover {
        background: var(--danger);
        color: white;
    }

    .btn-status {
        background: var(--light-gray);
        color: var(--medium-gray);
    }

    .btn-status:hover {
        background: var(--medium-gray);
        color: white;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 40px 20px;
        background: var(--white);
        border-radius: 16px;
        box-shadow: var(--shadow);
    }

    .empty-state i {
        font-size: 48px;
        color: var(--medium-gray);
        margin-bottom: 15px;
    }

    .empty-state h3 {
        font-size: 18px;
        color: var(--dark-gray);
        margin-bottom: 8px;
    }

    .empty-state p {
        color: var(--medium-gray);
        font-size: 13px;
        margin-bottom: 15px;
    }

    .empty-state button {
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 10px 25px;
        border-radius: 25px;
        font-weight: 600;
        font-size: 13px;
        cursor: pointer;
    }

    /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        z-index: 1000;
        padding: 15px;
        overflow-y: auto;
    }

    .modal-content {
        background: var(--white);
        border-radius: 18px;
        padding: 20px;
        max-width: 500px;
        margin: 30px auto;
        position: relative;
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .modal-header h3 {
        font-size: 18px;
        color: var(--dark-gray);
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .modal-header h3 i {
        font-size: 16px;
    }

    .close-modal {
        font-size: 22px;
        cursor: pointer;
        color: var(--medium-gray);
    }

    .close-modal:hover {
        color: var(--danger);
    }

    /* Form Styles */
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 5px;
        font-weight: 500;
        color: var(--dark-gray);
        font-size: 13px;
    }

    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 2px solid #e0e0e0;
        border-radius: 8px;
        font-size: 13px;
        transition: all 0.3s;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary-orange);
    }

    select.form-control {
        appearance: none;
        background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 12px center;
        background-size: 14px;
    }

    textarea.form-control {
        min-height: 80px;
        resize: vertical;
    }

    .form-group small {
        color: var(--medium-gray);
        font-size: 11px;
        margin-top: 3px;
        display: block;
    }

    /* Image Upload */
    .image-upload-container {
        border: 2px dashed #e0e0e0;
        border-radius: 10px;
        padding: 15px;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s;
    }

    .image-upload-container:hover {
        border-color: var(--primary-orange);
        background: var(--soft-orange);
    }

    .image-upload-container i {
        font-size: 28px;
        color: var(--primary-orange);
        margin-bottom: 5px;
    }

    .image-upload-container p {
        color: var(--medium-gray);
        font-size: 13px;
        margin-bottom: 3px;
    }

    .image-upload-container small {
        color: var(--medium-gray);
        font-size: 11px;
    }

    .image-preview-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 8px;
        margin-top: 12px;
    }

    .image-preview-item {
        position: relative;
        aspect-ratio: 1;
        border-radius: 8px;
        overflow: hidden;
    }

    .image-preview-item img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .image-preview-item .remove-image {
        position: absolute;
        top: 3px;
        right: 3px;
        width: 22px;
        height: 22px;
        background: rgba(255, 255, 255, 0.9);
        border: none;
        border-radius: 50%;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--danger);
        font-size: 12px;
        transition: all 0.3s;
    }

    .image-preview-item .remove-image:hover {
        background: var(--danger);
        color: white;
    }

    /* Product Info Display in Modal */
    .product-info-display {
        background: var(--soft-green);
        border-radius: 8px;
        padding: 12px;
        margin-bottom: 15px;
    }

    .product-info-display p {
        margin: 4px 0;
        font-size: 13px;
    }

    .product-info-display strong {
        color: var(--dark-gray);
        min-width: 70px;
        display: inline-block;
        font-size: 12px;
    }

    /* Button */
    .btn-primary {
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 12px 15px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 14px;
        cursor: pointer;
        width: 100%;
        transition: all 0.3s;
    }

    .btn-primary:hover {
        background: var(--light-orange);
    }

    /* Loading Spinner */
    .loading {
        text-align: center;
        padding: 40px;
    }

    .loading i {
        font-size: 32px;
        color: var(--primary-orange);
        animation: spin 1s linear infinite;
    }

    .loading p {
        font-size: 13px;
        color: var(--medium-gray);
        margin-top: 10px;
    }

    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    /* Toast Notification */
    .toast {
        position: fixed;
        top: 15px;
        right: 15px;
        background: var(--white);
        padding: 12px 15px;
        border-radius: 10px;
        box-shadow: var(--shadow);
        display: flex;
        align-items: center;
        gap: 8px;
        z-index: 1001;
        animation: slideIn 0.3s ease;
        max-width: 300px;
        font-size: 13px;
    }

    .toast.success { border-left: 4px solid var(--success); }
    .toast.error { border-left: 4px solid var(--danger); }

    .toast i {
        font-size: 16px;
    }

    .toast.success i { color: var(--success); }
    .toast.error i { color: var(--danger); }

    @keyframes slideIn {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }

    /* Desktop styles */
    @media (min-width: 480px) {
        .products-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (min-width: 768px) {
        .main-content {
            padding: 25px;
            padding-bottom: 90px;
        }

        .page-header h2 {
            font-size: 24px;
        }

        .btn-add {
            padding: 12px 20px;
            font-size: 14px;
        }

        .products-grid {
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .product-gallery {
            height: 160px;
        }

        .modal-content {
            padding: 25px;
        }
    }
</style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <a href="javascript:history.back()" class="back-btn">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div class="logo">
            <i class="fas fa-leaf"></i>
            <h1>My Products</h1>
        </div>
        <div style="width: 24px;"></div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h2><i class="fas fa-box"></i> My Products</h2>
            <button class="btn-add" onclick="showAddProductModal()">
                <i class="fas fa-plus"></i> Add Product
            </button>
        </div>

        <!-- Products Container -->
        <div id="products-container">
            <div class="loading">
                <i class="fas fa-spinner"></i>
                <p>Loading your products...</p>
            </div>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div id="addProductModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus-circle"></i> Add New Product</h3>
                <span class="close-modal" onclick="closeModal('addProductModal')">&times;</span>
            </div>
            <form id="addProductForm" enctype="multipart/form-data">
                <div class="form-group">
                    <label>Select Product</label>
                    <select id="add_product_id" class="form-control" required>
                        <option value="">Loading products...</option>
                    </select>
                </div>

                <div id="selected_product_info" class="product-info-display" style="display: none;">
                    <p><strong>Price:</strong> <span id="selected_price"></span> UGX per <span id="selected_unit"></span></p>
                    <p><strong>Category:</strong> <span id="selected_category"></span></p>
                </div>

                <div class="form-group">
                    <label>Stock (optional)</label>
                    <input type="number" id="add_stock" class="form-control" placeholder="Enter stock quantity" min="0" step="0.01">
                    <small style="color: var(--medium-gray);">Leave empty if you don't want to track stock</small>
                </div>

                <div class="form-group">
                    <label>Description (optional)</label>
                    <textarea id="add_description" class="form-control" placeholder="Describe your product..."></textarea>
                </div>

                <div class="form-group">
                    <label>Product Images (max 3)</label>
                    <div class="image-upload-container" onclick="document.getElementById('add_images').click()">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p>Click to upload images</p>
                        <small>JPG, PNG, GIF up to 5MB each</small>
                    </div>
                    <input type="file" id="add_images" name="images[]" multiple accept="image/*" style="display: none;" onchange="previewAddImages(this)">
                    <div id="add_image_preview" class="image-preview-grid"></div>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select id="add_status" class="form-control">
                        <option value="available">Available</option>
                        <option value="sold_out">Sold Out</option>
                        <option value="hidden">Hidden</option>
                    </select>
                </div>

                <button type="submit" class="btn-primary">Add Product</button>
            </form>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div id="editProductModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Product</h3>
                <span class="close-modal" onclick="closeModal('editProductModal')">&times;</span>
            </div>
            <form id="editProductForm" enctype="multipart/form-data">
                <input type="hidden" id="edit_product_id">

                <div class="product-info-display">
                    <p><strong>Product:</strong> <span id="edit_product_name"></span></p>
                    <p><strong>Price:</strong> <span id="edit_product_price"></span> UGX per <span id="edit_product_unit"></span></p>
                </div>

                <div class="form-group">
                    <label>Stock (optional)</label>
                    <input type="number" id="edit_stock" class="form-control" min="0" step="0.01">
                </div>

                <div class="form-group">
                    <label>Description (optional)</label>
                    <textarea id="edit_description" class="form-control" rows="4"></textarea>
                </div>

                <div class="form-group">
                    <label>Current Images</label>
                    <div id="edit_current_images" class="image-preview-grid"></div>
                </div>

                <div class="form-group">
                    <label>Add New Images (max 3 total)</label>
                    <div class="image-upload-container" onclick="document.getElementById('edit_new_images').click()">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p>Click to upload new images</p>
                        <small>JPG, PNG, GIF up to 5MB each</small>
                    </div>
                    <input type="file" id="edit_new_images" name="new_images[]" multiple accept="image/*" style="display: none;" onchange="previewNewImages(this)">
                    <div id="edit_new_image_preview" class="image-preview-grid"></div>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select id="edit_status" class="form-control">
                        <option value="available">Available</option>
                        <option value="sold_out">Sold Out</option>
                        <option value="hidden">Hidden</option>
                    </select>
                </div>

                <button type="submit" class="btn-primary">Update Product</button>
            </form>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        let currentProducts = [];
        let availableProducts = [];
        let removedImages = [];

        // Load products on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadProducts();
            loadAvailableProducts();
        });

        // Load farmer's products
        function loadProducts() {
            fetch('products.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_products'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentProducts = data.data;
                    displayProducts(currentProducts);
                } else {
                    showToast('Error loading products', 'error');
                }
            })
            .catch(error => {
                showToast('Error loading products', 'error');
            });
        }

        // Load available products for dropdown
        function loadAvailableProducts() {
            fetch('products.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_available_products'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    availableProducts = data.data;
                    populateProductDropdown(availableProducts);
                }
            })
            .catch(error => {
                console.error('Error loading available products:', error);
            });
        }

        // Populate product dropdown
        function populateProductDropdown(products) {
            const select = document.getElementById('add_product_id');
            if (products.length === 0) {
                select.innerHTML = '<option value="">No new products available</option>';
                return;
            }

            let html = '<option value="">Select a product</option>';
            products.forEach(product => {
                html += `<option value="${product.id}" data-price="${product.price}" data-unit="${product.unit}" data-category="${product.category}">${escapeHtml(product.name)} - ${product.price} UGX/${product.unit}</option>`;
            });
            select.innerHTML = html;

            // Add change event listener
            select.addEventListener('change', function() {
                const selected = this.options[this.selectedIndex];
                if (this.value) {
                    document.getElementById('selected_price').textContent = selected.dataset.price;
                    document.getElementById('selected_unit').textContent = selected.dataset.unit;
                    document.getElementById('selected_category').textContent = selected.dataset.category;
                    document.getElementById('selected_product_info').style.display = 'block';
                } else {
                    document.getElementById('selected_product_info').style.display = 'none';
                }
            });
        }

        // Display products in grid
        function displayProducts(products) {
            const container = document.getElementById('products-container');
            
            if (!products || products.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-box-open"></i>
                        <h3>No Products Yet</h3>
                        <p>Start by adding your first product to sell!</p>
                        <button class="btn-add" onclick="showAddProductModal()">
                            <i class="fas fa-plus"></i> Add Your First Product
                        </button>
                    </div>
                `;
                return;
            }

            let html = '<div class="products-grid">';
            
            products.forEach(product => {
                const images = product.images || [];
                const firstImage = images.length > 0 ? 
                    `<img src="uploads/product_images/${escapeHtml(images[0])}" alt="${escapeHtml(product.product_name)}">` : 
                    '<div class="no-image"><i class="fas fa-image"></i></div>';
                
                const thumbnails = images.map((img, index) => `
                    <div class="thumbnail ${index === 0 ? 'active' : ''}" onclick="changeMainImage(this, '${escapeHtml(img)}', event)">
                        <img src="uploads/product_images/${escapeHtml(img)}" alt="Thumbnail">
                    </div>
                `).join('');

                const stockDisplay = product.stock ? 
                    `<div class="product-stock"><i class="fas fa-boxes"></i> Stock: ${product.stock} ${product.unit}</div>` : 
                    '<div class="product-stock"><i class="fas fa-infinity"></i> Unlimited stock</div>';

                const description = product.description ? 
                    `<div class="product-description">${escapeHtml(product.description.substring(0, 100))}${product.description.length > 100 ? '...' : ''}</div>` : 
                    '';

                html += `
                    <div class="product-card" data-id="${product.id}">
                        <div class="product-gallery">
                            <div class="gallery-main" id="gallery-${product.id}">
                                ${firstImage}
                            </div>
                            ${images.length > 1 ? `
                                <div class="gallery-thumbnails">
                                    ${thumbnails}
                                </div>
                            ` : ''}
                            <span class="status-badge status-${product.status}">
                                ${product.status.replace('_', ' ')}
                            </span>
                        </div>
                        <div class="product-info">
                            <h3 class="product-title">${escapeHtml(product.product_name)}</h3>
                            <div class="product-category">${escapeHtml(product.category)}</div>
                            <div class="product-price">${Number(product.price).toLocaleString()} UGX <small>/ ${product.unit}</small></div>
                            ${stockDisplay}
                            ${description}
                            <div class="product-actions">
                                <button class="action-btn btn-edit" onclick="showEditProductModal(${product.id})">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                                <button class="action-btn btn-status" onclick="changeStatus(${product.id}, '${product.status}')">
                                    <i class="fas fa-eye${product.status === 'hidden' ? '-slash' : ''}"></i> 
                                    ${product.status === 'hidden' ? 'Show' : 'Hide'}
                                </button>
                                <button class="action-btn btn-delete" onclick="deleteProduct(${product.id})">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            container.innerHTML = html;
        }

        // Change main image in gallery
        function changeMainImage(thumbnail, imageSrc, event) {
            event.stopPropagation();
            const gallery = thumbnail.closest('.product-gallery').querySelector('.gallery-main img');
            if (gallery) {
                gallery.src = 'uploads/product_images/' + imageSrc;
                
                // Update active thumbnail
                const thumbnails = thumbnail.closest('.gallery-thumbnails').querySelectorAll('.thumbnail');
                thumbnails.forEach(t => t.classList.remove('active'));
                thumbnail.classList.add('active');
            }
        }

        // Show add product modal
        function showAddProductModal() {
            document.getElementById('addProductForm').reset();
            document.getElementById('add_image_preview').innerHTML = '';
            document.getElementById('selected_product_info').style.display = 'none';
            document.getElementById('addProductModal').style.display = 'block';
        }

        // Preview add images
        function previewAddImages(input) {
            const preview = document.getElementById('add_image_preview');
            preview.innerHTML = '';
            
            if (input.files) {
                for (let i = 0; i < input.files.length; i++) {
                    const file = input.files[i];
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        const div = document.createElement('div');
                        div.className = 'image-preview-item';
                        div.innerHTML = `
                            <img src="${e.target.result}" alt="Preview">
                            <button type="button" class="remove-image" onclick="removePreviewImage(this, ${i})">
                                <i class="fas fa-times"></i>
                            </button>
                        `;
                        preview.appendChild(div);
                    }
                    
                    reader.readAsDataURL(file);
                }
            }
        }

        // Show edit product modal
        function showEditProductModal(productId) {
            const product = currentProducts.find(p => p.id == productId);
            if (!product) return;

            document.getElementById('edit_product_id').value = product.id;
            document.getElementById('edit_product_name').textContent = product.product_name;
            document.getElementById('edit_product_price').textContent = product.price;
            document.getElementById('edit_product_unit').textContent = product.unit;
            document.getElementById('edit_stock').value = product.stock || '';
            document.getElementById('edit_description').value = product.description || '';
            document.getElementById('edit_status').value = product.status;

            // Display current images
            const images = product.images || [];
            const currentImagesDiv = document.getElementById('edit_current_images');
            currentImagesDiv.innerHTML = '';
            
            images.forEach((img, index) => {
                const div = document.createElement('div');
                div.className = 'image-preview-item';
                div.innerHTML = `
                    <img src="uploads/product_images/${escapeHtml(img)}" alt="Product">
                    <button type="button" class="remove-image" onclick="removeCurrentImage(this, '${escapeHtml(img)}')">
                        <i class="fas fa-times"></i>
                    </button>
                `;
                currentImagesDiv.appendChild(div);
            });

            document.getElementById('edit_new_image_preview').innerHTML = '';
            removedImages = [];
            document.getElementById('editProductModal').style.display = 'block';
        }

        // Remove current image
        function removeCurrentImage(btn, imageName) {
            if (confirm('Remove this image?')) {
                btn.closest('.image-preview-item').remove();
                removedImages.push(imageName);
            }
        }

        // Preview new images in edit modal
        function previewNewImages(input) {
            const preview = document.getElementById('edit_new_image_preview');
            preview.innerHTML = '';
            
            if (input.files) {
                for (let i = 0; i < input.files.length; i++) {
                    const file = input.files[i];
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        const div = document.createElement('div');
                        div.className = 'image-preview-item';
                        div.innerHTML = `
                            <img src="${e.target.result}" alt="Preview">
                            <button type="button" class="remove-image" onclick="this.closest('.image-preview-item').remove()">
                                <i class="fas fa-times"></i>
                            </button>
                        `;
                        preview.appendChild(div);
                    }
                    
                    reader.readAsDataURL(file);
                }
            }
        }

        // Add product form submit
        document.getElementById('addProductForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData();
            formData.append('action', 'add_product');
            formData.append('product_id', document.getElementById('add_product_id').value);
            formData.append('stock', document.getElementById('add_stock').value);
            formData.append('description', document.getElementById('add_description').value);
            formData.append('status', document.getElementById('add_status').value);

            const images = document.getElementById('add_images').files;
            for (let i = 0; i < images.length; i++) {
                formData.append('images[]', images[i]);
            }

            fetch('products.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeModal('addProductModal');
                    loadProducts();
                    loadAvailableProducts();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error adding product', 'error');
            });
        });

        // Edit product form submit
        document.getElementById('editProductForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData();
            formData.append('action', 'edit_product');
            formData.append('id', document.getElementById('edit_product_id').value);
            formData.append('stock', document.getElementById('edit_stock').value);
            formData.append('description', document.getElementById('edit_description').value);
            formData.append('status', document.getElementById('edit_status').value);
            formData.append('removed_images', JSON.stringify(removedImages));

            const newImages = document.getElementById('edit_new_images').files;
            for (let i = 0; i < newImages.length; i++) {
                formData.append('new_images[]', newImages[i]);
            }

            fetch('products.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeModal('editProductModal');
                    loadProducts();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error updating product', 'error');
            });
        });

        // Change product status
        function changeStatus(productId, currentStatus) {
            const newStatus = currentStatus === 'hidden' ? 'available' : 'hidden';
            
            if (!confirm(`Are you sure you want to ${newStatus === 'available' ? 'show' : 'hide'} this product?`)) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'update_status');
            formData.append('id', productId);
            formData.append('status', newStatus);

            fetch('products.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadProducts();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error updating status', 'error');
            });
        }

        // Delete product
        function deleteProduct(productId) {
            if (!confirm('Are you sure you want to delete this product? This action cannot be undone.')) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'delete_product');
            formData.append('id', productId);

            fetch('products.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadProducts();
                    loadAvailableProducts();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error deleting product', 'error');
            });
        }

        // Close modal
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Show toast notification
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i>
                <span>${message}</span>
            `;
            toast.style.display = 'flex';

            setTimeout(() => {
                toast.style.display = 'none';
            }, 3000);
        }

        // Escape HTML to prevent XSS
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>
</html>