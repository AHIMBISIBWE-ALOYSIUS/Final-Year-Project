<?php
require_once 'config/auth.php';
$auth = new Auth();

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$current_user = $auth->getCurrentUser();
$message = '';
$error = '';

// Handle profile picture upload
if (isset($_POST['upload_picture'])) {
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $target_dir = "uploads/profile_pictures/";
        
        // Create directory if it doesn't exist
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        $file = $_FILES['profile_picture'];
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/webp'];
        $max_size = 2 * 1024 * 1024; // 2MB
        
        // Validate file type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mime_type, $allowed_types)) {
            $error = "Invalid file type. Please upload JPEG, PNG, GIF, or WEBP images.";
        } elseif ($file['size'] > $max_size) {
            $error = "File size too large. Maximum size is 2MB.";
        } else {
            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'profile_' . $current_user['id'] . '_' . time() . '.' . $extension;
            $target_file = $target_dir . $filename;
            
            // Delete old profile picture if not default
            if ($current_user['profile_picture'] && $current_user['profile_picture'] !== 'default.jpg') {
                $old_file = $target_dir . $current_user['profile_picture'];
                if (file_exists($old_file)) {
                    unlink($old_file);
                }
            }
            
            if (move_uploaded_file($file['tmp_name'], $target_file)) {
                // Update database with new profile picture
                $success = $auth->execute(
                    "UPDATE users SET profile_picture = ? WHERE id = ?",
                    [$filename, $current_user['id']]
                );
                
                if ($success !== false) {
                    $message = "Profile picture updated successfully";
                    // Refresh user data
                    $current_user = $auth->getCurrentUser();
                } else {
                    $error = "Failed to update profile picture in database";
                }
            } else {
                $error = "Failed to upload file";
            }
        }
    } else {
        $error = "Please select a file to upload";
    }
}

// Handle remove profile picture
if (isset($_POST['remove_picture'])) {
    if ($current_user['profile_picture'] && $current_user['profile_picture'] !== 'default.jpg') {
        $target_dir = "uploads/profile_pictures/";
        $old_file = $target_dir . $current_user['profile_picture'];
        if (file_exists($old_file)) {
            unlink($old_file);
        }
    }
    
    $success = $auth->execute(
        "UPDATE users SET profile_picture = 'default.jpg' WHERE id = ?",
        [$current_user['id']]
    );
    
    if ($success !== false) {
        $message = "Profile picture removed";
        $current_user = $auth->getCurrentUser();
    } else {
        $error = "Failed to remove profile picture";
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_profile'])) {
        try {
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $phone = trim($_POST['phone']);
            $recovery_email = trim($_POST['recovery_email']);
            $recovery_phone = trim($_POST['recovery_phone']);
            
            // Validate recovery contacts are different
            if (!empty($email) && $recovery_email === $email) {
                $error = "Recovery email must be different from primary email";
            } elseif ($recovery_phone === $phone) {
                $error = "Recovery phone must be different from primary phone";
            } else {
                // Update user profile using execute method
                $query = "UPDATE users SET username = ?, email = ?, phone_number = ?, recovery_email = ?, recovery_phone = ? WHERE id = ?";
                $params = [$username, $email, $phone, $recovery_email, $recovery_phone, $current_user['id']];
                
                $success = $auth->execute($query, $params);
                
                if ($success !== false) {
                    $message = "Profile updated successfully";
                    // Refresh user data
                    $current_user = $auth->getCurrentUser();
                } else {
                    $error = "Failed to update profile";
                }
            }
        } catch (Exception $e) {
            // Check for duplicate entry error
            if (strpos($e->getMessage(), '1062') !== false) {
                $error = "Username, email, or phone number already exists";
            } else {
                $error = "Error: " . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Get user's current password using query method
        $query = "SELECT password FROM users WHERE id = ?";
        $result = $auth->query($query, [$current_user['id']]);
        
        if ($result && count($result) > 0) {
            $user = $result[0];
            
            if (!password_verify($current_password, $user['password'])) {
                $error = "Current password is incorrect";
            } elseif ($new_password !== $confirm_password) {
                $error = "New passwords do not match";
            } elseif (strlen($new_password) < 8) {
                $error = "Password must be at least 8 characters long";
            } else {
                // Update password using execute method
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $query = "UPDATE users SET password = ? WHERE id = ?";
                $success = $auth->execute($query, [$hashed_password, $current_user['id']]);
                
                if ($success !== false) {
                    $message = "Password changed successfully";
                } else {
                    $error = "Failed to change password";
                }
            }
        } else {
            $error = "User not found";
        }
    }
}

// Get profile picture URL
$profile_pic_url = 'assets/default-avatar.png';
if ($current_user['profile_picture'] && $current_user['profile_picture'] !== 'default.jpg') {
    $profile_pic_url = 'uploads/profile_pictures/' . $current_user['profile_picture'];
}

include "includes/header.php";
?>
    <style>
        /* Main Content */
        .main-content {
            flex: 1;
            padding: 15px;
            padding-bottom: 70px;
            max-width: 600px;
            margin: 0 auto;
            width: 100%;
        }

        /* Profile Header */
        .profile-header {
            background: var(--white);
            border-radius: 18px;
            padding: 25px 15px;
            text-align: center;
            margin-bottom: 15px;
            box-shadow: var(--shadow);
            position: relative;
        }

        .profile-avatar-container {
            position: relative;
            width: 100px;
            height: 100px;
            margin: 0 auto 15px;
            cursor: pointer;
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            overflow: hidden;
            border: 4px solid var(--primary-orange);
            background: var(--light-gray);
            box-shadow: var(--shadow);
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-avatar i {
            font-size: 60px;
            color: var(--medium-gray);
            line-height: 100px;
        }

        .avatar-overlay {
            position: absolute;
            bottom: 0;
            right: 0;
            width: 32px;
            height: 32px;
            background: var(--primary-orange);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 14px;
            border: 2px solid white;
            cursor: pointer;
            transition: all 0.3s;
        }

        .avatar-overlay:hover {
            background: var(--light-orange);
            transform: scale(1.1);
        }

        .profile-name {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--dark-gray);
        }

        .profile-badge {
            background: var(--soft-orange);
            color: var(--primary-orange);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-block;
            text-transform: capitalize;
        }

        .profile-badge i {
            margin-right: 4px;
            font-size: 12px;
        }

        .member-since {
            margin-top: 8px;
            color: var(--medium-gray);
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        /* Profile Picture Modal */
        .picture-modal {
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

        .picture-modal-content {
            background: var(--white);
            border-radius: 18px;
            padding: 20px;
            max-width: 350px;
            width: 100%;
        }

        .picture-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .picture-modal-header h3 {
            font-size: 18px;
            color: var(--dark-gray);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .picture-modal-header i {
            color: var(--primary-orange);
        }

        .close-modal {
            font-size: 22px;
            cursor: pointer;
            color: var(--medium-gray);
        }

        .close-modal:hover {
            color: var(--danger);
        }

        .upload-area {
            border: 2px dashed #e0e0e0;
            border-radius: 12px;
            padding: 25px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 15px;
        }

        .upload-area:hover {
            border-color: var(--primary-orange);
            background: var(--soft-orange);
        }

        .upload-area i {
            font-size: 36px;
            color: var(--primary-orange);
            margin-bottom: 8px;
        }

        .upload-area p {
            color: var(--dark-gray);
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .upload-area small {
            color: var(--medium-gray);
            font-size: 11px;
        }

        .preview-image {
            width: 100%;
            max-height: 200px;
            object-fit: contain;
            border-radius: 8px;
            margin-bottom: 15px;
            display: none;
        }

        .modal-actions {
            display: flex;
            gap: 8px;
        }

        .modal-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .btn-primary {
            background: var(--primary-orange);
            color: white;
        }

        .btn-primary:hover:not(:disabled) {
            background: var(--light-orange);
        }

        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-danger {
            background: #ffebee;
            color: var(--danger);
        }

        .btn-danger:hover {
            background: var(--danger);
            color: white;
        }

        .btn-secondary {
            background: var(--light-gray);
            color: var(--medium-gray);
        }

        .btn-secondary:hover {
            background: var(--medium-gray);
            color: white;
        }

        /* Cards */
        .card {
            background: var(--white);
            border-radius: 16px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: var(--shadow);
        }

        .card-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 15px;
            color: var(--dark-gray);
            font-size: 16px;
            font-weight: 600;
        }

        .card-title i {
            color: var(--primary-orange);
            font-size: 16px;
        }

        /* Form */
        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: var(--dark-gray);
            font-size: 13px;
        }

        .input-group {
            position: relative;
        }

        .input-group i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--medium-gray);
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 12px 12px 40px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 13px;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-orange);
        }

        .form-control:read-only {
            background: var(--light-gray);
            cursor: not-allowed;
        }

        .form-group small {
            color: var(--medium-gray);
            font-size: 11px;
            margin-top: 3px;
            display: block;
        }

        .btn {
            padding: 12px 15px;
            border: none;
            border-radius: 8px;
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

        .btn-danger {
            background: var(--danger);
            color: var(--white);
            width: 100%;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary-orange);
            color: var(--primary-orange);
            width: 100%;
        }

        .btn-outline:hover {
            background: var(--soft-orange);
        }

        /* Alert */
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .alert-success {
            background: #e8f5e9;
            color: var(--primary-green);
            border: 1px solid #a5d6a7;
        }

        .alert-error {
            background: #ffebee;
            color: var(--danger);
            border: 1px solid #ef9a9a;
        }

        .alert i {
            font-size: 16px;
        }

        /* Toggle sections */
        .section-toggle {
            background: var(--white);
            border-radius: 8px;
            padding: 12px 15px;
            margin-bottom: 8px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
        }

        .section-toggle h3 {
            font-size: 15px;
            color: var(--dark-gray);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .section-toggle h3 i {
            color: var(--primary-orange);
            font-size: 14px;
        }

        .section-toggle i {
            color: var(--primary-orange);
            transition: transform 0.3s;
            font-size: 14px;
        }

        .section-toggle.active i {
            transform: rotate(180deg);
        }

        .section-content {
            display: none;
            padding: 15px;
            background: var(--white);
            border-radius: 0 0 8px 8px;
            margin-top: -5px;
            margin-bottom: 15px;
            box-shadow: var(--shadow);
        }

        .section-content.show {
            display: block;
        }

        /* Account Info */
        .info-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid var(--light-gray);
            font-size: 13px;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-item i {
            width: 20px;
            color: var(--primary-orange);
            font-size: 14px;
        }

        .info-item strong {
            color: var(--dark-gray);
            min-width: 90px;
        }

        .info-item span {
            color: var(--medium-gray);
        }

        .status-active {
            color: var(--success) !important;
            font-weight: 600;
        }

        /* Logout button */
        .logout-section {
            margin-top: 25px;
            text-align: center;
        }

        .logout-btn {
            background: var(--danger);
            color: var(--white);
            border: none;
            padding: 10px 25px;
            border-radius: 25px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .logout-btn:hover {
            background: #c82333;
            transform: scale(1.05);
        }

        .logout-btn i {
            font-size: 14px;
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
            z-index: 3000;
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

            .profile-header {
                padding: 30px 20px;
            }

            .profile-name {
                font-size: 24px;
            }

            .card-title {
                font-size: 18px;
            }

            .form-control {
                padding: 15px 15px 15px 45px;
                font-size: 14px;
            }

            .btn {
                padding: 15px 20px;
                font-size: 16px;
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
            <h1>My Profile</h1>
        </div>
        <div style="width: 24px;"></div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Alert Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Profile Header with Avatar -->
        <div class="profile-header">
            <div class="profile-avatar-container" onclick="openPictureModal()">
                <div class="profile-avatar">
                    <?php if ($profile_pic_url && $profile_pic_url !== 'assets/default-avatar.png'): ?>
                        <img src="<?php echo htmlspecialchars($profile_pic_url); ?>" alt="Profile Picture">
                    <?php else: ?>
                        <i class="fas fa-user-circle"></i>
                    <?php endif; ?>
                </div>
                <div class="avatar-overlay">
                    <i class="fas fa-camera"></i>
                </div>
            </div>
            <h2 class="profile-name"><?php echo htmlspecialchars($current_user['username']); ?></h2>
            <span class="profile-badge">
                <i class="fas <?php echo $current_user['user_type'] == 'farmer' ? 'fa-tractor' : ($current_user['user_type'] == 'admin' ? 'fa-shield-alt' : 'fa-user'); ?>"></i>
                <?php echo ucfirst($current_user['user_type']); ?>
            </span>
            <p class="member-since">
                <i class="fas fa-calendar-alt"></i> 
                Member since <?php echo date('F Y', strtotime($current_user['created_at'])); ?>
            </p>
        </div>

        <!-- Profile Picture Modal -->
        <div id="pictureModal" class="picture-modal">
            <div class="picture-modal-content">
                <div class="picture-modal-header">
                    <h3><i class="fas fa-camera"></i> Profile Picture</h3>
                    <span class="close-modal" onclick="closePictureModal()">&times;</span>
                </div>
                
                <form id="pictureForm" method="POST" enctype="multipart/form-data">
                    <div class="upload-area" onclick="document.getElementById('pictureInput').click()">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p>Click to upload image</p>
                        <small>JPG, PNG, GIF, WEBP (Max 2MB)</small>
                    </div>
                    
                    <input type="file" id="pictureInput" name="profile_picture" accept="image/*" style="display: none;" onchange="previewImage(this)">
                    
                    <img id="imagePreview" class="preview-image" src="#" alt="Preview">
                    
                    <div class="modal-actions">
                        <button type="submit" name="upload_picture" class="modal-btn btn-primary" id="uploadBtn" disabled>
                            <i class="fas fa-upload"></i> Upload
                        </button>
                        
                        <?php if ($current_user['profile_picture'] && $current_user['profile_picture'] !== 'default.jpg'): ?>
                            <button type="submit" name="remove_picture" class="modal-btn btn-danger" onclick="return confirm('Remove profile picture?')">
                                <i class="fas fa-trash"></i> Remove
                            </button>
                        <?php endif; ?>
                        
                        <button type="button" class="modal-btn btn-secondary" onclick="closePictureModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Profile Information Section -->
        <div class="card">
            <div class="card-title">
                <i class="fas fa-id-card"></i>
                <h3>Profile Information</h3>
            </div>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username</label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" class="form-control" name="username" value="<?php echo htmlspecialchars($current_user['username']); ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($current_user['email'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Phone Number</label>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($current_user['phone_number']); ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Recovery Email</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" name="recovery_email" value="<?php echo htmlspecialchars($current_user['recovery_email'] ?? ''); ?>" required>
                    </div>
                    <small>Must be different from primary email</small>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Recovery Phone</label>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" class="form-control" name="recovery_phone" value="<?php echo htmlspecialchars($current_user['recovery_phone'] ?? ''); ?>" required>
                    </div>
                    <small>Must be different from primary phone</small>
                </div>

                <button type="submit" name="update_profile" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </form>
        </div>

        <!-- Change Password Section -->
        <div class="section-toggle" onclick="toggleSection('password-section')">
            <h3><i class="fas fa-lock"></i> Change Password</h3>
            <i class="fas fa-chevron-down"></i>
        </div>
        <div id="password-section" class="section-content">
            <form method="POST" action="">
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" class="form-control" name="current_password" placeholder="Enter current password" required>
                </div>

                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" class="form-control" name="new_password" placeholder="Enter new password (min. 8 characters)" required>
                </div>

                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" class="form-control" name="confirm_password" placeholder="Confirm new password" required>
                </div>

                <button type="submit" name="change_password" class="btn btn-outline">
                    <i class="fas fa-key"></i> Change Password
                </button>
            </form>
        </div>

        <!-- Account Info Section -->
        <div class="section-toggle" onclick="toggleSection('account-section')">
            <h3><i class="fas fa-info-circle"></i> Account Information</h3>
            <i class="fas fa-chevron-down"></i>
        </div>
        <div id="account-section" class="section-content">
            <div class="info-item">
                <i class="fas fa-id"></i>
                <strong>User ID:</strong>
                <span>#<?php echo $current_user['id']; ?></span>
            </div>
            <div class="info-item">
                <i class="fas fa-clock"></i>
                <strong>Last Login:</strong>
                <span>
                    <?php 
                    if (isset($current_user['last_login']) && $current_user['last_login']) {
                        echo date('M d, Y H:i', strtotime($current_user['last_login']));
                    } else {
                        echo 'First login';
                    }
                    ?>
                </span>
            </div>
            <div class="info-item">
                <i class="fas fa-shield-alt"></i>
                <strong>Account Status:</strong>
                <span class="status-active">Active</span>
            </div>
        </div>

        <!-- Logout Button -->
        <div class="logout-section">
            <a href="logout.php" class="logout-btn" onclick="return confirm('Are you sure you want to logout?');">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast" style="display: none;"></div>

    <!-- Bottom Navigation -->
    <?php include 'includes/bottom_nav.php'; ?>

<script>
    // Toggle sections
    function toggleSection(sectionId) {
        const section = document.getElementById(sectionId);
        const toggle = section.previousElementSibling;
        
        section.classList.toggle('show');
        toggle.classList.toggle('active');
    }

    // Profile picture modal
    function openPictureModal() {
        document.getElementById('pictureModal').style.display = 'flex';
    }

    function closePictureModal() {
        document.getElementById('pictureModal').style.display = 'none';
        document.getElementById('pictureInput').value = '';
        document.getElementById('imagePreview').style.display = 'none';
        document.getElementById('uploadBtn').disabled = true;
    }

    // Preview image before upload
    function previewImage(input) {
        const preview = document.getElementById('imagePreview');
        const uploadBtn = document.getElementById('uploadBtn');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
                uploadBtn.disabled = false;
            }
            
            reader.readAsDataURL(input.files[0]);
        }
    }

    // Profile form validation
    document.querySelector('form[action=""]').addEventListener('submit', function(e) {
        // Check if this is the profile update form
        if (e.target.querySelector('input[name="update_profile"]')) {
            const primaryPhone = document.querySelector('input[name="phone"]').value;
            const recoveryPhone = document.querySelector('input[name="recovery_phone"]').value;
            const primaryEmail = document.querySelector('input[name="email"]').value;
            const recoveryEmail = document.querySelector('input[name="recovery_email"]').value;

            if (primaryPhone === recoveryPhone) {
                e.preventDefault();
                showToast('Recovery phone must be different from primary phone!', 'error');
                return false;
            }

            if (primaryEmail && primaryEmail === recoveryEmail) {
                e.preventDefault();
                showToast('Recovery email must be different from primary email!', 'error');
                return false;
            }
        }
    });

    // Password change validation
    document.querySelector('form button[name="change_password"]')?.addEventListener('click', function(e) {
        const form = this.closest('form');
        const newPass = form.querySelector('input[name="new_password"]').value;
        const confirmPass = form.querySelector('input[name="confirm_password"]').value;

        if (newPass.length < 8) {
            e.preventDefault();
            showToast('Password must be at least 8 characters long!', 'error');
            return false;
        }

        if (newPass !== confirmPass) {
            e.preventDefault();
            showToast('New passwords do not match!', 'error');
            return false;
        }
    });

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

    // Close alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            alert.style.display = 'none';
        });
    }, 5000);

    // Close modal when clicking outside
    window.onclick = function(event) {
        const modal = document.getElementById('pictureModal');
        if (event.target === modal) {
            closePictureModal();
        }
    }
</script>
</body>
</html>