<?php
require_once 'config/auth.php';
$auth = new Auth();
$current_user = $auth->isLoggedIn() ? $auth->getCurrentUser() : null;

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    try {
        switch ($_POST['action']) {
            case 'get_products':
                try {
                    $search = isset($_POST['search']) ? trim($_POST['search']) : '';
                    $category = isset($_POST['category']) ? trim($_POST['category']) : '';
                    $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
                    $limit = 10;
                    $offset = ($page - 1) * $limit;

                    // Get PDO connection directly
                    $pdo = $auth->getConnection();

                    // Base query
                    $baseQuery = "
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
                            u.id as farmer_id,
                            u.username as farmer_name,
                            u.phone_number as farmer_phone
                        FROM farmer_products fp
                        JOIN products p ON fp.product_id = p.id
                        JOIN users u ON fp.farmer_id = u.id
                        WHERE fp.status = 'available'
                    ";

                    $countBase = "
                        SELECT COUNT(*) as total
                        FROM farmer_products fp
                        JOIN products p ON fp.product_id = p.id
                        JOIN users u ON fp.farmer_id = u.id
                        WHERE fp.status = 'available'
                    ";

                    $where = [];
                    $params = [];

                    if (!empty($search)) {
                        $where[] = "(p.name LIKE ? OR p.category LIKE ? OR u.username LIKE ? OR fp.description LIKE ?)";
                        $searchTerm = "%$search%";
                        $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
                    }

                    if (!empty($category) && $category !== 'all') {
                        $where[] = "p.category = ?";
                        $params[] = $category;
                    }

                    $whereClause = '';
                    if (!empty($where)) {
                        $whereClause = ' AND ' . implode(' AND ', $where);
                    }

                    // Count query
                    $countSql = $countBase . $whereClause;
                    $countStmt = $pdo->prepare($countSql);
                    $countStmt->execute($params);
                    $totalProducts = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];

                    // Main query with pagination - using LIMIT and OFFSET without placeholders for integers
                    $sql = $baseQuery . $whereClause . " ORDER BY fp.created_at DESC LIMIT $limit OFFSET $offset";
                    $stmt = $pdo->prepare($sql);
                    
                    // Only execute with the search/category parameters (no limit/offset params)
                    $stmt->execute($params);
                    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    // Process images
                    foreach ($products as &$product) {
                        $images = json_decode($product['image'] ?? '[]', true) ?: [];
                        $product['image'] = !empty($images) ? 'uploads/product_images/' . $images[0] : null;
                        $product['has_stock'] = ($product['stock'] === null || $product['stock'] > 0);
                    }

                    echo json_encode([
                        'success' => true,
                        'data' => $products,
                        'total' => $totalProducts,
                        'pages' => ceil($totalProducts / $limit),
                        'current_page' => $page
                    ]);

                } catch (PDOException $e) {
                    error_log("PDO Error in get_products: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
                }
                break;
                
            case 'get_farmers_count':
                // Simple count query like products.php
                $result = $auth->query("SELECT COUNT(DISTINCT farmer_id) as count FROM farmer_products WHERE status = 'available'");
                if ($result === false) {
                    throw new Exception("Farmers count query failed");
                }
                echo json_encode(['success' => true, 'count' => $result[0]['count'] ?? 0]);
                break;
                
            case 'add_to_cart':
                if (!$auth->isLoggedIn()) {
                    echo json_encode(['success' => false, 'message' => 'Please login to add items to cart', 'login_required' => true]);
                    break;
                }
                
                $farmer_product_id = intval($_POST['farmer_product_id']);
                $quantity = floatval($_POST['quantity']);
                
                // Check if product exists and has stock
                $product = $auth->query(
                    "SELECT 
                        fp.*, 
                        p.name, 
                        p.price, 
                        p.unit, 
                        u.username as farmer_name,
                        u.id as farmer_id
                     FROM farmer_products fp
                     INNER JOIN products p ON fp.product_id = p.id
                     INNER JOIN users u ON fp.farmer_id = u.id
                     WHERE fp.id = ? AND fp.status = 'available'",
                    [$farmer_product_id]
                );
                
                if ($product === false || !$product || count($product) == 0) {
                    echo json_encode(['success' => false, 'message' => 'Product not found or unavailable']);
                    break;
                }
                
                $product = $product[0];
                
                // Check stock
                if ($product['stock'] !== null && $quantity > $product['stock']) {
                    echo json_encode(['success' => false, 'message' => 'Requested quantity exceeds available stock']);
                    break;
                }
                
                // Add to cart
                $success = $auth->execute(
                    "INSERT INTO cart (user_id, farmer_product_id, quantity) 
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE quantity = quantity + ?",
                    [$current_user['id'], $farmer_product_id, $quantity, $quantity]
                );
                
                if ($success !== false) {
                    // Get updated cart count
                    $cartCount = $auth->query(
                        "SELECT SUM(quantity) as total FROM cart WHERE user_id = ?",
                        [$current_user['id']]
                    );
                    $count = $cartCount[0]['total'] ?? 0;
                    
                    echo json_encode([
                        'success' => true, 
                        'message' => 'Product added to cart successfully',
                        'cart_count' => $count
                    ]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to add to cart']);
                }
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Invalid action']);
                break;
        }
    } catch (Exception $e) {
        error_log("Index.php AJAX Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    }
    exit();
}

$page_title = 'Home';
include "includes/header.php";
?>

<style>
    /* Main Content */
    .main-content {
        flex: 1;
        padding: 15px;
        padding-bottom: 70px;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
    }

    /* Welcome Banner */
    .welcome-banner {
        background: linear-gradient(135deg, var(--primary-green), var(--primary-orange));
        border-radius: 18px;
        padding: 20px 15px;
        margin-bottom: 15px;
        color: white;
        position: relative;
        overflow: hidden;
    }

    .welcome-banner::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -50%;
        width: 200%;
        height: 200%;
        background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
        animation: rotate 20s linear infinite;
    }

    @keyframes rotate {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }

    .welcome-content {
        position: relative;
        z-index: 1;
    }

    .welcome-content h1 {
        font-size: 22px;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .welcome-content p {
        font-size: 14px;
        opacity: 0.9;
        margin-bottom: 15px;
    }

    .welcome-stats {
        display: flex;
        gap: 15px;
    }

    .stat-item {
        text-align: center;
    }

    .stat-number {
        font-size: 20px;
        font-weight: 700;
    }

    .stat-label {
        font-size: 11px;
        opacity: 0.8;
    }

    /* Search and Filters */
    .search-section {
        background: var(--white);
        border-radius: 16px;
        padding: 15px;
        margin-bottom: 15px;
        box-shadow: var(--shadow);
    }

    .search-box {
        position: relative;
        margin-bottom: 12px;
    }

    .search-box i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--medium-gray);
        font-size: 14px;
    }

    .search-box input {
        width: 100%;
        padding: 12px 12px 12px 40px;
        border: 2px solid #e0e0e0;
        border-radius: 30px;
        font-size: 14px;
        transition: all 0.3s;
    }

    .search-box input:focus {
        outline: none;
        border-color: var(--primary-orange);
    }

    .filter-row {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .category-filter {
        flex: 1;
        min-width: 160px;
    }

    .category-filter select {
        width: 100%;
        padding: 10px 12px;
        border: 2px solid #e0e0e0;
        border-radius: 30px;
        font-size: 13px;
        background: white;
        cursor: pointer;
        appearance: none;
        background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 12px center;
        background-size: 14px;
    }

    .category-filter select:focus {
        outline: none;
        border-color: var(--primary-orange);
    }

    .clear-filters {
        padding: 10px 15px;
        background: var(--light-gray);
        border: none;
        border-radius: 30px;
        color: var(--medium-gray);
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 5px;
        font-size: 13px;
        transition: all 0.3s;
    }

    .clear-filters:hover {
        background: var(--medium-gray);
        color: white;
    }

    /* Products Grid */
    .products-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 12px;
        margin-bottom: 25px;
    }

    .product-card {
        background: var(--white);
        border-radius: 14px;
        overflow: hidden;
        box-shadow: var(--shadow);
        transition: transform 0.2s;
        position: relative;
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
        background: var(--light-gray);
        color: var(--medium-gray);
    }

    .no-image i {
        font-size: 40px;
    }

    .farmer-badge {
        position: absolute;
        top: 8px;
        left: 8px;
        background: rgba(255, 255, 255, 0.95);
        padding: 4px 8px;
        border-radius: 16px;
        font-size: 10px;
        font-weight: 600;
        color: var(--primary-green);
        display: flex;
        align-items: center;
        gap: 4px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .farmer-badge i {
        color: var(--primary-orange);
        font-size: 10px;
    }

    .stock-badge {
        position: absolute;
        top: 8px;
        right: 8px;
        padding: 4px 8px;
        border-radius: 16px;
        font-size: 9px;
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
        display: flex;
        align-items: center;
        gap: 3px;
    }

    .product-category i {
        font-size: 9px;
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

    .product-farmer {
        font-size: 10px;
        color: var(--medium-gray);
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 4px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .product-farmer i {
        color: var(--primary-orange);
        font-size: 9px;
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

    .product-actions {
        display: flex;
        gap: 8px;
        align-items: center;
    }

    .quantity-input {
        width: 55px;
        padding: 8px;
        border: 2px solid #e0e0e0;
        border-radius: 8px;
        text-align: center;
        font-size: 12px;
    }

    .quantity-input:focus {
        outline: none;
        border-color: var(--primary-orange);
    }

    .add-to-cart-btn {
        flex: 1;
        background: var(--primary-orange);
        color: white;
        border: none;
        padding: 8px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 11px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
        transition: all 0.3s;
    }

    .add-to-cart-btn:hover:not(:disabled) {
        background: var(--light-orange);
    }

    .add-to-cart-btn:disabled {
        background: var(--light-gray);
        cursor: not-allowed;
    }

    .add-to-cart-btn i {
        font-size: 11px;
    }

    /* Pagination */
    .pagination {
        display: flex;
        justify-content: center;
        gap: 6px;
        margin-top: 25px;
    }

    .page-btn {
        width: 35px;
        height: 35px;
        border: none;
        border-radius: 50%;
        background: var(--white);
        color: var(--medium-gray);
        font-weight: 600;
        font-size: 13px;
        cursor: pointer;
        transition: all 0.3s;
        box-shadow: var(--shadow);
    }

    .page-btn:hover {
        background: var(--primary-orange);
        color: white;
    }

    .page-btn.active {
        background: var(--primary-orange);
        color: white;
    }

    .page-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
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
        transition: all 0.3s;
    }

    .empty-state button:hover {
        background: var(--light-orange);
        transform: scale(1.05);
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
    .toast.info { border-left: 4px solid var(--primary-orange); }

    .toast i {
        font-size: 16px;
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

    /* Login Modal */
    .login-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        z-index: 2000;
        align-items: center;
        justify-content: center;
        padding: 15px;
    }

    .login-modal-content {
        background: var(--white);
        border-radius: 20px;
        padding: 25px;
        max-width: 350px;
        width: 100%;
        text-align: center;
    }

    .login-modal-content i {
        font-size: 40px;
        color: var(--primary-orange);
        margin-bottom: 15px;
    }

    .login-modal-content h3 {
        font-size: 20px;
        margin-bottom: 8px;
        color: var(--dark-gray);
    }

    .login-modal-content p {
        color: var(--medium-gray);
        font-size: 13px;
        margin-bottom: 20px;
    }

    .login-modal-buttons {
        display: flex;
        gap: 8px;
    }

    .login-btn {
        flex: 1;
        padding: 10px;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        font-size: 13px;
        cursor: pointer;
        transition: all 0.3s;
        text-decoration: none;
        display: inline-block;
    }

    .login-primary {
        background: var(--primary-orange);
        color: white;
    }

    .login-secondary {
        background: var(--light-gray);
        color: var(--medium-gray);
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

        .welcome-banner {
            padding: 30px 25px;
            margin-bottom: 25px;
        }

        .welcome-content h1 {
            font-size: 28px;
        }

        .products-grid {
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .product-image {
            height: 160px;
        }

        .stat-number {
            font-size: 24px;
        }
    }

    @media (min-width: 1024px) {
        .products-grid {
            grid-template-columns: repeat(4, 1fr);
        }
    }
</style>

</head>
<body>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <div class="welcome-content">
                <h1>Welcome<?php echo $current_user ? ', ' . htmlspecialchars($current_user['username']) : ''; ?>!</h1>
                <p>Fresh produce directly from local farmers to your table</p>
                <div class="welcome-stats">
                    <div class="stat-item">
                        <div class="stat-number" id="stat-farmers">0</div>
                        <div class="stat-label">Active Farmers</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number" id="stat-products">0</div>
                        <div class="stat-label">Products</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Search and Filters -->
        <div class="search-section">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="search-input" placeholder="Search products, farmers, categories..." onkeyup="debounceSearch()">
            </div>
            <div class="filter-row">
                <div class="category-filter">
                    <select id="category-filter" onchange="applyFilters()">
                        <option value="all">All Categories</option>
                        <option value="vegetables">Vegetables</option>
                        <option value="fruits">Fruits</option>
                        <option value="grains">Grains</option>
                        <option value="dairy">Dairy</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <button class="clear-filters" onclick="clearFilters()">
                    <i class="fas fa-times"></i> Clear
                </button>
            </div>
        </div>

        <!-- Products Container -->
        <div id="products-container">
            <div class="loading">
                <i class="fas fa-spinner"></i>
                <p>Loading fresh products...</p>
            </div>
        </div>

        <!-- Pagination -->
        <div id="pagination" class="pagination"></div>
    </div>

    <!-- Login Modal -->
    <div id="loginModal" class="login-modal">
        <div class="login-modal-content">
            <i class="fas fa-lock"></i>
            <h3>Login Required</h3>
            <p>Please login to add items to your cart</p>
            <div class="login-modal-buttons">
                <a href="login.php" class="login-btn login-primary">Login</a>
                <a href="register.php" class="login-btn login-secondary">Register</a>
                <button class="login-btn login-secondary" onclick="closeLoginModal()">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        let currentPage = 1;
        let searchTimeout;
        let cartCount = 0;

        // Load initial products
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOM loaded, loading products...');
            loadProducts();
            loadStats();
            if (<?php echo $current_user ? 'true' : 'false'; ?>) {
                updateCartCount();
            }
        });

        // Load products with filters
        function loadProducts(page = 1) {
            currentPage = page;
            
            const search = document.getElementById('search-input').value;
            const category = document.getElementById('category-filter').value;

            console.log('Loading products with search:', search, 'category:', category, 'page:', page);

            const formData = new FormData();
            formData.append('action', 'get_products');
            formData.append('search', search);
            formData.append('category', category === 'all' ? '' : category);
            formData.append('page', page);

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                // Check if response is OK
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.text(); // Get as text first to debug
            })
            .then(text => {
                console.log('Raw response:', text.substring(0, 200)); // Log first 200 chars
                try {
                    const data = JSON.parse(text);
                    console.log('Parsed data:', data);
                    
                    if (data.success) {
                        displayProducts(data.data);
                        displayPagination(data.pages, data.current_page);
                        
                        // Update total products stat
                        if (data.total) {
                            document.getElementById('stat-products').textContent = data.total;
                        }
                    } else {
                        showToast(data.message || 'Error loading products', 'error');
                    }
                } catch (e) {
                    console.error('JSON Parse Error:', e);
                    console.error('Response was:', text);
                    showToast('Server returned invalid response', 'error');
                }
            })
            .catch(error => {
                console.error('Fetch Error:', error);
                showToast('Error loading products: ' + error.message, 'error');
            });
        }

        // Display products in grid
        function displayProducts(products) {
            const container = document.getElementById('products-container');
            
            console.log('Displaying products:', products);
            console.log('Number of products:', products ? products.length : 0);
            
            if (!products || products.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-box-open"></i>
                        <h3>No Products Found</h3>
                        <p>Try adjusting your search or filters</p>
                        <button onclick="clearFilters()" style="background: var(--primary-orange); color: white; border: none; padding: 12px 30px; border-radius: 30px; font-weight: 600; cursor: pointer; margin-top: 20px;">
                            <i class="fas fa-times"></i> Clear Filters
                        </button>
                    </div>
                `;
                return;
            }

            let html = '<div class="products-grid">';
            
            products.forEach(product => {
                const imageHtml = product.image ? 
                    `<img src="${escapeHtml(product.image)}" alt="${escapeHtml(product.product_name)}" onerror="this.parentElement.innerHTML='<div class=\\'no-image\\'><i class=\\'fas fa-image\\'></i></div>'">` : 
                    '<div class="no-image"><i class="fas fa-image"></i></div>';
                
                const stockBadge = product.has_stock ? 
                    '<span class="stock-badge in-stock"><i class="fas fa-check"></i> In Stock</span>' : 
                    '<span class="stock-badge out-of-stock"><i class="fas fa-times"></i> Out of Stock</span>';
                
                const description = product.description ? 
                    `<div class="product-description">${escapeHtml(product.description.substring(0, 100))}${product.description.length > 100 ? '...' : ''}</div>` : 
                    '';

                const addButton = product.has_stock ?
                    `<button class="add-to-cart-btn" onclick="addToCart(${product.farmer_product_id}, this)">
                        <i class="fas fa-cart-plus"></i> Add to Cart
                    </button>` :
                    `<button class="add-to-cart-btn" disabled>
                        <i class="fas fa-times"></i> Out of Stock
                    </button>`;

                html += `
                    <div class="product-card">
                        <div class="product-image">
                            ${imageHtml}
                            <span class="farmer-badge">
                                <i class="fas fa-user"></i> ${escapeHtml(product.farmer_name)}
                            </span>
                            ${stockBadge}
                        </div>
                        <div class="product-info">
                            <h3 class="product-name">${escapeHtml(product.product_name)}</h3>
                            <div class="product-category">
                                <i class="fas fa-tag"></i> ${escapeHtml(product.category)}
                            </div>
                            <div class="product-price">
                                ${Number(product.price).toLocaleString()} UGX 
                                <small>/ ${product.unit}</small>
                            </div>
                            <div class="product-farmer">
                                <i class="fas fa-phone"></i> ${escapeHtml(product.farmer_phone)}
                            </div>
                            ${description}
                            <div class="product-actions">
                                <input type="number" class="quantity-input" id="qty-${product.farmer_product_id}" value="1" min="1" ${product.stock ? `max="${product.stock}"` : ''}>
                                ${addButton}
                            </div>
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            container.innerHTML = html;
        }

        // Display pagination
        function displayPagination(totalPages, currentPage) {
            const container = document.getElementById('pagination');
            if (totalPages <= 1) {
                container.innerHTML = '';
                return;
            }

            let html = '';
            
            // Previous button
            html += `<button class="page-btn" onclick="loadProducts(${currentPage - 1})" ${currentPage === 1 ? 'disabled' : ''}>
                <i class="fas fa-chevron-left"></i>
            </button>`;
            
            // Page numbers
            for (let i = 1; i <= totalPages; i++) {
                if (
                    i === 1 || 
                    i === totalPages || 
                    (i >= currentPage - 2 && i <= currentPage + 2)
                ) {
                    html += `<button class="page-btn ${i === currentPage ? 'active' : ''}" onclick="loadProducts(${i})">${i}</button>`;
                } else if (i === currentPage - 3 || i === currentPage + 3) {
                    html += `<button class="page-btn" disabled>...</button>`;
                }
            }
            
            // Next button
            html += `<button class="page-btn" onclick="loadProducts(${currentPage + 1})" ${currentPage === totalPages ? 'disabled' : ''}>
                <i class="fas fa-chevron-right"></i>
            </button>`;
            
            container.innerHTML = html;
        }

        // Load stats
        function loadStats() {
            // Get farmers count
            fetch('index.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_farmers_count'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('stat-farmers').textContent = data.count;
                }
            })
            .catch(error => console.error('Error loading farmers count:', error));
        }

        // Debounce search
        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                loadProducts(1);
            }, 500);
        }

        // Apply filters
        function applyFilters() {
            loadProducts(1);
        }

        // Clear filters
        function clearFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('category-filter').value = 'all';
            loadProducts(1);
        }

        // Add to cart
        function addToCart(farmerProductId, button) {
            <?php if (!$current_user): ?>
                showLoginModal();
                return;
            <?php endif; ?>

            const quantityInput = document.getElementById(`qty-${farmerProductId}`);
            const quantity = quantityInput ? parseFloat(quantityInput.value) : 1;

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
                } else if (data.login_required) {
                    showLoginModal();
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

        // Update cart count
        function updateCartCount() {
            fetch('cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_cart_count'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateCartBadge(data.count);
                }
            })
            .catch(error => console.error('Error updating cart count:', error));
        }

        // Update cart badge
        function updateCartBadge(count) {
            cartCount = count;
            const badge = document.getElementById('cart-badge');
            if (badge) {
                badge.textContent = count;
                badge.style.display = count > 0 ? 'block' : 'none';
            }
        }

        // Show login modal
        function showLoginModal() {
            document.getElementById('loginModal').style.display = 'flex';
        }

        // Close login modal
        function closeLoginModal() {
            document.getElementById('loginModal').style.display = 'none';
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

        // Close login modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('loginModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>