<?php
require_once 'config/auth.php';

$auth = new Auth();

// Redirect if already logged in
if ($auth->isLoggedIn()) {
    header("Location: index.php");
    exit();
}

$error = '';
$success = '';

// Check for logout message
if (isset($_GET['message']) && $_GET['message'] == 'loggedout') {
    $success = "You have been successfully logged out.";
}

// Check for error message
if (isset($_GET['error']) && $_GET['error'] == 'logoutfailed') {
    $error = "There was an issue logging out. Your session has been cleared.";
}

// Handle Login
if (isset($_POST['login'])) {
    $login_input = trim($_POST['login_input']);
    $password = $_POST['password'];
    
    $result = $auth->login($login_input, $password);
    
    if ($result['success']) {
        header("Location: index.php");
        exit();
    } else {
        $error = $result['message'];
    }
}

// Handle Registration
if (isset($_POST['register'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $recovery_email = trim($_POST['recovery_email']);
    $recovery_phone = trim($_POST['recovery_phone']);
    $user_type = $_POST['user_type'];
    
    // Validate password match
    if ($password !== $confirm_password) {
        $error = "Passwords do not match";
    } else {
        $result = $auth->register($username, $email, $phone, $password, $recovery_email, $recovery_phone, $user_type);
        
        if ($result['success']) {
            $success = "Registration successful! Please login.";
        } else {
            $error = $result['message'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>AgriMarketHub - Login / Sign Up</title>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        :root {
            --primary-green: #2E7D32;
            --light-green: #4CAF50;
            --soft-green: #E8F5E9;
            --primary-orange: #F57C00;
            --light-orange: #FFB74D;
            --soft-orange: #FFF3E0;
            --dark-gray: #333;
            --medium-gray: #666;
            --light-gray: #f5f5f5;
            --white: #ffffff;
            --shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        body {
            background: linear-gradient(135deg, var(--primary-green), var(--light-green));
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 450px;
        }

        .logo-section {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo-section i {
            font-size: 60px;
            color: var(--primary-orange);
            background: var(--white);
            width: 100px;
            height: 100px;
            line-height: 100px;
            border-radius: 50%;
            box-shadow: var(--shadow);
        }

        .logo-section h1 {
            color: var(--white);
            margin-top: 15px;
            font-size: 28px;
        }

        .toggle-container {
            display: flex;
            background: var(--white);
            border-radius: 50px;
            padding: 5px;
            margin-bottom: 30px;
            box-shadow: var(--shadow);
        }

        .toggle-btn {
            flex: 1;
            padding: 15px;
            border: none;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            background: transparent;
            color: var(--medium-gray);
        }

        .toggle-btn.active {
            background: var(--primary-orange);
            color: var(--white);
        }

        .form-container {
            background: var(--white);
            border-radius: 20px;
            padding: 30px;
            box-shadow: var(--shadow);
        }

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

        .input-group {
            position: relative;
        }

        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--medium-gray);
        }

        .form-control {
            width: 100%;
            padding: 15px 15px 15px 45px;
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
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary {
            background: var(--primary-orange);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--light-orange);
        }

        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ef9a9a;
        }

        .alert-success {
            background: #e8f5e9;
            color: var(--primary-green);
            border: 1px solid #a5d6a7;
        }

        .user-type-selector {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .user-type-btn {
            flex: 1;
            padding: 10px;
            border: 2px solid #e0e0e0;
            background: var(--white);
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
            text-align: center;
        }

        .user-type-btn i {
            display: block;
            font-size: 20px;
            margin-bottom: 5px;
        }

        .user-type-btn.active {
            border-color: var(--primary-orange);
            background: var(--soft-orange);
            color: var(--primary-orange);
        }

        .divider {
            text-align: center;
            margin: 20px 0;
            position: relative;
        }

        .divider::before {
            content: '';
            position: absolute;
            left: 0;
            top: 50%;
            width: 100%;
            height: 1px;
            background: #e0e0e0;
        }

        .divider span {
            background: var(--white);
            padding: 0 15px;
            position: relative;
            color: var(--medium-gray);
            font-size: 14px;
        }

        .recovery-info {
            background: var(--soft-green);
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 12px;
            color: var(--primary-green);
        }

        .recovery-info i {
            margin-right: 5px;
        }

        @media (max-width: 480px) {
            .container {
                padding: 10px;
            }
            
            .form-container {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="javascript:history.back()" class="back-btn">
            <i class="fas fa-arrow-left"></i>
        </a>
        <!-- Logo Section -->
        <div class="logo-section">
            <i class="fas fa-leaf"></i>
            <h1>AgriMarketHub</h1>
        </div>

        <!-- Toggle Buttons -->
        <div class="toggle-container">
            <button class="toggle-btn active" onclick="showLogin()" id="loginToggle">Login</button>
            <button class="toggle-btn" onclick="showRegister()" id="registerToggle">Sign Up</button>
        </div>

        <!-- Alert Messages -->
        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <!-- Login Form -->
        <div class="form-container" id="loginForm" style="display: block;">
            <form method="POST" action="">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username / Email / Phone</label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" class="form-control" name="login_input" placeholder="Enter username, email or phone" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Password</label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" name="password" placeholder="Enter password" required>
                    </div>
                </div>

                <button type="submit" name="login" class="btn btn-primary">Login</button>

                <div class="divider">
                    <span>Forgot Password?</span>
                </div>

                <p style="text-align: center; font-size: 14px; color: var(--medium-gray);">
                    Don't have an account? <a href="#" onclick="showRegister()" style="color: var(--primary-orange); text-decoration: none;">Sign Up</a>
                </p>
            </form>
        </div>

        <!-- Registration Form -->
        <div class="form-container" id="registerForm" style="display: none;">
            <form method="POST" action="" onsubmit="return validateForm()">
                <!-- User Type Selection -->
                <div class="user-type-selector">
                    <div class="user-type-btn active" onclick="selectUserType('farmer', this)">
                        <i class="fas fa-tractor"></i>
                        <span>Farmer</span>
                    </div>
                    <div class="user-type-btn" onclick="selectUserType('buyer', this)">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Buyer</span>
                    </div>
                    <!-- <div class="user-type-btn" onclick="selectUserType('admin', this)">
                        <i class="fas fa-cog"></i>
                        <span>Admin</span>
                    </div> -->
                </div>
                <input type="hidden" name="user_type" id="user_type" value="farmer">

                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username *</label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" class="form-control" name="username" placeholder="Choose a username" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email (Optional)</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" name="email" placeholder="Enter email">
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Phone Number *</label>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" class="form-control" name="phone" placeholder="e.g., +256700000000" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Password *</label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" name="password" id="password" placeholder="Create password" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Confirm Password *</label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" name="confirm_password" id="confirm_password" placeholder="Confirm password" required>
                    </div>
                </div>

                <div class="recovery-info">
                    <i class="fas fa-info-circle"></i>
                    Recovery contacts must be different from your primary contacts
                </div>

                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Recovery Email *</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" name="recovery_email" placeholder="Different from primary email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Recovery Phone *</label>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" class="form-control" name="recovery_phone" placeholder="Different from primary phone" required>
                    </div>
                </div>

                <button type="submit" name="register" class="btn btn-primary">Create Account</button>

                <div class="divider">
                    <span>Already have an account?</span>
                </div>

                <p style="text-align: center; font-size: 14px; color: var(--medium-gray);">
                    <a href="#" onclick="showLogin()" style="color: var(--primary-orange); text-decoration: none;">Login here</a>
                </p>
            </form>
        </div>
    </div>

    <script>
        // Toggle between login and register forms
        function showLogin() {
            document.getElementById('loginForm').style.display = 'block';
            document.getElementById('registerForm').style.display = 'none';
            document.getElementById('loginToggle').classList.add('active');
            document.getElementById('registerToggle').classList.remove('active');
        }

        function showRegister() {
            document.getElementById('loginForm').style.display = 'none';
            document.getElementById('registerForm').style.display = 'block';
            document.getElementById('loginToggle').classList.remove('active');
            document.getElementById('registerToggle').classList.add('active');
        }

        // Select user type
        function selectUserType(type, element) {
            document.getElementById('user_type').value = type;
            
            // Remove active class from all buttons
            const buttons = document.querySelectorAll('.user-type-btn');
            buttons.forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Add active class to clicked button
            element.classList.add('active');
        }

        // Form validation
        function validateForm() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const phone = document.querySelector('input[name="phone"]').value;
            const recoveryPhone = document.querySelector('input[name="recovery_phone"]').value;
            const email = document.querySelector('input[name="email"]').value;
            const recoveryEmail = document.querySelector('input[name="recovery_email"]').value;

            // Check password match
            if (password !== confirmPassword) {
                alert('Passwords do not match!');
                return false;
            }

            // Check password strength (minimum 8 characters)
            if (password.length < 8) {
                alert('Password must be at least 8 characters long!');
                return false;
            }

            // Check if recovery phone is different from primary phone
            if (phone === recoveryPhone) {
                alert('Recovery phone number must be different from your primary phone number!');
                return false;
            }

            // Check if recovery email is different from primary email (if email provided)
            if (email && email === recoveryEmail) {
                alert('Recovery email must be different from your primary email!');
                return false;
            }

            return true;
        }

        // Show registration form if there's an error (to keep form visible)
        <?php if (isset($_POST['register']) && $error): ?>
        window.onload = function() {
            showRegister();
        }
        <?php endif; ?>
    </script>
</body>
</html>