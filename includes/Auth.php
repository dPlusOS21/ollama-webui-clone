<?php
class Auth {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    /**
     * Register a new user
     */
    public function register($username, $password, $email = null, $role = 'user') {
        // Username validation
        if (strlen($username) < 3) {
            throw new Exception('Username must be at least 3 characters');
        }
        
        if (strlen($username) > 50) {
            throw new Exception('Username cannot exceed 50 characters');
        }
        
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            throw new Exception('Username can only contain letters, numbers and underscores');
        }
        
        // Password validation
        $this->validatePassword($password);
        
        // Email validation if provided
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email');
        }
        
        // Check if username already exists
        if ($this->userExists($username)) {
            throw new Exception('Username already exists');
        }
        
        // Check if email already exists (if provided)
        if ($email && $this->emailExists($email)) {
            throw new Exception('Email already registered');
        }
        
        // Register user
        $pdo = $this->db->getConnection();
        
        try {
            $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, email, role, is_active) VALUES (?, ?, ?, ?, 1)");
            $result = $stmt->execute([
                $username, 
                password_hash($password, PASSWORD_DEFAULT),
                $email,
                $role
            ]);
        } catch (PDOException $e) {
            // Fallback for older database versions
            if (strpos($e->getMessage(), 'no column named') !== false) {
                $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?, ?)");
                $result = $stmt->execute([
                    $username, 
                    password_hash($password, PASSWORD_DEFAULT)
                ]);
            } else {
                throw $e;
            }
        }
        
        if (!$result) {
            throw new Exception('Error during registration');
        }
        
        // Registration log
        $this->logAction($pdo->lastInsertId(), 'register', 'success', 'New registered user');
        
        return true;
    }
    
    /**
     * User login with 2FA
     */
    public function login($username, $password) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Check login attempts
        if ($this->isAccountLocked($username)) {
            $this->logLogin($username, null, 'failed', 'Account blocked for too many attempts');
            throw new Exception('Your account is temporarily locked. Please try again in 15 minutes.');
        }
        
        if (!$user) {
            $this->logLogin($username, null, 'failed', 'Username not found');
            $this->recordFailedAttempt($username);
            return false;
        }
        
        // Check if account is active
        if (isset($user['is_active']) && $user['is_active'] == 0) {
            $this->logLogin($username, $user['id'], 'failed', 'Account disabled');
            throw new Exception('Account disabled. Contact your administrator.');
        }
        
        if (!password_verify($password, $user['password_hash'])) {
            $this->logLogin($username, $user['id'], 'failed', 'Incorrect password');
            $this->recordFailedAttempt($username);
            return false;
        }
        
        // Reset failed attempts
        $this->resetFailedAttempts($username);
        
        // 2FA verification
        if (isset($user['two_factor_enabled']) && $user['two_factor_enabled'] == 1) {
            // Save temporary session for 2FA
            $_SESSION['2fa_user_id'] = $user['id'];
            $_SESSION['2fa_username'] = $user['username'];
            $_SESSION['2fa_required'] = true;
            $_SESSION['2fa_timestamp'] = time();
            
            $this->logLogin($username, $user['id'], 'pending_2fa', 'Pending 2FA verification');
            
            return '2fa_required';
        }
        
        // Login completed
        $this->completeLogin($user);
        
        return true;
    }
    
    /**
     * Complete login after 2FA verification
     */
    public function completeLogin($user) {
        // Update last seen
        $this->updateLastLogin($user['id']);
        
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['user_role'] = $user['role'] ?? 'user';
        $_SESSION['login_time'] = time();
        
        // Remove 2FA variables if present
        unset($_SESSION['2fa_user_id']);
        unset($_SESSION['2fa_username']);
        unset($_SESSION['2fa_required']);
        unset($_SESSION['2fa_timestamp']);
        
        $this->logLogin($user['username'], $user['id'], 'success', 'Login completed');
    }
    
    /**
     * Verify 2FA code
     */
    public function verify2FA($code) {
        if (!isset($_SESSION['2fa_user_id']) || !isset($_SESSION['2fa_required'])) {
            return false;
        }
        
        // Check timeout (10 minutes)
        if (time() - $_SESSION['2fa_timestamp'] > 600) {
            $this->logout();
            throw new Exception('Your 2FA session has expired. Please log in again.');
        }
        
        require_once __DIR__ . '/TwoFactorAuth.php';
        $twoFA = new TwoFactorAuth($this->db);
        
        $userId = $_SESSION['2fa_user_id'];
        
        if ($twoFA->verifyUserCode($userId, $code)) {
            // Retrieve user info
            $pdo = $this->db->getConnection();
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                $this->completeLogin($user);
                return true;
            }
        }
        
        $this->logLogin($_SESSION['2fa_username'], $userId, 'failed', 'Incorrect 2FA code');
        return false;
    }
    
    /**
     * Change user password
     */
    public function changePassword($userId, $oldPassword, $newPassword) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            throw new Exception('User not found');
        }
        
        if (!password_verify($oldPassword, $user['password_hash'])) {
            $this->logAction($userId, 'change_password', 'failed', 'Incorrect current password');
            throw new Exception('Current password incorrect');
        }
        
        $this->validatePassword($newPassword);
        
        if (password_verify($newPassword, $user['password_hash'])) {
            throw new Exception('The new password must be different from the current one');
        }
        
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $result = $stmt->execute([
            password_hash($newPassword, PASSWORD_DEFAULT),
            $userId
        ]);
        
        if (!$result) {
            throw new Exception('Error updating password');
        }
        
        $this->logAction($userId, 'change_password', 'success', 'Password changed');
        
        return true;
    }
    
    /**
     * Create password reset token
     */
    public function createPasswordResetToken($email) {
        $pdo = $this->db->getConnection();
        
        // Find user by email
        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE email = ? AND is_active = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            // Do not reveal whether email exists or not
            return true;
        }
        
        // Generate secure token
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Save token
        $stmt = $pdo->prepare("
            INSERT INTO password_resets (user_id, token, expires_at) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$user['id'], $token, $expiresAt]);
        
        // Send email
        require_once __DIR__ . '/EmailManager.php';
        $emailManager = new EmailManager($this->db);
        
        if ($emailManager->isConfigured()) {
            $emailManager->sendPasswordResetEmail($email, $user['username'], $token);
        }
        
        $this->logAction($user['id'], 'password_reset_requested', 'success', 'Reset token created');
        
        return true;
    }
    
    /**
     * Password reset with token
     */
    public function resetPasswordWithToken($token, $newPassword) {
        $pdo = $this->db->getConnection();
        
        // Verify token
        $stmt = $pdo->prepare("
            SELECT pr.*, u.username 
            FROM password_resets pr
            JOIN users u ON pr.user_id = u.id
            WHERE pr.token = ? 
            AND pr.used = 0 
            AND pr.expires_at > CURRENT_TIMESTAMP
        ");
        $stmt->execute([$token]);
        $reset = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$reset) {
            throw new Exception('Invalid or expired token');
        }
        
        // Valid new password
        $this->validatePassword($newPassword);
        
        // Update password
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([
            password_hash($newPassword, PASSWORD_DEFAULT),
            $reset['user_id']
        ]);
        
        // Brand token as used
        $stmt = $pdo->prepare("UPDATE password_resets SET used = 1 WHERE id = ?");
        $stmt->execute([$reset['id']]);
        
        $this->logAction($reset['user_id'], 'password_reset_completed', 'success', 'Password reset via token');
        
        return true;
    }
    
    /**
     * Access log
     */
    private function logLogin($username, $userId, $status, $message) {
        try {
            $pdo = $this->db->getConnection();
            $stmt = $pdo->prepare("
                INSERT INTO login_logs (user_id, username, ip_address, user_agent, status, message) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId,
                $username,
                $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                $status,
                $message
            ]);
        } catch (Exception $e) {
            error_log("Error logging login: " . $e->getMessage());
        }
    }
    
    /**
     * Generic action log
     */
    private function logAction($userId, $action, $status, $message) {
        $this->logLogin(null, $userId, $status, "$action: $message");
    }
    
    /**
     * Check blocked account
     */
    private function isAccountLocked($username) {
        $maxAttempts = (int)$this->db->getSetting('max_login_attempts') ?: 5;
        $lockoutDuration = (int)$this->db->getSetting('login_lockout_duration') ?: 900; // 15 minuts
        
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as attempts 
            FROM login_logs 
            WHERE username = ? 
            AND status = 'failed' 
            AND created_at > datetime('now', '-' || ? || ' seconds')
        ");
        $stmt->execute([$username, $lockoutDuration]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result['attempts'] >= $maxAttempts;
    }
    
    /**
     * Log failed attempt
     */
    private function recordFailedAttempt($username) {
        // Already registered in logLogin
    }
    
    /**
     * Reset failed attempts
     */
    private function resetFailedAttempts($username) {
        // Logs remain, but the count automatically resets after timeout
    }
    
    /**
     * Password validation
     */
    private function validatePassword($password) {
        if (strlen($password) < 8) {
            throw new Exception('Password must be at least 8 characters long');
        }
        
        if (strlen($password) > 128) {
            throw new Exception('Password cannot exceed 128 characters');
        }
        
        $hasUpperCase = preg_match('/[A-Z]/', $password);
        $hasLowerCase = preg_match('/[a-z]/', $password);
        $hasNumber = preg_match('/[0-9]/', $password);
        
        if (!$hasUpperCase || !$hasLowerCase || !$hasNumber) {
            throw new Exception('Password must contain at least one uppercase letter, one lowercase letter and one number');
        }
        
        $commonPasswords = ['password', 'password123', '12345678', 'qwerty123', 'admin123'];
        if (in_array(strtolower($password), $commonPasswords)) {
            throw new Exception('Password too common, choose a more secure one');
        }
        
        return true;
    }
    
    private function userExists($username) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $stmt->execute([$username]);
        return $stmt->fetchColumn() > 0;
    }
    
    private function emailExists($email) {
        if (empty($email)) return false;
        
        $pdo = $this->db->getConnection();
        
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmt->execute([$email]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }
    
    private function updateLastLogin($userId) {
        $pdo = $this->db->getConnection();
        
        try {
            $stmt = $pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$userId]);
        } catch (PDOException $e) {
            error_log("Could not update last_login: " . $e->getMessage());
        }
    }
    
    public function isLoggedIn() {
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['login_time'])) {
            return false;
        }
        
        // Check if it requires 2FA
        if (isset($_SESSION['2fa_required']) && $_SESSION['2fa_required'] === true) {
            return false;
        }
        
        if (time() - $_SESSION['login_time'] > SESSION_TIMEOUT) {
            $this->logout();
            return false;
        }
        
        $_SESSION['login_time'] = time();
        return true;
    }
    
    public function isAdmin() {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
    }
    
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            $this->logAction($_SESSION['user_id'], 'logout', 'success', 'Logged out');
        }
        session_destroy();
        session_start();
    }
    
    public function getCurrentUserId() {
        return $_SESSION['user_id'] ?? null;
    }
    
    public function getCurrentUsername() {
        return $_SESSION['username'] ?? null;
    }
    
    public function getUserInfo($userId) {
        $pdo = $this->db->getConnection();
        
        try {
            $stmt = $pdo->prepare("SELECT id, username, email, role, is_active, two_factor_enabled, created_at, last_login FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            try {
                $stmt = $pdo->prepare("SELECT id, username, created_at FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user) {
                    $user['email'] = null;
                    $user['role'] = 'user';
                    $user['is_active'] = 1;
                    $user['two_factor_enabled'] = 0;
                    $user['last_login'] = null;
                }
                
                return $user;
            } catch (PDOException $e2) {
                error_log("Error getting user info: " . $e2->getMessage());
                return null;
            }
        }
    }
    
    /**
     * Get access logs for a user
     */
    public function getLoginLogs($userId, $limit = 10) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT * FROM login_logs 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$userId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get all users (admin only)
     */
    public function getAllUsers() {
        if (!$this->isAdmin()) {
            throw new Exception('Access denied');
        }
        
        $pdo = $this->db->getConnection();
        $stmt = $pdo->query("SELECT id, username, email, role, is_active, two_factor_enabled, created_at, last_login FROM users ORDER BY created_at DESC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Change user role (admin only)
     */
    public function changeUserRole($userId, $newRole) {
        if (!$this->isAdmin()) {
            throw new Exception('Access denied');
        }
        
        if (!in_array($newRole, ['user', 'admin'])) {
            throw new Exception('Invalid role');
        }
        
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
        return $stmt->execute([$newRole, $userId]);
    }
    
    /**
     * Disable/Enable user (admin only)
     */
    public function toggleUserStatus($userId, $isActive) {
        if (!$this->isAdmin()) {
            throw new Exception('Access denied');
        }
        
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?");
        return $stmt->execute([$isActive ? 1 : 0, $userId]);
    }
}
?>
