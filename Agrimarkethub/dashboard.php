<?php
require_once 'config/auth.php';
$auth = new Auth();

// Check if user is logged in and is admin
if (!$auth->isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$current_user = $auth->getCurrentUser();

// Redirect if not admin
if ($current_user['user_type'] !== 'admin') {
    header("Location: index.php");
    exit();
}
// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'get_users':
            $users = $auth->query("SELECT id, username, email, phone_number, user_type, created_at, is_active FROM users ORDER BY created_at DESC");
            echo json_encode(['success' => true, 'data' => $users ?: []]);
            break;
            
        case 'get_products':
            $products = $auth->query("SELECT id, name, price, category, unit, created_at, updated_at FROM products ORDER BY created_at DESC");
            echo json_encode(['success' => true, 'data' => $products ?: []]);
            break;
            
        case 'add_product':
            // Verify admin password first
            if (!$auth->verifyAdminPassword($_POST['admin_password'])) {
                echo json_encode(['success' => false, 'message' => 'Invalid admin password. Please check and try again.']);
                break;
            }
            
            $name = trim($_POST['name']);
            $price = floatval($_POST['price']);
            $category = trim($_POST['category']);
            $unit = trim($_POST['unit']);
            
            if (empty($name) || $price <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid product name or price']);
                break;
            }
            
            if (empty($unit)) {
                $unit = 'kg'; // Default unit
            }
            
            $success = $auth->execute(
                "INSERT INTO products (name, price, category, unit) VALUES (?, ?, ?, ?)",
                [$name, $price, $category, $unit]
            );
            
            echo json_encode([
                'success' => $success !== false, 
                'message' => $success ? 'Product added successfully' : 'Failed to add product'
            ]);
            break;
            
        case 'edit_product':
            // Verify admin password first
            if (!$auth->verifyAdminPassword($_POST['admin_password'])) {
                echo json_encode(['success' => false, 'message' => 'Invalid admin password. Please check and try again.']);
                break;
            }
            
            $id = intval($_POST['id']);
            $name = trim($_POST['name']);
            $price = floatval($_POST['price']);
            $category = trim($_POST['category']);
            $unit = trim($_POST['unit']);
            
            if ($id <= 0 || empty($name) || $price <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid product data']);
                break;
            }
            
            if (empty($unit)) {
                $unit = 'kg'; // Default unit
            }
            
            $success = $auth->execute(
                "UPDATE products SET name = ?, price = ?, category = ?, unit = ? WHERE id = ?",
                [$name, $price, $category, $unit, $id]
            );
            
            echo json_encode([
                'success' => $success !== false, 
                'message' => $success ? 'Product updated successfully' : 'Failed to update product'
            ]);
            break;
            
        case 'update_user_type':
            $result = $auth->updateUserType($_POST['user_id'], $_POST['new_type'], $_POST['admin_password']);
            echo json_encode($result);
            break;
    }
    exit();
}

// Get statistics using the new methods
$stats = [];
try {
    // Total users
    $result = $auth->query("SELECT COUNT(*) as count FROM users");
    $stats['total_users'] = $result[0]['count'] ?? 0;
    
    // Farmers count
    $result = $auth->query("SELECT COUNT(*) as count FROM users WHERE user_type = 'farmer'");
    $stats['farmers'] = $result[0]['count'] ?? 0;
    
    // Buyers count
    $result = $auth->query("SELECT COUNT(*) as count FROM users WHERE user_type = 'buyer'");
    $stats['buyers'] = $result[0]['count'] ?? 0;
    
    // Products count
    $result = $auth->query("SELECT COUNT(*) as count FROM products");
    $stats['products'] = $result[0]['count'] ?? 0;
    
} catch (Exception $e) {
    error_log("Stats error: " . $e->getMessage());
    // Set default values
    $stats = [
        'total_users' => 0,
        'farmers' => 0,
        'buyers' => 0,
        'products' => 0
    ];
}
include "includes/header.php";
?>

    <style>
        /* Main Content */
        .main-content {
            flex: 1;
            padding: 20px;
            padding-bottom: 80px;
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: var(--white);
            border-radius: 15px;
            padding: 20px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .stat-icon.users { background: var(--soft-green); color: var(--primary-green); }
        .stat-icon.farmers { background: var(--soft-orange); color: var(--primary-orange); }
        .stat-icon.buyers { background: #e3f2fd; color: #1976d2; }
        .stat-icon.products { background: #f3e5f5; color: #7b1fa2; }

        .stat-details h3 {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-details p {
            color: var(--medium-gray);
            font-size: 14px;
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

        /* Tables */
        .table-container {
            background: var(--white);
            border-radius: 15px;
            padding: 20px;
            box-shadow: var(--shadow);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 15px 10px;
            color: var(--medium-gray);
            font-weight: 600;
            font-size: 14px;
            border-bottom: 2px solid var(--light-gray);
        }

        td {
            padding: 15px 10px;
            border-bottom: 1px solid var(--light-gray);
            font-size: 14px;
        }

        tr:last-child td {
            border-bottom: none;
        }

        .user-type-badge {
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .type-admin { background: #dc3545; color: white; }
        .type-farmer { background: var(--soft-green); color: var(--primary-green); }
        .type-buyer { background: var(--soft-orange); color: var(--primary-orange); }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            margin: 0 3px;
        }

        .edit-btn {
            background: var(--soft-orange);
            color: var(--primary-orange);
        }

        .delete-btn {
            background: #ffebee;
            color: var(--danger);
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            padding: 20px;
            overflow-y: auto;
        }

        .modal-content {
            background: var(--white);
            border-radius: 20px;
            padding: 25px;
            max-width: 500px;
            margin: 50px auto;
            position: relative;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h3 {
            font-size: 20px;
            color: var(--dark-gray);
        }

        .close-modal {
            font-size: 24px;
            cursor: pointer;
            color: var(--medium-gray);
        }

        /* Forms */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark-gray);
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary {
            background: var(--primary-orange);
            color: var(--white);
            width: 100%;
        }

        .btn-primary:hover {
            background: var(--light-orange);
        }

        .btn-secondary {
            background: var(--light-gray);
            color: var(--medium-gray);
            margin-right: 10px;
        }

        .password-warning {
            background: var(--soft-orange);
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 13px;
            color: var(--primary-orange);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .password-warning i {
            font-size: 18px;
        }

        /* Loading Spinner */
        .loading {
            text-align: center;
            padding: 30px;
        }

        .loading i {
            font-size: 30px;
            color: var(--primary-orange);
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (min-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
        }

        /* Toast Notification */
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

        .toast i {
            font-size: 20px;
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
    </style>
</head>
<body>
    <!-- Main Content -->
    <div class="main-content">
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon users">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_users'] ?? 0; ?></h3>
                    <p>Total Users</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon farmers">
                    <i class="fas fa-tractor"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['farmers'] ?? 0; ?></h3>
                    <p>Farmers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon buyers">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['buyers'] ?? 0; ?></h3>
                    <p>Buyers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon products">
                    <i class="fas fa-box"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['products'] ?? 0; ?></h3>
                    <p>Products</p>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <div class="tab active" onclick="switchTab('users')" id="tab-users">
                <i class="fas fa-users"></i> Users
            </div>
            <div class="tab" onclick="switchTab('products')" id="tab-products">
                <i class="fas fa-box"></i> Products
            </div>
        </div>

        <!-- Users Tab Content -->
        <div id="users-content" style="display: block;">
            <div class="table-container">
                <h3 style="margin-bottom: 15px;"><i class="fas fa-users"></i> User Management</h3>
                <div id="users-table-container">
                    <div class="loading">
                        <i class="fas fa-spinner"></i>
                        <p>Loading users...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Products Tab Content -->
        <div id="products-content" style="display: none;">
            <div class="table-container">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h3><i class="fas fa-box"></i> Product Management</h3>
                    <button class="btn btn-primary" onclick="showAddProductModal()" style="width: auto; padding: 10px 20px;">
                        <i class="fas fa-plus"></i> Add Product
                    </button>
                </div>
                <div id="products-table-container">
                    <div class="loading">
                        <i class="fas fa-spinner"></i>
                        <p>Loading products...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit User Type Modal -->
    <div id="editUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-edit"></i> Change User Type</h3>
                <span class="close-modal" onclick="closeModal('editUserModal')">&times;</span>
            </div>
            <div class="password-warning">
                <i class="fas fa-shield-alt"></i>
                <span>Admin password required for this action</span>
            </div>
            <form id="editUserForm" onsubmit="updateUserType(event)">
                <input type="hidden" id="edit_user_id" name="user_id">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" id="edit_username" class="form-control" readonly disabled>
                </div>
                <div class="form-group">
                    <label>Current Type</label>
                    <input type="text" id="edit_current_type" class="form-control" readonly disabled>
                </div>
                <div class="form-group">
                    <label>New User Type</label>
                    <select id="edit_new_type" class="form-control" required>
                        <option value="farmer">Farmer</option>
                        <option value="buyer">Buyer</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Admin Password</label>
                    <input type="password" id="edit_admin_password" class="form-control" placeholder="Enter your admin password" required>
                </div>
                <button type="submit" class="btn btn-primary">Update User Type</button>
            </form>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div id="addProductModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus-circle"></i> Add New Product</h3>
                <span class="close-modal" onclick="closeModal('addProductModal')">&times;</span>
            </div>
            <div class="password-warning">
                <i class="fas fa-shield-alt"></i>
                <span>Admin password required to add products</span>
            </div>
            <form id="addProductForm" onsubmit="addProduct(event)">
                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" id="add_product_name" class="form-control" placeholder="e.g., Fresh Maize" required>
                </div>
                <div class="form-group">
                    <label>Price (UGX)</label>
                    <input type="number" id="add_product_price" class="form-control" placeholder="e.g., 2500" required min="1">
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select id="add_product_category" class="form-control" required>
                        <option value="vegetables">Vegetables</option>
                        <option value="fruits">Fruits</option>
                        <option value="grains">Grains</option>
                        <option value="dairy">Dairy</option>
                        <option value="flour">Flour</option>
                        <option value="seeds">Seeds</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Unit of Measurement</label>
                    <select id="add_product_unit" class="form-control" required>
                        <option value="kg">Kilogram (kg)</option>
                        <option value="gram">Gram (g)</option>
                        <option value="liter">Liter (L)</option>
                        <option value="milliliter">Milliliter (ml)</option>
                        <option value="bunch">Bunch</option>
                        <option value="piece">Piece</option>
                        <option value="dozen">Dozen</option>
                        <option value="crate">Crate</option>
                        <option value="sack">Sack</option>
                        <option value="basket">Basket</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Admin Password</label>
                    <input type="password" id="add_admin_password" class="form-control" placeholder="Enter your admin password" required>
                </div>
                <button type="submit" class="btn btn-primary">Add Product</button>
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
            <div class="password-warning">
                <i class="fas fa-shield-alt"></i>
                <span>Admin password required to edit products</span>
            </div>
            <form id="editProductForm" onsubmit="editProduct(event)">
                <input type="hidden" id="edit_product_id">
                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" id="edit_product_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Price (UGX)</label>
                    <input type="number" id="edit_product_price" class="form-control" required min="1">
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select id="edit_product_category" class="form-control" required>
                        <option value="vegetables">Vegetables</option>
                        <option value="fruits">Fruits</option>
                        <option value="grains">Grains</option>
                        <option value="flour">Flour</option>
                        <option value="seeds">Seeds</option>
                        <option value="dairy">Dairy</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Unit of Measurement</label>
                    <select id="edit_product_unit" class="form-control" required>
                        <option value="kg">Kilogram (kg)</option>
                        <option value="gram">Gram (g)</option>
                        <option value="liter">Liter (L)</option>
                        <option value="milliliter">Milliliter (ml)</option>
                        <option value="bunch">Bunch</option>
                        <option value="piece">Piece</option>
                        <option value="dozen">Dozen</option>
                        <option value="crate">Crate</option>
                        <option value="sack">Sack</option>
                        <option value="basket">Basket</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Admin Password</label>
                    <input type="password" id="edit_product_admin_password" class="form-control" placeholder="Enter your admin password" required>
                </div>
                <button type="submit" class="btn btn-primary">Update Product</button>
            </form>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

    <script>
        // Load initial data
        loadUsers();
        loadProducts();

        // Tab switching
        function switchTab(tab) {
            // Update tab buttons
            document.getElementById('tab-users').classList.remove('active');
            document.getElementById('tab-products').classList.remove('active');
            
            if (tab === 'users') {
                document.getElementById('tab-users').classList.add('active');
                document.getElementById('users-content').style.display = 'block';
                document.getElementById('products-content').style.display = 'none';
                loadUsers();
            } else {
                document.getElementById('tab-products').classList.add('active');
                document.getElementById('users-content').style.display = 'none';
                document.getElementById('products-content').style.display = 'block';
                loadProducts();
            }
        }
        // Load users
        function loadUsers() {
            fetch('dashboard.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_users'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayUsers(data.data);
                }
            })
            .catch(error => {
                showToast('Error loading users', 'error');
            });
        }

        // Display users table
        function displayUsers(users) {
            let html = `
                <table>
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Contact</th>
                            <th>Type</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            users.forEach(user => {
                const date = new Date(user.created_at).toLocaleDateString();
                html += `
                    <tr>
                        <td><strong>${escapeHtml(user.username)}</strong></td>
                        <td>
                            <small>${user.email ? escapeHtml(user.email) : 'No email'}</small><br>
                            <small>${escapeHtml(user.phone_number)}</small>
                        </td>
                        <td>
                            <span class="user-type-badge type-${user.user_type}">${user.user_type}</span>
                        </td>
                        <td>${date}</td>
                        <td>
                            <button class="action-btn edit-btn" onclick="showEditUserModal('${user.id}', '${escapeHtml(user.username)}', '${user.user_type}')">
                                <i class="fas fa-edit"></i> Edit Type
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += '</tbody></table>';
            document.getElementById('users-table-container').innerHTML = html;
        }

        // Load products
        function loadProducts() {
            fetch('dashboard.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_products'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayProducts(data.data);
                }
            })
            .catch(error => {
                showToast('Error loading products', 'error');
            });
        }

        // Display products table
        function displayProducts(products) {
            if (!products || products.length === 0) {
                document.getElementById('products-table-container').innerHTML = '<p style="text-align: center; padding: 30px;">No products found. Add your first product!</p>';
                return;
            }

            let html = `
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Price (UGX)</th>
                            <th>Category</th>
                            <th>Unit</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            products.forEach(product => {
                // Format the date
                const addedDate = product.created_at ? new Date(product.created_at).toLocaleDateString() : 'N/A';
                
                // Format unit for display
                let unitDisplay = product.unit || 'kg';
                // Add common unit symbols
                const unitSymbols = {
                    'kg': 'kg',
                    'gram': 'g',
                    'liter': 'L',
                    'milliliter': 'ml',
                    'bunch': 'bunch',
                    'piece': 'pc',
                    'dozen': 'doz',
                    'crate': 'crate',
                    'sack': 'sack',
                    'basket': 'basket',
                    'other': ''
                };
                unitDisplay = unitSymbols[unitDisplay] || unitDisplay;
                
                html += `
                    <tr>
                        <td><strong>${escapeHtml(product.name)}</strong></td>
                        <td>${Number(product.price).toLocaleString()}</td>
                        <td>${escapeHtml(product.category || 'other')}</td>
                        <td>${escapeHtml(unitDisplay)}</td>
                        <td>${addedDate}</td>
                        <td>
                            <button class="action-btn edit-btn" onclick="showEditProductModal(${product.id}, '${escapeHtml(product.name)}', ${product.price}, '${escapeHtml(product.category || '')}', '${escapeHtml(product.unit || 'kg')}')">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += '</tbody></table>';
            document.getElementById('products-table-container').innerHTML = html;
        }

        // Show edit user modal
        function showEditUserModal(userId, username, currentType) {
            document.getElementById('edit_user_id').value = userId;
            document.getElementById('edit_username').value = username;
            document.getElementById('edit_current_type').value = currentType;
            document.getElementById('edit_new_type').value = currentType;
            document.getElementById('edit_admin_password').value = '';
            document.getElementById('editUserModal').style.display = 'block';
        }

        // Update user type
        function updateUserType(event) {
            event.preventDefault();

            const formData = new FormData();
            formData.append('action', 'update_user_type');
            formData.append('user_id', document.getElementById('edit_user_id').value);
            formData.append('new_type', document.getElementById('edit_new_type').value);
            formData.append('admin_password', document.getElementById('edit_admin_password').value);

            fetch('dashboard.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeModal('editUserModal');
                    loadUsers(); // Reload users
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error updating user type', 'error');
            });
        }

        // Show add product modal
        function showAddProductModal() {
            document.getElementById('addProductForm').reset();
            document.getElementById('addProductModal').style.display = 'block';
        }
        // Add product
        function addProduct(event) {
            event.preventDefault();

            const formData = new FormData();
            formData.append('action', 'add_product');
            formData.append('name', document.getElementById('add_product_name').value);
            formData.append('price', document.getElementById('add_product_price').value);
            formData.append('category', document.getElementById('add_product_category').value);
            formData.append('unit', document.getElementById('add_product_unit').value);
            formData.append('admin_password', document.getElementById('add_admin_password').value);

            fetch('dashboard.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeModal('addProductModal');
                    loadProducts(); // Reload products
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error adding product: ' + error, 'error');
            });
        }

        // Show edit product modal
        function showEditProductModal(id, name, price, category, unit) {
            document.getElementById('edit_product_id').value = id;
            document.getElementById('edit_product_name').value = name;
            document.getElementById('edit_product_price').value = price;
            document.getElementById('edit_product_category').value = category;
            document.getElementById('edit_product_unit').value = unit || 'kg';
            document.getElementById('edit_product_admin_password').value = ''; // Clear password field
            document.getElementById('editProductModal').style.display = 'block';
        }


        // Edit product
        function editProduct(event) {
            event.preventDefault();

            const formData = new FormData();
            formData.append('action', 'edit_product');
            formData.append('id', document.getElementById('edit_product_id').value);
            formData.append('name', document.getElementById('edit_product_name').value);
            formData.append('price', document.getElementById('edit_product_price').value);
            formData.append('category', document.getElementById('edit_product_category').value);
            formData.append('unit', document.getElementById('edit_product_unit').value);
            formData.append('admin_password', document.getElementById('edit_product_admin_password').value);

            fetch('dashboard.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    closeModal('editProductModal');
                    loadProducts(); // Reload products
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(error => {
                showToast('Error updating product: ' + error, 'error');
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