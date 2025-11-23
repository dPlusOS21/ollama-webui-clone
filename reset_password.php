<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

$error = '';
$success = '';
$token = $_GET['token'] ?? '';
$tokenValid = false;

// Verify token
if (!empty($token)) {
    $pdo = $db->getConnection();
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
    
    if ($reset) {
        $tokenValid = true;
    } else {
        $error = 'Invalid or expired token. Request a new password reset..';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValid) {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    try {
        if (empty($newPassword) || empty($confirmPassword)) {
            throw new Exception('All fields are required');
        }
        
        if ($newPassword !== $confirmPassword) {
            throw new Exception('The passwords do not match');
        }
        
        $auth->resetPasswordWithToken($token, $newPassword);
        
        $success = 'Password reset successfully! You can now log in..';
        $tokenValid = false; // Hide form
        
        // Redirect to login after 3 seconds
        header('Refresh: 3; URL=login.php');
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - <?= APP_NAME ?></title>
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
    </style>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form">
            <h1>New Password</h1>
            
            <?php if ($error): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="success-message"><?= htmlspecialchars($success) ?></div>
                <p style="text-align: center; color: #999; font-size: 14px; margin-top: 15px;">
                    You will be redirected to login in a few seconds...
                </p>
            <?php endif; ?>
            
            <?php if ($tokenValid && !$success): ?>
                <p style="color: #999; font-size: 14px; margin-bottom: 20px;">
                    Hi <strong><?= htmlspecialchars($reset['username']) ?></strong>, enter your new password.
                </p>
                
                <form method="POST" id="resetPasswordForm">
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
                            </ul>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password: *</label>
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
                    
                    <button type="submit" class="btn-primary" id="submitBtn">Reset Password</button>
                </form>
            <?php elseif (!$success): ?>
                <div style="text-align: center; margin-top: 20px;">
                    <a href="forgot_password.php" class="btn-primary" style="display: inline-block; text-decoration: none;">
                        Request New Link
                    </a>
                </div>
            <?php endif; ?>
            
            <div style="text-align: center; margin-top: 20px;">
                <a href="login.php" style="color: var(--accent-color); font-size: 14px;">
                    ← Return to Login
                </a>
            </div>
        </div>
    </div>

    <script>
        const newPasswordInput = document.getElementById('new_password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        const passwordMatch = document.getElementById('passwordMatch');
        const submitBtn = document.getElementById('submitBtn');
        
        if (newPasswordInput && confirmPasswordInput) {
            const requirements = {
                length: { id: 'req-length', test: (pwd) => pwd.length >= 8 },
                uppercase: { id: 'req-uppercase', test: (pwd) => /[A-Z]/.test(pwd) },
                lowercase: { id: 'req-lowercase', test: (pwd) => /[a-z]/.test(pwd) },
                number: { id: 'req-number', test: (pwd) => /[0-9]/.test(pwd) }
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
                
                const allRequirementsMet = Object.values(requirements).every(req => req.test(newPassword));
                const passwordsMatch = newPassword === confirmPassword && newPassword !== '';
                
                submitBtn.disabled = !(allRequirementsMet && passwordsMatch);
            }
            
            newPasswordInput.addEventListener('input', () => {
                updatePasswordStrength();
                checkPasswordMatch();
            });
            
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
            
            document.getElementById('resetPasswordForm').addEventListener('submit', (e) => {
                const newPassword = newPasswordInput.value;
                const confirmPassword = confirmPasswordInput.value;
                
                if (newPassword !== confirmPassword) {
                    e.preventDefault();
                    alert('The passwords do not match');
                    return false;
                }
                
                const allRequirementsMet = Object.values(requirements).every(req => req.test(newPassword));
                if (!allRequirementsMet) {
                    e.preventDefault();
                    alert('The password does not meet all the requirements');
                    return false;
                }
            });
        }
    </script>
</body>
</html>
