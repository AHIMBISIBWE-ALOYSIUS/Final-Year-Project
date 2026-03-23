<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get current page for active states
$current_page = basename($_SERVER['PHP_SELF']);

// Get user info if logged in
$current_user = null;
if (isset($auth) && $auth->isLoggedIn()) {
    $current_user = $auth->getCurrentUser();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>AgriMarketHub - <?php echo isset($page_title) ? $page_title : 'Dashboard'; ?></title>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Main Stylesheet -->
    <link rel="stylesheet" href="assets/styles.css">
    <!-- Page Specific Styles (if any) -->
    <?php if (isset($page_styles)): ?>
        <style><?php echo $page_styles; ?></style>
    <?php endif; ?>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <div class="logo">
            <i class="fas fa-leaf"></i>
            <h1>AgriMarketHub</h1>
        </div>
        <div class="header-icons">
            <?php if (isset($current_user) && $current_user): ?>
                <a href="cart.php" style="color: var(--dark-gray); position: relative; text-decoration: none; margin-right: 10px;">
                    <i class="fas fa-shopping-cart"></i>
                    <span id="cart-badge" style="position: absolute; top: -5px; right: -5px; background: var(--primary-orange); color: white; border-radius: 50%; padding: 2px 6px; font-size: 10px; display: none;">0</span>
                </a>
                <span class="user-badge">
                    <i class="fas <?php 
                        echo $current_user['user_type'] == 'farmer' ? 'fa-tractor' : 
                            ($current_user['user_type'] == 'admin' ? 'fa-shield-alt' : 'fa-user'); 
                    ?>"></i>
                    <?php echo ucfirst($current_user['user_type']); ?>
                </span>
            <?php else: ?>
                <a href="login.php" style="color: var(--dark-gray); text-decoration: none; margin-right: 10px;">
                    <i class="fas fa-sign-in-alt"></i> Login
                </a>
            <?php endif; ?>
            <i class="fas fa-bell"></i>
        </div>
    </div>