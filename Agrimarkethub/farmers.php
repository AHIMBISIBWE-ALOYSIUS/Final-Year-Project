<?php
require_once 'config/auth.php';
$auth = new Auth();
$current_user = $auth->isLoggedIn() ? $auth->getCurrentUser() : null;

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    try {
        switch ($_POST['action']) {
            case 'get_farmers':
                $search = isset($_POST['search']) ? trim($_POST['search']) : '';
                $filter = isset($_POST['filter']) ? trim($_POST['filter']) : 'popular';
                $category = isset($_POST['category']) ? trim($_POST['category']) : '';
                $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
                $limit = 20;
                $offset = ($page - 1) * $limit;
                
                $pdo = $auth->getConnection();
                
                // Base query to get farmers with their stats
                $baseQuery = "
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
                        COALESCE(SUM(o.total_price), 0) as total_sales,
                        MAX(o.created_at) as last_order_date
                    FROM users u
                    LEFT JOIN farmer_products fp ON u.id = fp.farmer_id AND fp.status = 'available'
                    LEFT JOIN orders o ON u.id = o.farmer_id
                    WHERE u.user_type = 'farmer' AND u.is_active = 1
                ";
                
                $params = [];
                
                // Add search condition
                if (!empty($search)) {
                    $baseQuery .= " AND (u.username LIKE ? OR u.email LIKE ? OR u.phone_number LIKE ?)";
                    $searchTerm = "%$search%";
                    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
                }
                
                // Add category filter - farmers who have products in this category
                if (!empty($category) && $category !== 'all') {
                    $baseQuery .= " AND u.id IN (
                        SELECT DISTINCT fp.farmer_id 
                        FROM farmer_products fp
                        JOIN products p ON fp.product_id = p.id
                        WHERE p.category = ?
                    )";
                    $params[] = $category;
                }
                
                $baseQuery .= " GROUP BY u.id";
                
                // Get total count for pagination
                $countQuery = str_replace(
                    "SELECT 
                        u.id,
                        u.username,
                        u.email,
                        u.phone_number,
                        u.profile_picture,
                        u.created_at,
                        u.last_login,
                        COUNT(DISTINCT fp.id) as product_count,
                        COUNT(DISTINCT o.id) as order_count,
                        COALESCE(SUM(o.total_price), 0) as total_sales,
                        MAX(o.created_at) as last_order_date",
                    "SELECT COUNT(DISTINCT u.id) as total",
                    $baseQuery
                );
                
                $countStmt = $pdo->prepare($countQuery);
                $countStmt->execute($params);
                $totalFarmers = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
                
                // Add ordering based on filter
                switch ($filter) {
                    case 'popular':
                        $baseQuery .= " ORDER BY order_count DESC, total_sales DESC";
                        break;
                    case 'new':
                        $baseQuery .= " ORDER BY u.created_at DESC";
                        break;
                    case 'category':
                        $baseQuery .= " ORDER BY product_count DESC";
                        break;
                    default:
                        $baseQuery .= " ORDER BY order_count DESC";
                }
                
                // Add pagination
                $baseQuery .= " LIMIT $limit OFFSET $offset";
                
                $stmt = $pdo->prepare($baseQuery);
                $stmt->execute($params);
                $farmers = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // If user is logged in, check which farmers they've interacted with
                $interactedFarmers = [];
                if ($current_user) {
                    $interactStmt = $pdo->prepare("
                        SELECT DISTINCT farmer_id 
                        FROM orders 
                        WHERE buyer_id = ?
                        UNION
                        SELECT DISTINCT fp.farmer_id 
                        FROM cart c
                        JOIN farmer_products fp ON c.farmer_product_id = fp.id
                        WHERE c.user_id = ?
                    ");
                    $interactStmt->execute([$current_user['id'], $current_user['id']]);
                    $interactedFarmers = $interactStmt->fetchAll(PDO::FETCH_COLUMN);
                }
                
                // Process farmers data
                foreach ($farmers as &$farmer) {
                    $farmer['profile_picture_url'] = $farmer['profile_picture'] && $farmer['profile_picture'] !== 'default.jpg' 
                        ? 'uploads/profile_pictures/' . $farmer['profile_picture'] 
                        : 'assets/default-avatar.png';
                    $farmer['joined_date'] = date('M Y', strtotime($farmer['created_at']));
                    $farmer['has_interacted'] = in_array($farmer['id'], $interactedFarmers);
                    $farmer['rating'] = calculateFarmerRating($farmer['id'], $pdo);
                }
                
                // Sort interacted farmers to the top
                if ($current_user) {
                    usort($farmers, function($a, $b) {
                        if ($a['has_interacted'] == $b['has_interacted']) return 0;
                        return ($a['has_interacted'] > $b['has_interacted']) ? -1 : 1;
                    });
                }
                
                echo json_encode([
                    'success' => true,
                    'data' => $farmers,
                    'total' => $totalFarmers,
                    'pages' => ceil($totalFarmers / $limit),
                    'current_page' => $page
                ]);
                break;
        }
    } catch (Exception $e) {
        error_log("Farmers.php Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    }
    exit();
}

// Helper function to calculate farmer rating (0-5 stars based on orders and reviews)
function calculateFarmerRating($farmer_id, $pdo) {
    try {
        // Simple rating based on order count (can be enhanced with actual reviews later)
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as order_count,
                AVG(CASE 
                    WHEN status = 'delivered' THEN 5
                    WHEN status = 'ready_for_pickup' THEN 4
                    WHEN status = 'processing' THEN 3
                    WHEN status = 'pending' THEN 2
                    ELSE 1
                END) as avg_rating
            FROM orders 
            WHERE farmer_id = ?
        ");
        $stmt->execute([$farmer_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['order_count'] == 0) {
            return 0;
        }
        
        // Round to nearest 0.5
        $rating = round($result['avg_rating'] * 2) / 2;
        return min(5, $rating);
    } catch (Exception $e) {
        return 0;
    }
}

$page_title = 'Farmers';
include "includes/header.php";
?>

<style>
    /* Farmers Page Styles */
    .main-content {
        flex: 1;
        padding: 15px;
        padding-bottom: 70px;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
    }

    .page-header {
        margin-bottom: 15px;
    }

    .page-header h2 {
        font-size: 22px;
        color: var(--dark-gray);
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 10px;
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

    .filter-group {
        flex: 1;
        min-width: 140px;
    }

    .filter-group select {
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

    .filter-group select:focus {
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

    /* Farmers List */
    .farmers-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
        margin-bottom: 25px;
    }

    .farmer-item {
        background: var(--white);
        border-radius: 12px;
        padding: 12px;
        box-shadow: var(--shadow);
        display: flex;
        align-items: center;
        gap: 12px;
        cursor: pointer;
        transition: transform 0.2s;
        position: relative;
        border: 1px solid rgba(0,0,0,0.05);
    }

    .farmer-item:active {
        transform: scale(0.98);
    }

    .farmer-item-avatar {
        width: 55px;
        height: 55px;
        border-radius: 50%;
        overflow: hidden;
        flex-shrink: 0;
        border: 2px solid var(--primary-orange);
        background: var(--light-gray);
    }

    .farmer-item-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .farmer-item-info {
        flex: 1;
        min-width: 0;
    }

    .farmer-item-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 4px;
    }

    .farmer-item-name {
        font-size: 15px;
        font-weight: 700;
        color: var(--dark-gray);
        display: flex;
        align-items: center;
        gap: 4px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .farmer-item-name i {
        color: var(--primary-orange);
        font-size: 13px;
        flex-shrink: 0;
    }

    .farmer-item-rating {
        display: flex;
        align-items: center;
        gap: 3px;
        font-size: 11px;
        color: var(--medium-gray);
        flex-shrink: 0;
    }

    .farmer-item-rating .stars {
        color: #ffc107;
        font-size: 10px;
    }

    .farmer-item-details {
        display: flex;
        gap: 12px;
        margin-bottom: 4px;
        font-size: 11px;
        color: var(--medium-gray);
    }

    .farmer-item-details span {
        display: flex;
        align-items: center;
        gap: 3px;
    }

    .farmer-item-details i {
        color: var(--primary-orange);
        font-size: 10px;
    }

    .farmer-item-contact {
        display: flex;
        gap: 8px;
        font-size: 10px;
        color: var(--medium-gray);
        flex-wrap: wrap;
    }

    .farmer-item-contact span {
        display: flex;
        align-items: center;
        gap: 3px;
    }

    .farmer-item-contact i {
        color: var(--primary-orange);
        width: 12px;
        font-size: 10px;
    }

    .interacted-badge {
        position: absolute;
        top: 8px;
        right: 8px;
        background: var(--primary-orange);
        color: white;
        padding: 3px 8px;
        border-radius: 12px;
        font-size: 9px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 3px;
        opacity: 0.9;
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

    /* Loading */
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

    /* Toast */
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
    @media (min-width: 768px) {
        .main-content {
            padding: 25px;
            padding-bottom: 90px;
        }

        .farmer-item {
            padding: 15px;
            gap: 15px;
        }

        .farmer-item-avatar {
            width: 65px;
            height: 65px;
        }

        .farmer-item-name {
            font-size: 16px;
        }

        .farmer-item-details {
            font-size: 12px;
            gap: 15px;
        }

        .farmer-item-contact {
            font-size: 11px;
            gap: 12px;
        }

        .empty-state i {
            font-size: 64px;
        }
    }
</style>

</head>
<body>

    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <h2><i class="fas fa-users"></i> Our Farmers</h2>
        </div>

        <!-- Search and Filters -->
        <div class="search-section">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="search-input" placeholder="Search farmers by name, email, or phone..." onkeyup="debounceSearch()">
            </div>
            <div class="filter-row">
                <div class="filter-group">
                    <select id="filter-select" onchange="applyFilters()">
                        <option value="popular">Popular Farmers</option>
                        <option value="new">New Farmers</option>
                        <option value="category">By Product Category</option>
                    </select>
                </div>
                <div class="filter-group" id="category-filter-group" style="display: none;">
                    <select id="category-select" onchange="applyFilters()">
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

        <!-- Farmers Container -->
        <div id="farmers-container">
            <div class="loading">
                <i class="fas fa-spinner"></i>
                <p>Loading farmers...</p>
            </div>
        </div>

        <!-- Pagination -->
        <div id="pagination" class="pagination"></div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        let currentPage = 1;
        let searchTimeout;
        let totalFarmers = 0;

        // Load initial farmers
        document.addEventListener('DOMContentLoaded', function() {
            loadFarmers();
            
            // Show/hide category filter based on selection
            document.getElementById('filter-select').addEventListener('change', function() {
                const categoryGroup = document.getElementById('category-filter-group');
                categoryGroup.style.display = this.value === 'category' ? 'block' : 'none';
            });
        });

        // Load farmers with filters
        function loadFarmers(page = 1) {
            currentPage = page;
            
            const search = document.getElementById('search-input').value;
            const filter = document.getElementById('filter-select').value;
            const category = document.getElementById('category-select')?.value || '';

            const formData = new FormData();
            formData.append('action', 'get_farmers');
            formData.append('search', search);
            formData.append('filter', filter);
            formData.append('category', category);
            formData.append('page', page);

            fetch('farmers.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    totalFarmers = data.total;
                    displayFarmers(data.data);
                    displayPagination(data.pages, data.current_page);
                } else {
                    showToast(data.message || 'Error loading farmers', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error loading farmers', 'error');
            });
        }

// Display farmers in list
function displayFarmers(farmers) {
    const container = document.getElementById('farmers-container');
    
    if (!farmers || farmers.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-users"></i>
                <h3>No Farmers Found</h3>
                <p>Try adjusting your search or filters</p>
                <button onclick="clearFilters()">Clear Filters</button>
            </div>
        `;
        return;
    }

    let html = '<div class="farmers-list">';
    
    farmers.forEach(farmer => {
        const rating = farmer.rating || 0;
        const fullStars = Math.floor(rating);
        const halfStar = rating % 1 >= 0.5;
        const emptyStars = 5 - Math.ceil(rating);
        
        let starsHtml = '';
        for (let i = 0; i < fullStars; i++) {
            starsHtml += '<i class="fas fa-star"></i>';
        }
        if (halfStar) {
            starsHtml += '<i class="fas fa-star-half-alt"></i>';
        }
        for (let i = 0; i < emptyStars; i++) {
            starsHtml += '<i class="far fa-star"></i>';
        }

        const interactedBadge = farmer.has_interacted ? 
            '<div class="interacted-badge"><i class="fas fa-history"></i> Previous</div>' : '';

        html += `
            <div class="farmer-item" onclick="viewFarmer(${farmer.id})">
                ${interactedBadge}
                <div class="farmer-item-avatar">
                    <img src="${escapeHtml(farmer.profile_picture_url)}" alt="${escapeHtml(farmer.username)}">
                </div>
                <div class="farmer-item-info">
                    <div class="farmer-item-header">
                        <div class="farmer-item-name">
                            ${escapeHtml(farmer.username)}
                            <i class="fas fa-check-circle" title="Verified Farmer"></i>
                        </div>
                        <div class="farmer-item-rating">
                            <span class="stars">${starsHtml}</span>
                            <span>${rating.toFixed(1)}</span>
                        </div>
                    </div>
                    
                    <div class="farmer-item-details">
                        <span><i class="fas fa-box"></i> ${farmer.product_count || 0}</span>
                        <span><i class="fas fa-shopping-cart"></i> ${farmer.order_count || 0}</span>
                    </div>

                    <div class="farmer-item-contact">
                        <span><i class="fas fa-phone"></i> ${escapeHtml(farmer.phone_number)}</span>
                        <span><i class="fas fa-envelope"></i> ${escapeHtml(farmer.email || 'No email')}</span>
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
            html += `<button class="page-btn" onclick="loadFarmers(${currentPage - 1})" ${currentPage === 1 ? 'disabled' : ''}>
                <i class="fas fa-chevron-left"></i>
            </button>`;
            
            // Page numbers
            for (let i = 1; i <= totalPages; i++) {
                if (
                    i === 1 || 
                    i === totalPages || 
                    (i >= currentPage - 2 && i <= currentPage + 2)
                ) {
                    html += `<button class="page-btn ${i === currentPage ? 'active' : ''}" onclick="loadFarmers(${i})">${i}</button>`;
                } else if (i === currentPage - 3 || i === currentPage + 3) {
                    html += `<button class="page-btn" disabled>...</button>`;
                }
            }
            
            // Next button
            html += `<button class="page-btn" onclick="loadFarmers(${currentPage + 1})" ${currentPage === totalPages ? 'disabled' : ''}>
                <i class="fas fa-chevron-right"></i>
            </button>`;
            
            container.innerHTML = html;
        }

        // View farmer profile
        function viewFarmer(farmerId) {
            window.location.href = `farmer.php?id=${farmerId}`;
        }

        // Debounce search
        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                loadFarmers(1);
            }, 500);
        }

        // Apply filters
        function applyFilters() {
            loadFarmers(1);
        }

        // Clear filters
        function clearFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('filter-select').value = 'popular';
            document.getElementById('category-filter-group').style.display = 'none';
            document.getElementById('category-select').value = 'all';
            loadFarmers(1);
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
    </script>
</body>
</html>