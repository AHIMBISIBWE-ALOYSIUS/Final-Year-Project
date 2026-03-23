<?php
require_once 'config/auth.php';
$auth = new Auth();
$current_user = $auth->isLoggedIn() ? $auth->getCurrentUser() : null;

// Get farmer ID from URL
$farmer_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$farmer_id) {
    header("Location: farmers.php");
    exit();
}

// Get farmer details
$pdo = $auth->getConnection();

// Get farmer info with stats
$farmerStmt = $pdo->prepare("
    SELECT 
        u.id,
        u.username,
        u.email,
        u.phone_number,
        u.profile_picture,
        u.created_at,
        u.last_login,
        COUNT(DISTINCT fp.id) as product_count,
        COUNT(DISTINCT o.id) as order_count,
        COALESCE(SUM(o.total_price), 0) as total_sales
    FROM users u
    LEFT JOIN farmer_products fp ON u.id = fp.farmer_id AND fp.status = 'available'
    LEFT JOIN orders o ON u.id = o.farmer_id
    WHERE u.id = ? AND u.user_type = 'farmer' AND u.is_active = 1
    GROUP BY u.id
");

$farmerStmt->execute([$farmer_id]);
$farmer = $farmerStmt->fetch(PDO::FETCH_ASSOC);

if (!$farmer) {
    header("Location: farmers.php");
    exit();
}

// Get farmer's products
$productsStmt = $pdo->prepare("
    SELECT 
        fp.id as farmer_product_id,
        p.id as product_id,
        p.name as product_name,
        p.price,
        p.unit,
        p.category,
        fp.image,
        fp.description,
        fp.stock,
        fp.status as product_status,
        fp.created_at
    FROM farmer_products fp
    JOIN products p ON fp.product_id = p.id
    WHERE fp.farmer_id = ? AND fp.status = 'available'
    ORDER BY fp.created_at DESC
");

$productsStmt->execute([$farmer_id]);
$products = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

// Process product images - fix: avoid reference issues by creating new array
$processedProducts = [];
foreach ($products as $product) {
    $images = json_decode($product['image'] ?? '[]', true) ?: [];
    $product['image'] = !empty($images) ? 'uploads/product_images/' . $images[0] : null;
    $product['has_stock'] = ($product['stock'] === null || $product['stock'] > 0);
    $processedProducts[] = $product;
}
$products = $processedProducts;

// Get farmer's recent reviews/orders
$reviewsStmt = $pdo->prepare("
    SELECT 
        o.*,
        u.username as buyer_name,
        p.name as product_name
    FROM orders o
    JOIN users u ON o.buyer_id = u.id
    JOIN products p ON o.product_id = p.id
    WHERE o.farmer_id = ? AND o.status = 'delivered'
    ORDER BY o.created_at DESC
    LIMIT 10
");

$reviewsStmt->execute([$farmer_id]);
$reviews = $reviewsStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = $farmer['username'] . ' - Farmer Profile';
include "includes/header.php";
?>

<style>
    /* Farmer Profile Styles */
    .main-content {
        flex: 1;
        padding: 15px;
        padding-bottom: 70px;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
    }

    /* Profile Header */
    .profile-header {
        background: var(--white);
        border-radius: 18px;
        overflow: hidden;
        box-shadow: var(--shadow);
        margin-bottom: 20px;
        position: relative;
    }

    .profile-cover {
        height: 100px;
        background: linear-gradient(135deg, var(--primary-green), var(--primary-orange));
    }

    .profile-avatar {
        width: 100px;
        height: 100px;
        border-radius: 50%;
        border: 4px solid var(--white);
        background: var(--white);
        overflow: hidden;
        box-shadow: var(--shadow);
        margin: -50px auto 0 20px;
    }

    .profile-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .profile-info {
        padding: 10px 20px 20px;
    }

    .profile-name-section {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 10px;
    }

    .profile-name {
        font-size: 22px;
        font-weight: 700;
        color: var(--dark-gray);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .profile-name i {
        color: var(--primary-orange);
        font-size: 20px;
    }

    .profile-badge {
        background: var(--soft-green);
        color: var(--primary-green);
        padding: 5px 12px;
        border-radius: 25px;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .profile-stats {
        display: flex;
        gap: 20px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .profile-stat-item {
        text-align: center;
    }

    .profile-stat-value {
        font-size: 20px;
        font-weight: 700;
        color: var(--primary-green);
    }

    .profile-stat-label {
        font-size: 12px;
        color: var(--medium-gray);
    }

    .profile-contact {
        display: flex;
        gap: 15px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }

    .contact-item {
        display: flex;
        align-items: center;
        gap: 6px;
        color: var(--medium-gray);
        font-size: 13px;
    }

    .contact-item i {
        color: var(--primary-orange);
        width: 18px;
        font-size: 13px;
    }

    .profile-joined {
        font-size: 12px;
        color: var(--medium-gray);
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* Products Section */
    .section-title {
        font-size: 18px;
        color: var(--dark-gray);
        margin: 25px 0 15px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .products-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 12px;
    }

    @media (min-width: 480px) {
        .products-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (min-width: 768px) {
        .products-grid {
            grid-template-columns: repeat(3, 1fr);
        }
    }

    .product-card {
        background: var(--white);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: var(--shadow);
        transition: transform 0.2s;
        border: 1px solid rgba(0,0,0,0.05);
    }

    .product-card:active {
        transform: scale(0.98);
    }

    .product-image {
        height: 140px;
        background: var(--light-gray);
        position: relative;
        overflow: hidden;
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
        font-size: 40px;
    }

    .stock-badge {
        position: absolute;
        top: 8px;
        right: 8px;
        padding: 4px 8px;
        border-radius: 16px;
        font-size: 10px;
        font-weight: 600;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .in-stock {
        background: var(--soft-green);
        color: var(--primary-green);
    }

    .out-of-stock {
        background: #ffebee;
        color: var(--danger);
    }

    .product-info {
        padding: 12px;
    }

    .product-name {
        font-size: 15px;
        font-weight: 700;
        color: var(--dark-gray);
        margin-bottom: 3px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .product-category {
        color: var(--primary-orange);
        font-size: 11px;
        font-weight: 600;
        text-transform: capitalize;
        margin-bottom: 5px;
    }

    .product-price {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-green);
        margin-bottom: 8px;
    }

    .product-price small {
        font-size: 11px;
        font-weight: 400;
        color: var(--medium-gray);
    }

    .product-description {
        font-size: 12px;
        color: var(--medium-gray);
        margin-bottom: 10px;
        line-height: 1.4;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .add-to-cart-btn {
        width: 100%;
        padding: 8px;
        background: var(--primary-orange);
        color: white;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        font-size: 12px;
        cursor: pointer;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
    }

    .add-to-cart-btn:hover:not(:disabled) {
        background: var(--light-orange);
    }

    .add-to-cart-btn:disabled {
        background: var(--light-gray);
        cursor: not-allowed;
    }

    .add-to-cart-btn i {
        font-size: 12px;
    }

    /* Reviews Section */
    .reviews-section {
        background: var(--white);
        border-radius: 16px;
        padding: 15px;
        box-shadow: var(--shadow);
        margin-top: 25px;
    }

    .review-item {
        padding: 12px 0;
        border-bottom: 1px solid var(--light-gray);
    }

    .review-item:last-child {
        border-bottom: none;
    }

    .review-header {
        display: flex;
        justify-content: space-between;
        margin-bottom: 5px;
    }

    .review-buyer {
        font-weight: 600;
        color: var(--dark-gray);
        font-size: 13px;
    }

    .review-date {
        font-size: 11px;
        color: var(--medium-gray);
    }

    .review-product {
        font-size: 12px;
        color: var(--primary-orange);
        margin-bottom: 5px;
    }

    .review-comment {
        font-size: 12px;
        color: var(--medium-gray);
        line-height: 1.4;
    }

    .no-reviews {
        text-align: center;
        padding: 20px;
        color: var(--medium-gray);
        font-size: 13px;
    }

    .no-reviews i {
        font-size: 32px;
        margin-bottom: 10px;
        display: block;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 30px 15px;
        background: var(--white);
        border-radius: 16px;
        box-shadow: var(--shadow);
    }

    .empty-state i {
        font-size: 48px;
        color: var(--medium-gray);
        margin-bottom: 10px;
    }

    .empty-state h3 {
        font-size: 18px;
        color: var(--dark-gray);
        margin-bottom: 5px;
    }

    .empty-state p {
        color: var(--medium-gray);
        font-size: 13px;
    }

    /* Toast */
    .toast {
        position: fixed;
        top: 15px;
        right: 15px;
        background: var(--white);
        padding: 12px 15px;
        border-radius: 8px;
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
    @media (min-width: 768px) {
        .profile-cover {
            height: 150px;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            margin-top: -60px;
            margin-left: 30px;
        }

        .profile-name {
            font-size: 28px;
        }

        .profile-stat-value {
            font-size: 24px;
        }

        .products-grid {
            gap: 20px;
        }

        .product-image {
            height: 160px;
        }
    }
</style>
</head>
<body>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Profile Header -->
        <div class="profile-header">
            <div class="profile-cover"></div>
            <div class="profile-avatar">
                <img src="<?php 
                    $profile_pic = $farmer['profile_picture'] && $farmer['profile_picture'] !== 'default.jpg' 
                        ? 'uploads/profile_pictures/' . $farmer['profile_picture'] 
                        : 'assets/default-avatar.png'; 
                    echo htmlspecialchars($profile_pic);
                ?>" alt="<?php echo htmlspecialchars($farmer['username']); ?>">
            </div>
            <div class="profile-info">
                <div class="profile-name-section">
                    <div class="profile-name">
                        <?php echo htmlspecialchars($farmer['username']); ?>
                        <i class="fas fa-check-circle" title="Verified Farmer"></i>
                    </div>
                    <span class="profile-badge">
                        <i class="fas fa-tractor"></i> Farmer
                    </span>
                </div>

                <div class="profile-stats">
                    <div class="profile-stat-item">
                        <div class="profile-stat-value"><?php echo $farmer['product_count'] ?? 0; ?></div>
                        <div class="profile-stat-label">Products</div>
                    </div>
                    <div class="profile-stat-item">
                        <div class="profile-stat-value"><?php echo $farmer['order_count'] ?? 0; ?></div>
                        <div class="profile-stat-label">Orders</div>
                    </div>
                    <div class="profile-stat-item">
                        <div class="profile-stat-value"><?php echo number_format($farmer['total_sales'] ?? 0); ?></div>
                        <div class="profile-stat-label">UGX Sales</div>
                    </div>
                </div>

                <div class="profile-contact">
                    <div class="contact-item">
                        <i class="fas fa-phone"></i> <?php echo htmlspecialchars($farmer['phone_number']); ?>
                    </div>
                    <div class="contact-item">
                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($farmer['email'] ?? 'No email'); ?>
                    </div>
                </div>

                <div class="profile-joined">
                    <i class="fas fa-calendar-alt"></i> Member since <?php echo date('F Y', strtotime($farmer['created_at'])); ?>
                </div>
            </div>
        </div>

        <!-- Products Section -->
        <h3 class="section-title">
            <i class="fas fa-box"></i> Products by <?php echo htmlspecialchars($farmer['username']); ?>
        </h3>

        <div id="products-container">
            <?php if (empty($products)): ?>
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <h3>No Products Available</h3>
                    <p>This farmer hasn't listed any products yet.</p>
                </div>
            <?php else: ?>
                <div class="products-grid">
                    <?php foreach ($products as $product): ?>
                        <div class="product-card">
                            <div class="product-image">
                                <?php if ($product['image']): ?>
                                    <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['product_name']); ?>">
                                <?php else: ?>
                                    <div class="no-image"><i class="fas fa-image"></i></div>
                                <?php endif; ?>
                                <span class="stock-badge <?php echo $product['has_stock'] ? 'in-stock' : 'out-of-stock'; ?>">
                                    <?php echo $product['has_stock'] ? 'In Stock' : 'Out of Stock'; ?>
                                </span>
                            </div>
                            <div class="product-info">
                                <h4 class="product-name"><?php echo htmlspecialchars($product['product_name']); ?></h4>
                                <div class="product-category"><?php echo htmlspecialchars($product['category']); ?></div>
                                <div class="product-price">
                                    <?php echo number_format($product['price']); ?> UGX 
                                    <small>/ <?php echo $product['unit']; ?></small>
                                </div>
                                <?php if ($product['description']): ?>
                                    <div class="product-description">
                                        <?php echo htmlspecialchars(substr($product['description'], 0, 100)) . (strlen($product['description']) > 100 ? '...' : ''); ?>
                                    </div>
                                <?php endif; ?>
                                <button class="add-to-cart-btn" 
                                    onclick="addToCart(<?php echo $product['farmer_product_id']; ?>, this)"
                                    <?php echo !$product['has_stock'] ? 'disabled' : ''; ?>>
                                    <i class="fas fa-cart-plus"></i> Add to Cart
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Reviews Section -->
        <div class="reviews-section">
            <h3 style="margin-bottom: 12px; font-size: 16px;"><i class="fas fa-star"></i> Recent Orders</h3>
            <?php if (empty($reviews)): ?>
                <div class="no-reviews">
                    <i class="fas fa-comment"></i>
                    <p>No order history yet</p>
                </div>
            <?php else: ?>
                <?php foreach ($reviews as $review): ?>
                    <div class="review-item">
                        <div class="review-header">
                            <span class="review-buyer"><?php echo htmlspecialchars($review['buyer_name']); ?></span>
                            <span class="review-date"><?php echo date('M d, Y', strtotime($review['created_at'])); ?></span>
                        </div>
                        <div class="review-product">
                            Ordered: <?php echo htmlspecialchars($review['product_name']); ?> (<?php echo $review['quantity']; ?> units)
                        </div>
                        <div class="review-comment">
                            Order #<?php echo $review['order_number']; ?> - Status: <?php echo ucwords(str_replace('_', ' ', $review['status'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        // Add to cart function
        function addToCart(farmerProductId, button) {
            <?php if (!$current_user): ?>
                showToast('Please login to add items to cart', 'error');
                setTimeout(() => {
                    window.location.href = 'login.php';
                }, 2000);
                return;
            <?php endif; ?>

            const quantity = 1; // Default quantity

            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';

            const formData = new FormData();
            formData.append('action', 'add_to_cart');
            formData.append('farmer_product_id', farmerProductId);
            formData.append('quantity', quantity);

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    if (data.cart_count !== undefined) {
                        updateCartBadge(data.cart_count);
                    }
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error adding to cart', 'error');
            })
            .finally(() => {
                button.disabled = false;
                button.innerHTML = '<i class="fas fa-cart-plus"></i> Add to Cart';
            });
        }

        // Update cart badge
        function updateCartBadge(count) {
            const badge = document.getElementById('cart-badge');
            if (badge) {
                badge.textContent = count;
                badge.style.display = count > 0 ? 'block' : 'none';
            }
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
    </script>
</body>
</html>