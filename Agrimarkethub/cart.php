<?php
require_once 'config/auth.php';
$auth = new Auth();

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$current_user = $auth->getCurrentUser();

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'get_cart':
            $cart = $auth->query(
                "SELECT 
                    c.id as cart_id,
                    c.quantity as cart_quantity,
                    fp.id as farmer_product_id,
                    fp.image,
                    fp.description,
                    fp.stock,
                    fp.status as product_status,
                    p.id as product_id,
                    p.name as product_name,
                    p.price,
                    p.unit,
                    p.category,
                    u.id as farmer_id,
                    u.username as farmer_name,
                    u.phone_number as farmer_phone
                FROM cart c
                JOIN farmer_products fp ON c.farmer_product_id = fp.id
                JOIN products p ON fp.product_id = p.id
                JOIN users u ON fp.farmer_id = u.id
                WHERE c.user_id = ?
                ORDER BY c.created_at DESC",
                [$current_user['id']]
            );
            
            // Process images
            if ($cart) {
                foreach ($cart as &$item) {
                    $images = json_decode($item['image'] ?? '[]', true) ?: [];
                    $item['image'] = !empty($images) ? 'uploads/product_images/' . $images[0] : null;
                    $item['subtotal'] = $item['cart_quantity'] * $item['price'];
                    $item['has_stock'] = ($item['stock'] === null || $item['cart_quantity'] <= $item['stock']);
                }
            }
            
            echo json_encode(['success' => true, 'data' => $cart ?: []]);
            break;
            
        case 'get_orders':
            $orders = $auth->query(
                "SELECT 
                    o.*,
                    p.name as product_name,
                    p.price,
                    p.unit,
                    p.category,
                    fp.image,
                    fp.description as product_description,
                    u.username as farmer_name,
                    u.phone_number as farmer_phone
                FROM orders o
                JOIN farmer_products fp ON o.farmer_product_id = fp.id
                JOIN products p ON o.product_id = p.id
                JOIN users u ON o.farmer_id = u.id
                WHERE o.buyer_id = ?
                ORDER BY o.created_at DESC",
                [$current_user['id']]
            );
            
            // Process images
            if ($orders) {
                foreach ($orders as &$order) {
                    $images = json_decode($order['image'] ?? '[]', true) ?: [];
                    $order['product_image'] = !empty($images) ? 'uploads/product_images/' . $images[0] : null;
                    
                    // Format status for display
                    $order['status_text'] = ucwords(str_replace('_', ' ', $order['status']));
                    $order['payment_text'] = ucfirst($order['payment_status']);
                    
                    // Format date
                    $order['created_date'] = date('M d, Y', strtotime($order['created_at']));
                    $order['created_time'] = date('h:i A', strtotime($order['created_at']));
                }
            }
            
            echo json_encode(['success' => true, 'data' => $orders ?: []]);
            break;
            
        case 'get_cart_count':
            $count = $auth->query(
                "SELECT SUM(quantity) as total FROM cart WHERE user_id = ?",
                [$current_user['id']]
            );
            echo json_encode(['success' => true, 'count' => $count[0]['total'] ?? 0]);
            break;
            
        case 'update_quantity':
            $cart_id = intval($_POST['cart_id']);
            $quantity = floatval($_POST['quantity']);
            
            if ($quantity <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid quantity']);
                break;
            }
            
            // Check stock
            $product = $auth->query(
                "SELECT fp.stock FROM cart c
                 JOIN farmer_products fp ON c.farmer_product_id = fp.id
                 WHERE c.id = ? AND c.user_id = ?",
                [$cart_id, $current_user['id']]
            );
            
            if ($product && count($product) > 0 && $product[0]['stock'] !== null && $quantity > $product[0]['stock']) {
                echo json_encode(['success' => false, 'message' => 'Quantity exceeds available stock']);
                break;
            }
            
            $success = $auth->execute(
                "UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?",
                [$quantity, $cart_id, $current_user['id']]
            );
            
            if ($success !== false) {
                // Get updated cart total
                $total = $auth->query(
                    "SELECT SUM(c.quantity * p.price) as total 
                     FROM cart c
                     JOIN farmer_products fp ON c.farmer_product_id = fp.id
                     JOIN products p ON fp.product_id = p.id
                     WHERE c.user_id = ?",
                    [$current_user['id']]
                );
                
                echo json_encode([
                    'success' => true, 
                    'message' => 'Cart updated',
                    'total' => $total[0]['total'] ?? 0
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update cart']);
            }
            break;
            
        case 'remove_from_cart':
            $cart_id = intval($_POST['cart_id']);
            
            $success = $auth->execute(
                "DELETE FROM cart WHERE id = ? AND user_id = ?",
                [$cart_id, $current_user['id']]
            );
            
            if ($success !== false) {
                echo json_encode(['success' => true, 'message' => 'Item removed from cart']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to remove item']);
            }
            break;
            
        case 'clear_cart':
            $success = $auth->execute(
                "DELETE FROM cart WHERE user_id = ?",
                [$current_user['id']]
            );
            
            if ($success !== false) {
                echo json_encode(['success' => true, 'message' => 'Cart cleared']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to clear cart']);
            }
            break;
            
        case 'place_order':
            $items = isset($_POST['items']) ? json_decode($_POST['items'], true) : [];
            
            if (empty($items)) {
                echo json_encode(['success' => false, 'message' => 'No items selected']);
                break;
            }
            
            $errors = [];
            $successCount = 0;
            
            foreach ($items as $item) {
                // Get product details
                $product = $auth->query(
                    "SELECT 
                        fp.id as farmer_product_id,
                        fp.farmer_id,
                        fp.product_id,
                        fp.stock,
                        p.price,
                        p.name
                     FROM farmer_products fp
                     JOIN products p ON fp.product_id = p.id
                     WHERE fp.id = ? AND fp.status = 'available'",
                    [$item['farmer_product_id']]
                );
                
                if (!$product || count($product) == 0) {
                    $errors[] = "Product not found";
                    continue;
                }
                
                $product = $product[0];
                
                // Check stock
                if ($product['stock'] !== null && $item['quantity'] > $product['stock']) {
                    $errors[] = "Insufficient stock for " . $product['name'];
                    continue;
                }
                
                // Generate order number
                $order_number = 'ORD-' . date('Ymd') . '-' . strtoupper(uniqid());
                
                // Create order
                $success = $auth->execute(
                    "INSERT INTO orders (
                        order_number, buyer_id, farmer_id, product_id, 
                        farmer_product_id, quantity, total_price, status, payment_status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 'pending')",
                    [
                        $order_number,
                        $current_user['id'],
                        $product['farmer_id'],
                        $product['product_id'],
                        $product['farmer_product_id'],
                        $item['quantity'],
                        $item['quantity'] * $product['price']
                    ]
                );
                
                if ($success !== false) {
                    $successCount++;
                    
                    // Update stock if tracked
                    if ($product['stock'] !== null) {
                        $newStock = $product['stock'] - $item['quantity'];
                        $auth->execute(
                            "UPDATE farmer_products SET stock = ? WHERE id = ?",
                            [$newStock, $product['farmer_product_id']]
                        );
                    }
                    
                    // Remove from cart
                    $auth->execute(
                        "DELETE FROM cart WHERE id = ? AND user_id = ?",
                        [$item['cart_id'], $current_user['id']]
                    );
                } else {
                    $errors[] = "Failed to create order for " . $product['name'];
                }
            }
            
            if ($successCount > 0) {
                echo json_encode([
                    'success' => true,
                    'message' => "$successCount order(s) placed successfully",
                    'errors' => $errors
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Failed to place orders',
                    'errors' => $errors
                ]);
            }
            break;
    }
    exit();
}

$page_title = 'Shopping Cart';
include "includes/header.php";
?>

<style>
    /* Cart Page Styles */
    .main-content {
        flex: 1;
        padding: 20px;
        padding-bottom: 80px;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        flex-wrap: wrap;
        gap: 15px;
    }

    .page-header h2 {
        font-size: 24px;
        color: var(--dark-gray);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    /* Tabs */
    .tabs {
        display: flex;
        gap: 10px;
        margin-bottom: 20px;
        background: var(--white);
        padding: 10px;
        border-radius: 50px;
        box-shadow: var(--shadow);
    }

    .tab {
        flex: 1;
        padding: 12px;
        text-align: center;
        border-radius: 40px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s;
        color: var(--medium-gray);
    }

    .tab.active {
        background: var(--primary-orange);
        color: var(--white);
    }

    .tab i {
        margin-right: 8px;
    }

    /* Clear Cart Button */
    .clear-cart-btn {
        background: var(--danger);
        color: white;
        border: none;
        padding: 10px 15px;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 5px;
        transition: all 0.3s;
    }

    .clear-cart-btn:hover {
        background: #c82333;
    }

    /* Cart Items */
    .cart-items {
        display: flex;
        flex-direction: column;
        gap: 15px;
        margin-bottom: 20px;
    }

    .cart-item {
        background: var(--white);
        border-radius: 15px;
        padding: 15px;
        box-shadow: var(--shadow);
        display: flex;
        gap: 15px;
        position: relative;
    }

    .cart-item-image {
        width: 100px;
        height: 100px;
        border-radius: 10px;
        overflow: hidden;
        background: var(--light-gray);
        flex-shrink: 0;
    }

    .cart-item-image img {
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
        color: var(--medium-gray);
    }

    .no-image i {
        font-size: 32px;
    }

    .cart-item-details {
        flex: 1;
    }

    .cart-item-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 5px;
    }

    .cart-item-name {
        font-size: 18px;
        font-weight: 700;
        color: var(--dark-gray);
        text-decoration: none;
    }

    .cart-item-name:hover {
        color: var(--primary-orange);
    }

    .cart-item-category {
        font-size: 13px;
        color: var(--primary-orange);
        font-weight: 600;
        text-transform: capitalize;
        margin-bottom: 5px;
    }

    .cart-item-farmer {
        font-size: 13px;
        color: var(--medium-gray);
        display: flex;
        align-items: center;
        gap: 5px;
        margin-bottom: 5px;
    }

    .cart-item-farmer i {
        color: var(--primary-orange);
    }

    .cart-item-price {
        font-size: 20px;
        font-weight: 700;
        color: var(--primary-green);
        margin-bottom: 10px;
    }

    .cart-item-price small {
        font-size: 14px;
        font-weight: 400;
        color: var(--medium-gray);
    }

    .cart-item-actions {
        display: flex;
        align-items: center;
        gap: 15px;
        flex-wrap: wrap;
    }

    .quantity-control {
        display: flex;
        align-items: center;
        gap: 5px;
        background: var(--light-gray);
        border-radius: 30px;
        padding: 5px;
    }

    .quantity-btn {
        width: 35px;
        height: 35px;
        border: none;
        border-radius: 50%;
        background: white;
        color: var(--dark-gray);
        font-weight: 700;
        cursor: pointer;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .quantity-btn:hover:not(:disabled) {
        background: var(--primary-orange);
        color: white;
    }

    .quantity-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .quantity-input {
        width: 60px;
        text-align: center;
        border: none;
        background: transparent;
        font-weight: 600;
        font-size: 16px;
    }

    .quantity-input:focus {
        outline: none;
    }

    .item-subtotal {
        font-weight: 600;
        color: var(--primary-green);
        margin-left: auto;
    }

    .remove-item {
        color: var(--danger);
        cursor: pointer;
        padding: 5px;
        transition: all 0.3s;
    }

    .remove-item:hover {
        transform: scale(1.1);
    }

    .stock-warning {
        color: var(--danger);
        font-size: 12px;
        margin-top: 5px;
        display: flex;
        align-items: center;
        gap: 3px;
    }

    /* Cart Summary */
    .cart-summary {
        background: var(--white);
        border-radius: 15px;
        padding: 20px;
        box-shadow: var(--shadow);
        margin-top: 20px;
    }

    .summary-row {
        display: flex;
        justify-content: space-between;
        margin-bottom: 15px;
        padding: 10px 0;
        border-bottom: 1px solid var(--light-gray);
    }

    .summary-total {
        display: flex;
        justify-content: space-between;
        font-size: 20px;
        font-weight: 700;
        color: var(--dark-gray);
        margin-bottom: 20px;
    }

    .checkout-btn {
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 15px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 18px;
        cursor: pointer;
        width: 100%;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
    }

    .checkout-btn:hover:not(:disabled) {
        background: var(--light-orange);
    }

    .checkout-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    /* Orders Grid */
    .orders-grid {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .order-card {
        background: var(--white);
        border-radius: 15px;
        padding: 20px;
        box-shadow: var(--shadow);
    }

    .order-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 15px;
        border-bottom: 2px solid var(--light-gray);
        flex-wrap: wrap;
        gap: 10px;
    }

    .order-number {
        font-size: 16px;
        font-weight: 700;
        color: var(--primary-orange);
    }

    .order-date {
        color: var(--medium-gray);
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .order-status {
        padding: 5px 12px;
        border-radius: 30px;
        font-size: 13px;
        font-weight: 600;
        text-transform: capitalize;
    }

    .status-pending {
        background: #fff3cd;
        color: #856404;
    }

    .status-processing {
        background: #cce5ff;
        color: #004085;
    }

    .status-ready_for_pickup {
        background: #d4edda;
        color: #155724;
    }

    .status-delivered {
        background: #d1e7dd;
        color: #0f5132;
    }

    .status-cancelled {
        background: #f8d7da;
        color: #721c24;
    }

    .payment-status {
        padding: 5px 10px;
        border-radius: 15px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .payment-pending {
        background: #fff3cd;
        color: #856404;
    }

    .payment-paid {
        background: #d4edda;
        color: #155724;
    }

    .order-content {
        display: flex;
        gap: 20px;
        flex-wrap: wrap;
    }

    .order-product-image {
        width: 100px;
        height: 100px;
        border-radius: 10px;
        overflow: hidden;
        background: var(--light-gray);
        flex-shrink: 0;
    }

    .order-product-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .order-details {
        flex: 1;
    }

    .order-product-name {
        font-size: 18px;
        font-weight: 700;
        color: var(--dark-gray);
        margin-bottom: 5px;
    }

    .order-farmer-info {
        font-size: 14px;
        color: var(--medium-gray);
        display: flex;
        align-items: center;
        gap: 5px;
        margin-bottom: 10px;
    }

    .order-farmer-info i {
        color: var(--primary-orange);
    }

    .order-meta {
        display: flex;
        gap: 20px;
        margin-bottom: 10px;
        flex-wrap: wrap;
    }

    .meta-item {
        background: var(--light-gray);
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 13px;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .meta-item i {
        color: var(--primary-orange);
    }

    .order-notes {
        background: #fff3cd;
        padding: 12px;
        border-radius: 10px;
        margin-top: 15px;
        font-size: 14px;
        color: #856404;
        display: flex;
        align-items: flex-start;
        gap: 8px;
    }

    .order-notes i {
        margin-top: 2px;
    }

    .farmer-notes {
        background: #e8f5e9;
        color: #2e7d32;
        margin-top: 10px;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 50px 20px;
        background: var(--white);
        border-radius: 15px;
        box-shadow: var(--shadow);
    }

    .empty-state i {
        font-size: 64px;
        color: var(--medium-gray);
        margin-bottom: 20px;
    }

    .empty-state h3 {
        font-size: 24px;
        color: var(--dark-gray);
        margin-bottom: 10px;
    }

    .empty-state p {
        color: var(--medium-gray);
        margin-bottom: 20px;
    }

    .shop-now-btn {
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 15px 30px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 16px;
        cursor: pointer;
        transition: all 0.3s;
        text-decoration: none;
        display: inline-block;
    }

    .shop-now-btn:hover {
        background: var(--light-orange);
        transform: scale(1.05);
    }

    /* Checkbox */
    .item-checkbox {
        margin-right: 10px;
    }

    .item-checkbox input[type="checkbox"] {
        width: 20px;
        height: 20px;
        cursor: pointer;
        accent-color: var(--primary-orange);
    }

    /* Loading */
    .loading {
        text-align: center;
        padding: 50px;
    }

    .loading i {
        font-size: 40px;
        color: var(--primary-orange);
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    /* Toast */
    .toast {
        position: fixed;
        top: 20px;
        right: 20px;
        background: var(--white);
        padding: 15px 20px;
        border-radius: 10px;
        box-shadow: var(--shadow);
        display: flex;
        align-items: center;
        gap: 10px;
        z-index: 1001;
        animation: slideIn 0.3s ease;
        max-width: 350px;
    }

    .toast.success { border-left: 4px solid var(--success); }
    .toast.error { border-left: 4px solid var(--danger); }
    .toast.info { border-left: 4px solid var(--primary-orange); }

    .toast i {
        font-size: 20px;
    }

    .toast.success i { color: var(--success); }
    .toast.error i { color: var(--danger); }
    .toast.info i { color: var(--primary-orange); }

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

    /* Responsive */
    @media (max-width: 768px) {
        .cart-item {
            flex-direction: column;
        }

        .cart-item-image {
            width: 100%;
            height: 150px;
        }

        .cart-item-actions {
            flex-wrap: wrap;
        }

        .item-subtotal {
            margin-left: 0;
            width: 100%;
            text-align: right;
        }

        .order-content {
            flex-direction: column;
        }

        .order-product-image {
            width: 100%;
            height: 150px;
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
            <h1>My Cart & Orders</h1>
        </div>
        <div style="width: 24px;"></div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h2><i class="fas fa-shopping-cart"></i> Shopping</h2>
            <button class="clear-cart-btn" onclick="clearCart()" id="clearCartBtn" style="display: none;">
                <i class="fas fa-trash"></i> Clear Cart
            </button>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <div class="tab active" onclick="switchTab('cart')" id="tab-cart">
                <i class="fas fa-shopping-cart"></i> Cart
            </div>
            <div class="tab" onclick="switchTab('orders')" id="tab-orders">
                <i class="fas fa-truck"></i> My Orders
            </div>
        </div>

        <!-- Cart Tab Content -->
        <div id="cart-content" style="display: block;">
            <div id="cart-container">
                <div class="loading">
                    <i class="fas fa-spinner"></i>
                    <p>Loading your cart...</p>
                </div>
            </div>
        </div>

        <!-- Orders Tab Content -->
        <div id="orders-content" style="display: none;">
            <div id="orders-container">
                <div class="loading">
                    <i class="fas fa-spinner"></i>
                    <p>Loading your orders...</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        let cartItems = [];
        let orders = [];
        let selectedItems = new Set();

        // Load on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadCart();
            loadOrders();
        });

        // Tab switching
        function switchTab(tab) {
            document.getElementById('tab-cart').classList.remove('active');
            document.getElementById('tab-orders').classList.remove('active');
            
            if (tab === 'cart') {
                document.getElementById('tab-cart').classList.add('active');
                document.getElementById('cart-content').style.display = 'block';
                document.getElementById('orders-content').style.display = 'none';
                loadCart();
            } else {
                document.getElementById('tab-orders').classList.add('active');
                document.getElementById('cart-content').style.display = 'none';
                document.getElementById('orders-content').style.display = 'block';
                loadOrders();
            }
        }

        // Load cart items
        function loadCart() {
            fetch('cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_cart'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    cartItems = data.data;
                    displayCart(cartItems);
                } else {
                    showToast('Error loading cart', 'error');
                }
            })
            .catch(error => {
                showToast('Error loading cart', 'error');
            });
        }

        // Load orders
        function loadOrders() {
            fetch('cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_orders'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    orders = data.data;
                    displayOrders(orders);
                } else {
                    showToast('Error loading orders', 'error');
                }
            })
            .catch(error => {
                showToast('Error loading orders', 'error');
            });
        }

        // Display cart items
        function displayCart(items) {
            const container = document.getElementById('cart-container');
            const clearBtn = document.getElementById('clearCartBtn');
            
            if (!items || items.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-shopping-cart"></i>
                        <h3>Your Cart is Empty</h3>
                        <p>Looks like you haven't added any products yet</p>
                        <a href="index.php" class="shop-now-btn">
                            <i class="fas fa-store"></i> Shop Now
                        </a>
                    </div>
                `;
                clearBtn.style.display = 'none';
                return;
            }

            clearBtn.style.display = 'flex';
            selectedItems.clear();

            let html = '<div class="cart-items">';
            let total = 0;
            
            items.forEach(item => {
                const imageHtml = item.image ? 
                    `<img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.product_name)}">` : 
                    '<div class="no-image"><i class="fas fa-image"></i></div>';
                
                const stockWarning = !item.has_stock ? 
                    `<div class="stock-warning">
                        <i class="fas fa-exclamation-circle"></i>
                        Only ${item.stock} available in stock
                    </div>` : '';

                const subtotal = item.subtotal;
                total += subtotal;

                html += `
                    <div class="cart-item" data-id="${item.cart_id}">
                        <div class="item-checkbox">
                            <input type="checkbox" id="select-${item.cart_id}" onchange="toggleSelectItem(${item.cart_id})" ${item.has_stock ? '' : 'disabled'}>
                        </div>
                        <div class="cart-item-image">
                            ${imageHtml}
                        </div>
                        <div class="cart-item-details">
                            <div class="cart-item-header">
                                <span class="cart-item-name">
                                    ${escapeHtml(item.product_name)}
                                </span>
                                <i class="fas fa-times remove-item" onclick="removeFromCart(${item.cart_id})"></i>
                            </div>
                            <div class="cart-item-category">
                                <i class="fas fa-tag"></i> ${escapeHtml(item.category)}
                            </div>
                            <div class="cart-item-farmer">
                                <i class="fas fa-user"></i> ${escapeHtml(item.farmer_name)}
                                <i class="fas fa-phone" style="margin-left: 10px;"></i> ${escapeHtml(item.farmer_phone)}
                            </div>
                            <div class="cart-item-price">
                                ${Number(item.price).toLocaleString()} UGX 
                                <small>/ ${item.unit}</small>
                            </div>
                            <div class="cart-item-actions">
                                <div class="quantity-control">
                                    <button class="quantity-btn" onclick="updateQuantity(${item.cart_id}, ${item.cart_quantity - 1})" ${item.cart_quantity <= 1 ? 'disabled' : ''}>
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <input type="number" class="quantity-input" value="${item.cart_quantity}" min="1" ${item.stock ? `max="${item.stock}"` : ''} onchange="updateQuantity(${item.cart_id}, this.value)">
                                    <button class="quantity-btn" onclick="updateQuantity(${item.cart_id}, ${item.cart_quantity + 1})" ${item.stock && item.cart_quantity >= item.stock ? 'disabled' : ''}>
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                                <span class="item-subtotal">
                                    Subtotal: ${Number(subtotal).toLocaleString()} UGX
                                </span>
                            </div>
                            ${stockWarning}
                        </div>
                    </div>
                `;
            });

            html += '</div>';

            // Add summary section
            html += `
                <div class="cart-summary">
                    <div class="summary-row">
                        <span>Selected Items:</span>
                        <span id="selected-count">0</span>
                    </div>
                    <div class="summary-row">
                        <span>Selected Subtotal:</span>
                        <span id="selected-subtotal">0 UGX</span>
                    </div>
                    <div class="summary-total">
                        <span>Total (All Items):</span>
                        <span id="cart-total">${Number(total).toLocaleString()} UGX</span>
                    </div>
                    <button class="checkout-btn" onclick="checkout()" id="checkoutBtn" disabled>
                        <i class="fas fa-check-circle"></i> Place Order
                    </button>
                </div>
            `;

            container.innerHTML = html;
        }

        // Display orders
        function displayOrders(orders) {
            const container = document.getElementById('orders-container');
            
            if (!orders || orders.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-truck"></i>
                        <h3>No Orders Yet</h3>
                        <p>Start shopping to place your first order!</p>
                        <a href="index.php" class="shop-now-btn">
                            <i class="fas fa-store"></i> Shop Now
                        </a>
                    </div>
                `;
                return;
            }

            let html = '<div class="orders-grid">';
            
            orders.forEach(order => {
                const statusClass = `status-${order.status}`;
                const paymentClass = `payment-${order.payment_status}`;
                
                const imageHtml = order.product_image ? 
                    `<img src="${escapeHtml(order.product_image)}" alt="${escapeHtml(order.product_name)}">` : 
                    '<div class="no-image"><i class="fas fa-image"></i></div>';

                const buyerNotes = order.buyer_notes ? 
                    `<div class="order-notes">
                        <i class="fas fa-comment"></i>
                        <strong>Your Note:</strong> ${escapeHtml(order.buyer_notes)}
                    </div>` : '';

                const farmerNotes = order.farmer_notes ? 
                    `<div class="order-notes farmer-notes">
                        <i class="fas fa-user-check"></i>
                        <strong>Farmer's Note:</strong> ${escapeHtml(order.farmer_notes)}
                    </div>` : '';

                html += `
                    <div class="order-card">
                        <div class="order-header">
                            <div>
                                <span class="order-number">${escapeHtml(order.order_number)}</span>
                                <div class="order-date">
                                    <i class="fas fa-calendar"></i> ${order.created_date} at ${order.created_time}
                                </div>
                            </div>
                            <div style="display: flex; gap: 10px; align-items: center;">
                                <span class="payment-status ${paymentClass}">
                                    <i class="fas ${order.payment_status === 'paid' ? 'fa-check-circle' : 'fa-clock'}"></i>
                                    ${order.payment_text}
                                </span>
                                <span class="order-status ${statusClass}">
                                    ${order.status_text}
                                </span>
                            </div>
                        </div>

                        <div class="order-content">
                            <div class="order-product-image">
                                ${imageHtml}
                            </div>
                            <div class="order-details">
                                <h3 class="order-product-name">${escapeHtml(order.product_name)}</h3>
                                <div class="order-farmer-info">
                                    <i class="fas fa-user"></i> Farmer: ${escapeHtml(order.farmer_name)}
                                    <i class="fas fa-phone" style="margin-left: 15px;"></i> ${escapeHtml(order.farmer_phone)}
                                </div>
                                
                                <div class="order-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-shopping-bag"></i>
                                        Quantity: ${order.quantity} ${order.unit}
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-money-bill"></i>
                                        Total: ${Number(order.total_price).toLocaleString()} UGX
                                    </div>
                                </div>

                                ${buyerNotes}
                                ${farmerNotes}
                            </div>
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            container.innerHTML = html;
        }

        // Toggle item selection
        function toggleSelectItem(cartId) {
            if (selectedItems.has(cartId)) {
                selectedItems.delete(cartId);
            } else {
                selectedItems.add(cartId);
            }
            updateSelectedSummary();
        }

        // Update selected items summary
        function updateSelectedSummary() {
            const selectedCount = document.getElementById('selected-count');
            const selectedSubtotal = document.getElementById('selected-subtotal');
            const checkoutBtn = document.getElementById('checkoutBtn');
            
            let count = 0;
            let subtotal = 0;
            
            cartItems.forEach(item => {
                if (selectedItems.has(item.cart_id)) {
                    count++;
                    subtotal += item.subtotal;
                }
            });
            
            selectedCount.textContent = count;
            selectedSubtotal.textContent = Number(subtotal).toLocaleString() + ' UGX';
            checkoutBtn.disabled = count === 0;
        }

        // Update quantity
        function updateQuantity(cartId, newQuantity) {
            newQuantity = parseInt(newQuantity);
            if (isNaN(newQuantity) || newQuantity < 1) return;

            const item = cartItems.find(i => i.cart_id === cartId);
            if (item && item.stock && newQuantity > item.stock) {
                showToast(`Only ${item.stock} available in stock`, 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'update_quantity');
            formData.append('cart_id', cartId);
            formData.append('quantity', newQuantity);

            fetch('cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadCart(); // Reload cart to update all values
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error updating cart', 'error');
            });
        }

        // Remove from cart
        function removeFromCart(cartId) {
            if (!confirm('Remove this item from cart?')) return;

            const formData = new FormData();
            formData.append('action', 'remove_from_cart');
            formData.append('cart_id', cartId);

            fetch('cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadCart();
                    updateCartBadge();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error removing item', 'error');
            });
        }

        // Clear cart
        function clearCart() {
            if (!confirm('Are you sure you want to clear your cart?')) return;

            const formData = new FormData();
            formData.append('action', 'clear_cart');

            fetch('cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadCart();
                    updateCartBadge();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error clearing cart', 'error');
            });
        }

        // Checkout / Place order
        function checkout() {
            if (selectedItems.size === 0) {
                showToast('Please select items to order', 'error');
                return;
            }

            if (!confirm('Place order for selected items?')) return;

            const items = [];
            cartItems.forEach(item => {
                if (selectedItems.has(item.cart_id)) {
                    items.push({
                        cart_id: item.cart_id,
                        farmer_product_id: item.farmer_product_id,
                        quantity: item.cart_quantity
                    });
                }
            });

            const formData = new FormData();
            formData.append('action', 'place_order');
            formData.append('items', JSON.stringify(items));

            fetch('cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    if (data.errors && data.errors.length > 0) {
                        data.errors.forEach(error => showToast(error, 'error'));
                    }
                    loadCart();
                    loadOrders(); // Reload orders to show the new ones
                    updateCartBadge();
                    
                    // Switch to orders tab after successful order
                    setTimeout(() => {
                        switchTab('orders');
                    }, 2000);
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error placing order', 'error');
            });
        }

        // Update cart badge in header
        function updateCartBadge() {
            const badge = document.getElementById('cart-badge');
            if (badge) {
                const count = cartItems.reduce((sum, item) => sum + item.cart_quantity, 0);
                badge.textContent = count;
                badge.style.display = count > 0 ? 'block' : 'none';
            }
        }

        // Show toast notification
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i>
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
    </script>
</body>
</html>