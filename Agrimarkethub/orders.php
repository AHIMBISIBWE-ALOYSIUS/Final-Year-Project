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
        case 'get_orders':
            $status = isset($_POST['status']) ? $_POST['status'] : '';
            
            $query = "
                SELECT 
                    o.*,
                    u.username as buyer_name,
                    u.phone_number as buyer_phone,
                    u.email as buyer_email,
                    p.name as product_name,
                    p.price,
                    p.unit,
                    fp.image,
                    fp.description as product_description
                FROM orders o
                JOIN users u ON o.buyer_id = u.id
                JOIN products p ON o.product_id = p.id
                JOIN farmer_products fp ON o.farmer_product_id = fp.id
                WHERE o.farmer_id = ?
            ";
            
            $params = [$current_user['id']];
            
            if (!empty($status)) {
                $query .= " AND o.status = ?";
                $params[] = $status;
            }
            
            $query .= " ORDER BY o.created_at DESC";
            
            $orders = $auth->query($query, $params);
            
            // Process images
            if ($orders) {
                foreach ($orders as &$order) {
                    $images = json_decode($order['image'] ?? '[]', true) ?: [];
                    $order['product_image'] = !empty($images) ? 'uploads/product_images/' . $images[0] : null;
                }
            }
            
            echo json_encode(['success' => true, 'data' => $orders ?: []]);
            break;
            
        case 'update_order_status':
            $order_id = intval($_POST['order_id']);
            $status = $_POST['status'];
            
            $valid_statuses = ['pending', 'processing', 'ready_for_pickup', 'delivered', 'cancelled'];
            if (!in_array($status, $valid_statuses)) {
                echo json_encode(['success' => false, 'message' => 'Invalid status']);
                break;
            }
            
            $success = $auth->execute(
                "UPDATE orders SET status = ? WHERE id = ? AND farmer_id = ?",
                [$status, $order_id, $current_user['id']]
            );
            
            if ($success !== false) {
                echo json_encode(['success' => true, 'message' => 'Order status updated']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update status']);
            }
            break;
            
        case 'confirm_payment':
            $order_id = intval($_POST['order_id']);
            
            $success = $auth->execute(
                "UPDATE orders SET payment_status = 'paid' WHERE id = ? AND farmer_id = ?",
                [$order_id, $current_user['id']]
            );
            
            if ($success !== false) {
                echo json_encode(['success' => true, 'message' => 'Payment confirmed']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to confirm payment']);
            }
            break;
            
        case 'add_farmer_notes':
            $order_id = intval($_POST['order_id']);
            $notes = trim($_POST['notes']);
            
            $success = $auth->execute(
                "UPDATE orders SET farmer_notes = ? WHERE id = ? AND farmer_id = ?",
                [$notes, $order_id, $current_user['id']]
            );
            
            if ($success !== false) {
                echo json_encode(['success' => true, 'message' => 'Notes added']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to add notes']);
            }
            break;
    }
    exit();
}

$page_title = 'Orders';
include "includes/header.php";
?>

<style>
    /* Orders Page Styles */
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

    /* Status Filter */
    .status-filter {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .filter-btn {
        padding: 8px 15px;
        border: 2px solid #e0e0e0;
        border-radius: 30px;
        background: white;
        color: var(--medium-gray);
        font-weight: 600;
        font-size: 14px;
        cursor: pointer;
        transition: all 0.3s;
    }

    .filter-btn:hover {
        border-color: var(--primary-orange);
        color: var(--primary-orange);
    }

    .filter-btn.active {
        background: var(--primary-orange);
        border-color: var(--primary-orange);
        color: white;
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
        font-size: 18px;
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
        padding: 8px 15px;
        border-radius: 30px;
        font-size: 14px;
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

    /* Order Content */
    .order-content {
        display: flex;
        gap: 20px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }

    .product-image {
        width: 120px;
        height: 120px;
        border-radius: 10px;
        overflow: hidden;
        background: var(--light-gray);
        flex-shrink: 0;
    }

    .product-image img {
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
        font-size: 48px;
    }

    .order-details {
        flex: 1;
    }

    .product-name {
        font-size: 20px;
        font-weight: 700;
        color: var(--dark-gray);
        margin-bottom: 5px;
    }

    .buyer-info {
        display: flex;
        gap: 20px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .buyer-info-item {
        display: flex;
        align-items: center;
        gap: 5px;
        color: var(--medium-gray);
        font-size: 14px;
    }

    .buyer-info-item i {
        color: var(--primary-orange);
    }

    .order-meta {
        display: flex;
        gap: 20px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .meta-item {
        background: var(--light-gray);
        padding: 8px 15px;
        border-radius: 30px;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .meta-item i {
        color: var(--primary-orange);
    }

    .meta-item strong {
        color: var(--dark-gray);
        margin-right: 5px;
    }

    .order-notes {
        background: #fff3cd;
        padding: 15px;
        border-radius: 10px;
        margin: 15px 0;
        font-size: 14px;
        color: #856404;
    }

    .order-notes i {
        margin-right: 5px;
    }

    /* Order Actions */
    .order-actions {
        display: flex;
        gap: 15px;
        flex-wrap: wrap;
        padding-top: 15px;
        border-top: 1px solid var(--light-gray);
    }

    .action-btn {
        padding: 10px 20px;
        border: none;
        border-radius: 30px;
        font-weight: 600;
        font-size: 14px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 5px;
        transition: all 0.3s;
    }

    .btn-processing {
        background: #cce5ff;
        color: #004085;
    }

    .btn-processing:hover {
        background: #004085;
        color: white;
    }

    .btn-ready {
        background: #d4edda;
        color: #155724;
    }

    .btn-ready:hover {
        background: #155724;
        color: white;
    }

    .btn-delivered {
        background: #d1e7dd;
        color: #0f5132;
    }

    .btn-delivered:hover {
        background: #0f5132;
        color: white;
    }

    .btn-cancel {
        background: #f8d7da;
        color: #721c24;
    }

    .btn-cancel:hover {
        background: #721c24;
        color: white;
    }

    .btn-payment {
        background: #d4edda;
        color: #155724;
    }

    .btn-payment:hover:not(:disabled) {
        background: #155724;
        color: white;
    }

    .btn-payment:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .btn-notes {
        background: var(--light-gray);
        color: var(--medium-gray);
    }

    .btn-notes:hover {
        background: var(--medium-gray);
        color: white;
    }

    /* Notes Modal */
    .notes-modal {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        z-index: 1000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }

    .notes-modal-content {
        background: var(--white);
        border-radius: 20px;
        padding: 25px;
        max-width: 500px;
        width: 100%;
    }

    .notes-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .notes-modal-header h3 {
        font-size: 20px;
        color: var(--dark-gray);
    }

    .close-modal {
        font-size: 24px;
        cursor: pointer;
        color: var(--medium-gray);
    }

    .notes-textarea {
        width: 100%;
        padding: 15px;
        border: 2px solid #e0e0e0;
        border-radius: 10px;
        font-size: 14px;
        margin-bottom: 20px;
        resize: vertical;
        min-height: 120px;
    }

    .notes-textarea:focus {
        outline: none;
        border-color: var(--primary-orange);
    }

    .save-notes-btn {
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 15px;
        border-radius: 10px;
        font-weight: 600;
        width: 100%;
        cursor: pointer;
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
        .order-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .order-content {
            flex-direction: column;
        }

        .product-image {
            width: 100%;
            height: 200px;
        }

        .order-actions {
            flex-direction: column;
        }

        .action-btn {
            width: 100%;
            justify-content: center;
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
            <h1>Order Management</h1>
        </div>
        <div style="width: 24px;"></div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h2><i class="fas fa-truck"></i> Orders</h2>
            <div class="status-filter">
                <button class="filter-btn active" onclick="filterOrders('')">All</button>
                <button class="filter-btn" onclick="filterOrders('pending')">Pending</button>
                <button class="filter-btn" onclick="filterOrders('processing')">Processing</button>
                <button class="filter-btn" onclick="filterOrders('ready_for_pickup')">Ready</button>
                <button class="filter-btn" onclick="filterOrders('delivered')">Delivered</button>
            </div>
        </div>

        <!-- Orders Container -->
        <div id="orders-container">
            <div class="loading">
                <i class="fas fa-spinner"></i>
                <p>Loading orders...</p>
            </div>
        </div>
    </div>

    <!-- Notes Modal -->
    <div id="notesModal" class="notes-modal">
        <div class="notes-modal-content">
            <div class="notes-modal-header">
                <h3><i class="fas fa-edit"></i> Add Notes</h3>
                <span class="close-modal" onclick="closeNotesModal()">&times;</span>
            </div>
            <textarea id="order-notes" class="notes-textarea" placeholder="Add notes about this order (e.g., special instructions, delivery notes, etc.)"></textarea>
            <button class="save-notes-btn" onclick="saveNotes()">Save Notes</button>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        let currentOrders = [];
        let currentFilter = '';
        let selectedOrderId = null;

        // Load orders on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadOrders();
        });

        // Load orders
        function loadOrders() {
            const formData = new FormData();
            formData.append('action', 'get_orders');
            if (currentFilter) {
                formData.append('status', currentFilter);
            }

            fetch('orders.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentOrders = data.data;
                    displayOrders(currentOrders);
                } else {
                    showToast('Error loading orders', 'error');
                }
            })
            .catch(error => {
                showToast('Error loading orders', 'error');
            });
        }

        // Filter orders
        function filterOrders(status) {
            currentFilter = status;
            
            // Update active button
            document.querySelectorAll('.filter-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            loadOrders();
        }

        // Display orders
        function displayOrders(orders) {
            const container = document.getElementById('orders-container');
            
            if (!orders || orders.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-truck"></i>
                        <h3>No Orders Found</h3>
                        <p>${currentFilter ? `No ${currentFilter.replace('_', ' ')} orders` : 'You haven\'t received any orders yet'}</p>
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
                
                const date = new Date(order.created_at).toLocaleString();
                
                const buyerNotes = order.buyer_notes ? 
                    `<div class="order-notes">
                        <i class="fas fa-comment"></i>
                        <strong>Buyer Note:</strong> ${escapeHtml(order.buyer_notes)}
                    </div>` : '';

                const farmerNotes = order.farmer_notes ? 
                    `<div class="order-notes">
                        <i class="fas fa-user-check"></i>
                        <strong>Your Note:</strong> ${escapeHtml(order.farmer_notes)}
                    </div>` : '';

                html += `
                    <div class="order-card" data-id="${order.id}">
                        <div class="order-header">
                            <div>
                                <span class="order-number">${escapeHtml(order.order_number)}</span>
                                <div class="order-date">
                                    <i class="fas fa-calendar"></i> ${date}
                                </div>
                            </div>
                            <div style="display: flex; gap: 10px; align-items: center;">
                                <span class="payment-status ${paymentClass}">
                                    <i class="fas ${order.payment_status === 'paid' ? 'fa-check-circle' : 'fa-clock'}"></i>
                                    ${order.payment_status}
                                </span>
                                <span class="order-status ${statusClass}">
                                    ${order.status.replace('_', ' ')}
                                </span>
                            </div>
                        </div>

                        <div class="order-content">
                            <div class="product-image">
                                ${imageHtml}
                            </div>
                            <div class="order-details">
                                <h3 class="product-name">${escapeHtml(order.product_name)}</h3>
                                
                                <div class="buyer-info">
                                    <div class="buyer-info-item">
                                        <i class="fas fa-user"></i> ${escapeHtml(order.buyer_name)}
                                    </div>
                                    <div class="buyer-info-item">
                                        <i class="fas fa-phone"></i> ${escapeHtml(order.buyer_phone)}
                                    </div>
                                    <div class="buyer-info-item">
                                        <i class="fas fa-envelope"></i> ${escapeHtml(order.buyer_email)}
                                    </div>
                                </div>

                                <div class="order-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-shopping-bag"></i>
                                        <strong>Quantity:</strong> ${order.quantity} ${order.unit}
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-money-bill"></i>
                                        <strong>Total:</strong> ${Number(order.total_price).toLocaleString()} UGX
                                    </div>
                                </div>

                                ${buyerNotes}
                                ${farmerNotes}
                            </div>
                        </div>

                        <div class="order-actions">
                            ${getOrderActions(order)}
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            container.innerHTML = html;
        }

        // Get order actions based on status
        function getOrderActions(order) {
            let actions = '';

            // Status update buttons
            if (order.status === 'pending') {
                actions += `
                    <button class="action-btn btn-processing" onclick="updateOrderStatus(${order.id}, 'processing')">
                        <i class="fas fa-cog"></i> Start Processing
                    </button>
                `;
            }

            if (order.status === 'processing') {
                actions += `
                    <button class="action-btn btn-ready" onclick="updateOrderStatus(${order.id}, 'ready_for_pickup')">
                        <i class="fas fa-check-circle"></i> Ready for Pickup
                    </button>
                `;
            }

            if (order.status === 'ready_for_pickup') {
                actions += `
                    <button class="action-btn btn-delivered" onclick="updateOrderStatus(${order.id}, 'delivered')">
                        <i class="fas fa-truck"></i> Mark as Delivered
                    </button>
                `;
            }

            if (order.status !== 'delivered' && order.status !== 'cancelled') {
                actions += `
                    <button class="action-btn btn-cancel" onclick="updateOrderStatus(${order.id}, 'cancelled')">
                        <i class="fas fa-times"></i> Cancel Order
                    </button>
                `;
            }

            // Payment confirmation button
            if (order.payment_status !== 'paid') {
                actions += `
                    <button class="action-btn btn-payment" onclick="confirmPayment(${order.id})">
                        <i class="fas fa-money-bill-wave"></i> Confirm Payment
                    </button>
                `;
            }

            // Notes button
            actions += `
                <button class="action-btn btn-notes" onclick="openNotesModal(${order.id})">
                    <i class="fas fa-edit"></i> ${order.farmer_notes ? 'Edit Notes' : 'Add Notes'}
                </button>
            `;

            return actions;
        }

        // Update order status
        function updateOrderStatus(orderId, newStatus) {
            let message = '';
            switch(newStatus) {
                case 'processing':
                    message = 'Start processing this order?';
                    break;
                case 'ready_for_pickup':
                    message = 'Mark order as ready for pickup?';
                    break;
                case 'delivered':
                    message = 'Confirm order as delivered?';
                    break;
                case 'cancelled':
                    message = 'Cancel this order?';
                    break;
            }

            if (!confirm(message)) return;

            const formData = new FormData();
            formData.append('action', 'update_order_status');
            formData.append('order_id', orderId);
            formData.append('status', newStatus);

            fetch('orders.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadOrders();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error updating status', 'error');
            });
        }

        // Confirm payment
        function confirmPayment(orderId) {
            if (!confirm('Confirm that payment has been received?')) return;

            const formData = new FormData();
            formData.append('action', 'confirm_payment');
            formData.append('order_id', orderId);

            fetch('orders.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    loadOrders();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error confirming payment', 'error');
            });
        }

        // Open notes modal
        function openNotesModal(orderId) {
            selectedOrderId = orderId;
            const order = currentOrders.find(o => o.id == orderId);
            document.getElementById('order-notes').value = order ? (order.farmer_notes || '') : '';
            document.getElementById('notesModal').style.display = 'flex';
        }

        // Close notes modal
        function closeNotesModal() {
            document.getElementById('notesModal').style.display = 'none';
            selectedOrderId = null;
        }

        // Save notes
        function saveNotes() {
            if (!selectedOrderId) return;

            const notes = document.getElementById('order-notes').value;

            const formData = new FormData();
            formData.append('action', 'add_farmer_notes');
            formData.append('order_id', selectedOrderId);
            formData.append('notes', notes);

            fetch('orders.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeNotesModal();
                    loadOrders();
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error saving notes', 'error');
            });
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

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('notesModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>