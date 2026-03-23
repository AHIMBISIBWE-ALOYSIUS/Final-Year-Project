<?php
// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>
<div class="bottom-nav">
    <a href="index.php" class="nav-item <?php echo $current_page == 'index.php' ? 'active' : ''; ?>">
        <i class="fas fa-home"></i>
        <span>Home</span>
    </a>
    
    <a href="farmers.php" class="nav-item <?php echo $current_page == 'farmers.php' ? 'active' : ''; ?>">
        <i class="fas fa-users"></i>
        <span>Farmers</span>
    </a>
    
    <?php if (isset($current_user) && $current_user['user_type'] == 'farmer'): ?>
    <a href="products.php" class="nav-item <?php echo $current_page == 'products.php' ? 'active' : ''; ?>">
        <i class="fas fa-box"></i>
        <span>Products</span>
    </a>
    
    <a href="orders.php" class="nav-item <?php echo $current_page == 'orders.php' ? 'active' : ''; ?>">
        <i class="fas fa-truck"></i>
        <span>Orders</span>
    </a>
    <?php endif; ?>
    
    <a href="cart.php" class="nav-item <?php echo $current_page == 'cart.php' ? 'active' : ''; ?>">
        <i class="fas fa-shopping-cart"></i>
        <span>Cart</span>
    </a>

    <?php if (isset($current_user) && $current_user['user_type'] == 'admin'): ?>
    <a href="dashboard.php" class="nav-item <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
        <i class="fas fa-tachometer-alt"></i>
        <span>Dashboard</span>
    </a>
    <?php endif; ?>
    <a href="profile.php" class="nav-item <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>">
        <i class="fas fa-user"></i>
        <span>Profile</span>
    </a>
</div>