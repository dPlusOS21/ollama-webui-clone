<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldPassword = $_POST['old_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    try {
        if (empty($oldPassword) || empty($newPassword) || empty($confirmPassword)) {
            throw new Exception('All fields are required');
        }
        
        if ($newPassword !== $confirmPassword) {
            throw new Exception('The new passwords do not match');
        }
        
        $userId = $auth->getCurrentUserId();
        $auth->changePassword($userId, $oldPassword, $newPassword);
        
        $success = 'Password changed successfully!';
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$userInfo = $auth->getUserInfo($auth->getCurrentUserId());
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        .password-strength {
            margin-top: 8px;
            height: 4px;
            background: #e5e7eb;
            border-radius: 2px;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            transition: width 0.3s, background-color 0.3s;
            width: 0%;
        }
        
        .password-strength-bar.weak {
            width: 33%;
            background-color: #ef4444;
        }
        
        .password-strength-bar.medium {
            width: 66%;
            background-color: #f59e0b;
        }
        
        .password-strength-bar.strong {
            width: 100%;
            background-color: #10a37f;
        }
        
        .password-strength-text {
            font-size: 12px;
            margin-top: 4px;
            color: #666;
        }
        
        .password-requirements {
            background: #2a2a2a;
            border: 1px solid #404040;
            border-radius: 6px;
            padding: 12px;
            margin-top: 8px;
            font-size: 12px;
        }
        
        .password-requirements strong {
            color: #e5e7eb;
        }
        
        .password-requirements ul {
            margin: 8px 0 0 0;
            padding-left: 20px;
        }
        
        .password-requirements li {
            margin: 4px 0;
            color: #999;
        }
        
        .password-requirements li.valid {
            color: #10a37f;
            font-weight: 500;
        }
        
        .password-match {
            font-size: 12px;
            margin-top: 4px;
        }
        
        .password-match.valid {
            color: #10a37f;
        }
        
        .password-match.invalid {
            color: #ef4444;
        }
        
        .user-info-box {
            background: #2a2a2a;
            border: 1px solid #404040;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 24px;
        }
        
        .user-info-box h3 {
            margin-bottom: 12px;
            font-size: 16px;
            color: #e5e7eb;
        }
        
        .user-info-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .user-info-label {
            font-weight: 500;
            color: #999;
        }
        
        .user-info-item span:last-child {
            color: #e5e7eb;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-container" style="max-width: 500px;">
        <div class="login-form">
            <h1>Change Password</h1>
            
            <div class="user-info-box">
                <h3>Account Information</h3>
                <div class="user-info-item">
                    <span class="user-info-label">Username:</span>
                    <span><?= htmlspecialchars($userInfo['username']) ?></span>
                </div>
                <?php if (!empty($userInfo['email'])): ?>
                <div class="user-info-item">
                    <span class="user-info-label">Email:</span>
                    <span><?= htmlspecialchars($userInfo['email']) ?></span>
                </div>
                <?php endif; ?>
                <div class="user-info-item">
                    <span class="user-info-label">Registered:</span>
                    <span><?= date('d/m/Y', strtotime($userInfo['created_at'])) ?></span>
                </div>
            </div>
            
            <?php if ($error): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="success-message"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            
            <form method="POST" id="changePasswordForm">
                <div class="form-group">
                    <label for="old_password">Current Password: *</label>
                    <input 
                        type="password" 
                        id="old_password" 
                        name="old_password" 
                        required
                        autocomplete="current-password"
                    >
                </div>
                
                <div class="form-group">
                    <label for="new_password">New Password: *</label>
                    <input 
                        type="password" 
                        id="new_password" 
                        name="new_password" 
                        required
                        minlength="8"
                        autocomplete="new-password"
                    >
                    <div class="password-strength">
                        <div class="password-strength-bar" id="strengthBar"></div>
                    </div>
                    <div class="password-strength-text" id="strengthText"></div>
                    
                    <div class="password-requirements">
                        <strong>Password requirements:</strong>
                        <ul id="passwordRequirements">
                            <li id="req-length">At least 8 characters</li>
                            <li id="req-uppercase">At least one capital letter</li>
                            <li id="req-lowercase">At least one lowercase letter</li>
                            <li id="req-number">At least one number</li>
                            <li id="req-different">Different from your current password</li>
                        </ul>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm New Password: *</label>
                    <input 
                        type="password" 
                        id="confirm_password" 
                        name="confirm_password" 
                        required
                        minlength="8"
                        autocomplete="new-password"
                    >
                    <div class="password-match" id="passwordMatch"></div>
                </div>
                
                <button type="submit" class="btn-primary" id="submitBtn">Change Password</button>
            </form>
            
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <a type="button" href="index.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Return to Chat</a>
                <a type="button" href="settings.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Settings</a>
            </div>
        </div>
    </div>

    <script>
        const oldPasswordInput = document.getElementById('old_password');
        const newPasswordInput = document.getElementById('new_password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        const passwordMatch = document.getElementById('passwordMatch');
        const submitBtn = document.getElementById('submitBtn');
        
        const requirements = {
            length: { id: 'req-length', test: (pwd) => pwd.length >= 8 },
            uppercase: { id: 'req-uppercase', test: (pwd) => /[A-Z]/.test(pwd) },
            lowercase: { id: 'req-lowercase', test: (pwd) => /[a-z]/.test(pwd) },
            number: { id: 'req-number', test: (pwd) => /[0-9]/.test(pwd) },
            different: { 
                id: 'req-different', 
                test: (pwd) => pwd !== oldPasswordInput.value || pwd === ''
            }
        };
        
        function calculatePasswordStrength(password) {
            let strength = 0;
            if (password.length >= 8) strength += 1;
            if (password.length >= 12) strength += 1;
            if (/[a-z]/.test(password)) strength += 1;
            if (/[A-Z]/.test(password)) strength += 1;
            if (/[0-9]/.test(password)) strength += 1;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 1;
            return strength;
        }
        
        function updatePasswordStrength() {
            const password = newPasswordInput.value;
            const strength = calculatePasswordStrength(password);
            
            strengthBar.className = 'password-strength-bar';
            if (strength <= 2) {
                strengthBar.classList.add('weak');
                strengthText.textContent = 'Weak';
                strengthText.style.color = '#ef4444';
            } else if (strength <= 4) {
                strengthBar.classList.add('medium');
                strengthText.textContent = 'Medium';
                strengthText.style.color = '#f59e0b';
            } else {
                strengthBar.classList.add('strong');
                strengthText.textContent = 'Strong';
                strengthText.style.color = '#10a37f';
            }
            
            Object.values(requirements).forEach(req => {
                const element = document.getElementById(req.id);
                if (req.test(password)) {
                    element.classList.add('valid');
                } else {
                    element.classList.remove('valid');
                }
            });
            
            checkFormValidity();
        }
        
        function checkPasswordMatch() {
            const newPassword = newPasswordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (confirmPassword === '') {
                passwordMatch.textContent = '';
                passwordMatch.className = 'password-match';
            } else if (newPassword === confirmPassword) {
                passwordMatch.textContent = '✓ The passwords match';
                passwordMatch.className = 'password-match valid';
            } else {
                passwordMatch.textContent = '✗ The passwords do not match';
                passwordMatch.className = 'password-match invalid';
            }
            
            checkFormValidity();
        }
        
        function checkFormValidity() {
            const newPassword = newPasswordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            const oldPassword = oldPasswordInput.value;
            
            const allRequirementsMet = Object.values(requirements).every(req => req.test(newPassword));
            const passwordsMatch = newPassword === confirmPassword && newPassword !== '';
            const hasOldPassword = oldPassword !== '';
            
            submitBtn.disabled = !(allRequirementsMet && passwordsMatch && hasOldPassword);
        }
        
        oldPasswordInput.addEventListener('input', checkFormValidity);
        newPasswordInput.addEventListener('input', () => {
            updatePasswordStrength();
            checkPasswordMatch();
        });
        confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        
        document.getElementById('changePasswordForm').addEventListener('submit', (e) => {
            const newPassword = newPasswordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            const oldPassword = oldPasswordInput.value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('The new passwords do not match');
                return false;
            }
            
            if (newPassword === oldPassword) {
                e.preventDefault();
                alert('The new password must be different from the current one');
                return false;
            }
            
            const allRequirementsMet = Object.values(requirements).every(req => req.test(newPassword));
            if (!allRequirementsMet) {
                e.preventDefault();
                alert('The new password does not meet all the requirements');
                return false;
            }
        });
    </script>
</body>
</html>
