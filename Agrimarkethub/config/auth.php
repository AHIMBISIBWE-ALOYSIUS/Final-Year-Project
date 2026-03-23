<?php
session_start();
require_once 'database.php';

class Auth {
    private $conn;
    private $db;

    public function __construct() {
        $this->db = new Database();
        $this->conn = $this->db->getConnection();
    }

    /**
     * Get database connection
     * @return PDO The database connection object
     */
    public function getConnection() {
        return $this->conn;
    }

    /**
     * Execute a query and return results
     * @param string $query SQL query
     * @param array $params Parameters for prepared statement
     * @return array|false Query results or false on failure
     */
    public function query($query, $params = []) {
        try {
            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Query error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Execute a statement and return row count
     * @param string $query SQL query
     * @param array $params Parameters for prepared statement
     * @return int|false Number of affected rows or false on failure
     */
    public function execute($query, $params = []) {
        try {
            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log("Execute error: " . $e->getMessage());
            return false;
        }
    }
    // Register new user
    public function register($username, $email, $phone, $password, $recovery_email, $recovery_phone, $user_type) {
        try {
            // Validate inputs
            if (empty($username) || empty($phone) || empty($password)) {
                return ["success" => false, "message" => "Username, phone, and password are required"];
            }

            // Check if username already exists
            $query = "SELECT id FROM users WHERE username = :username OR phone_number = :phone";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':phone', $phone);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                return ["success" => false, "message" => "Username or phone number already exists"];
            }

            // Validate recovery contact is different from main contact
            if (!empty($email) && $recovery_email === $email) {
                return ["success" => false, "message" => "Recovery email must be different from primary email"];
            }

            if ($recovery_phone === $phone) {
                return ["success" => false, "message" => "Recovery phone must be different from primary phone"];
            }

            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            // Insert user
            $query = "INSERT INTO users (username, email, phone_number, password, recovery_email, recovery_phone, user_type) 
                      VALUES (:username, :email, :phone, :password, :recovery_email, :recovery_phone, :user_type)";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':phone', $phone);
            $stmt->bindParam(':password', $hashed_password);
            $stmt->bindParam(':recovery_email', $recovery_email);
            $stmt->bindParam(':recovery_phone', $recovery_phone);
            $stmt->bindParam(':user_type', $user_type);

            if ($stmt->execute()) {
                $user_id = $this->conn->lastInsertId();
                $this->createSession($user_id);
                return ["success" => true, "message" => "Registration successful"];
            } else {
                return ["success" => false, "message" => "Registration failed"];
            }
        } catch(PDOException $e) {
            return ["success" => false, "message" => "Database error: " . $e->getMessage()];
        }
    }

    // Login user
    public function login($login_input, $password) {
        try {
            // Check if input is email, phone, or username
            $query = "SELECT id, username, email, phone_number, password, user_type, is_active 
                      FROM users 
                      WHERE username = :input OR email = :input OR phone_number = :input";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':input', $login_input);
            $stmt->execute();

            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                // Check if account is active
                if (!$user['is_active']) {
                    $this->logAttempt($user['id'], false, $_SERVER['REMOTE_ADDR']);
                    return ["success" => false, "message" => "Account is deactivated. Contact admin."];
                }

                // Verify password
                if (password_verify($password, $user['password'])) {
                    $this->logAttempt($user['id'], true, $_SERVER['REMOTE_ADDR']);
                    $this->createSession($user['id']);
                    
                    // Update last login
                    $update_query = "UPDATE users SET last_login = NOW() WHERE id = :id";
                    $update_stmt = $this->conn->prepare($update_query);
                    $update_stmt->bindParam(':id', $user['id']);
                    $update_stmt->execute();

                    return ["success" => true, "message" => "Login successful", "user_type" => $user['user_type']];
                } else {
                    $this->logAttempt($user['id'], false, $_SERVER['REMOTE_ADDR']);
                    return ["success" => false, "message" => "Invalid password"];
                }
            } else {
                $this->logAttempt(null, false, $_SERVER['REMOTE_ADDR']);
                return ["success" => false, "message" => "User not found"];
            }
        } catch(PDOException $e) {
            return ["success" => false, "message" => "Database error: " . $e->getMessage()];
        }
    }

    // Create user session
    private function createSession($user_id) {
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
        $ip = $_SERVER['REMOTE_ADDR'];
        $user_agent = $_SERVER['HTTP_USER_AGENT'];

        $query = "INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, expires_at) 
                  VALUES (:user_id, :token, :ip, :user_agent, :expires)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':token', $token);
        $stmt->bindParam(':ip', $ip);
        $stmt->bindParam(':user_agent', $user_agent);
        $stmt->bindParam(':expires', $expires);
        $stmt->execute();

        $_SESSION['user_id'] = $user_id;
        $_SESSION['session_token'] = $token;
    }

    // Log login attempts
    private function logAttempt($user_id, $success, $ip) {
        $query = "INSERT INTO login_attempts (user_id, ip_address, success) VALUES (:user_id, :ip, :success)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':ip', $ip);
        $stmt->bindParam(':success', $success, PDO::PARAM_BOOL);
        $stmt->execute();
    }

    // Check if user is logged in
    public function isLoggedIn() {
        if (isset($_SESSION['user_id']) && isset($_SESSION['session_token'])) {
            $query = "SELECT * FROM user_sessions 
                      WHERE user_id = :user_id AND session_token = :token AND expires_at > NOW()";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $_SESSION['user_id']);
            $stmt->bindParam(':token', $_SESSION['session_token']);
            $stmt->execute();

            if ($stmt->rowCount() == 1) {
                return true;
            }
        }
        return false;
    }

    // Get current user data
    /**
     * Get current user data
     * @return array|null User data or null if not logged in
     */
    public function getCurrentUser() {
        if ($this->isLoggedIn()) {
            $query = "SELECT id, username, email, phone_number, user_type, profile_picture, 
                            created_at, last_login, recovery_email, recovery_phone, is_active 
                    FROM users WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $_SESSION['user_id']);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Ensure all keys exist
            if ($user) {
                $defaults = [
                    'recovery_email' => null,
                    'recovery_phone' => null,
                    'last_login' => null,
                    'profile_picture' => 'default.jpg',
                    'is_active' => true
                ];
                return array_merge($defaults, $user);
            }
            return null;
        }
        return null;
    }
    /**
     * Verify admin password for sensitive operations
     * @param string $password The password to verify
     * @return boolean True if password matches current admin user
     */
    public function verifyAdminPassword($password) {
        if (!$this->isLoggedIn()) {
            error_log("Password verification failed: User not logged in");
            return false;
        }
        
        try {
            // Get current user's password from database
            $query = "SELECT password FROM users WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $_SESSION['user_id']);
            $stmt->execute();
            
            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $result = password_verify($password, $user['password']);
                
                if (!$result) {
                    error_log("Password verification failed: Invalid password for user ID: " . $_SESSION['user_id']);
                }
                
                return $result;
            } else {
                error_log("Password verification failed: User not found in database");
                return false;
            }
        } catch (PDOException $e) {
            error_log("Password verification error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update user type (admin only)
     * @param int $user_id User ID to update
     * @param string $new_type New user type
     * @param string $admin_password Admin password for verification
     * @return array Result with success status and message
     */
    public function updateUserType($user_id, $new_type, $admin_password) {
        // First verify admin password
        if (!$this->verifyAdminPassword($admin_password)) {
            return ["success" => false, "message" => "Invalid admin password"];
        }
        
        // Check if valid user type
        $valid_types = ['admin', 'farmer', 'buyer'];
        if (!in_array($new_type, $valid_types)) {
            return ["success" => false, "message" => "Invalid user type"];
        }
        
        try {
            $query = "UPDATE users SET user_type = :type WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':type', $new_type);
            $stmt->bindParam(':id', $user_id);
            
            if ($stmt->execute()) {
                return ["success" => true, "message" => "User type updated successfully"];
            } else {
                return ["success" => false, "message" => "Failed to update user type"];
            }
        } catch (PDOException $e) {
            return ["success" => false, "message" => "Database error: " . $e->getMessage()];
        }
    }
    // Logout
    public function logout() {
        try {
            // Check if user is logged in
            if (isset($_SESSION['user_id']) && isset($_SESSION['session_token'])) {
                $user_id = $_SESSION['user_id'];
                $session_token = $_SESSION['session_token'];
                
                // Remove session from database
                $query = "DELETE FROM user_sessions WHERE user_id = :user_id AND session_token = :token";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->bindParam(':token', $session_token);
                $stmt->execute();
                
                // Also remove all expired sessions for this user
                $cleanup_query = "DELETE FROM user_sessions WHERE user_id = :user_id AND expires_at < NOW()";
                $cleanup_stmt = $this->conn->prepare($cleanup_query);
                $cleanup_stmt->bindParam(':user_id', $user_id);
                $cleanup_stmt->execute();
            }
            
            // Clear all session variables
            $_SESSION = array();
            
            // Destroy the session cookie
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params["path"], $params["domain"],
                    $params["secure"], $params["httponly"]
                );
            }
            
            // Destroy the session
            session_destroy();
            
            return ["success" => true, "message" => "Logged out successfully"];
            
        } catch (PDOException $e) {
            // Log error but still destroy session
            error_log("Logout error: " . $e->getMessage());
            
            // Still destroy the session even if database cleanup fails
            $_SESSION = array();
            session_destroy();
            
            return ["success" => true, "message" => "Logged out successfully"];
        }
    }

    /**
     * Clean up expired sessions (can be called periodically)
     * @return int Number of expired sessions removed
     */
    public function cleanupExpiredSessions() {
        try {
            $query = "DELETE FROM user_sessions WHERE expires_at < NOW()";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log("Session cleanup error: " . $e->getMessage());
            return 0;
        }
    }
}
?>