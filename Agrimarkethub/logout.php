<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include authentication class
require_once 'config/auth.php';

// Create auth instance
$auth = new Auth();

// Perform logout
$result = $auth->logout();

// Redirect to login page with message
if ($result['success']) {
    header("Location: login.php?message=loggedout");
} else {
    header("Location: login.php?error=logoutfailed");
}
exit();
?>