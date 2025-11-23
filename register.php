<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

// Check if recording is enabled
$registrationEnabled = $db->getSetting('allow_registration') === '1';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$registrationEnabled) {
        $error = 'Registration is currently disabled';
    } else {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        try {
            // Basic validations
            if (empty($username) || empty($password) || empty($confirmPassword)) {
                throw new Exception('All mandatory fields must be filled in');
            }
            
            // Check password match
            if ($password !== $confirmPassword) {
                throw new Exception('The passwords do not match');
            }
            
            // Register user
            $auth->register($username, $password, $email);
            
            $success = 'Registration successful! You can now log in.';
            
            // Redirect to login after 2 seconds
            header('Refresh: 2; URL=login.php');
            
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration - <?= APP_NAME ?></title>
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
            background-color: #ef4444;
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
        
        .password-requirements li::marker {
            content: "• ";
        }
        
        .password-requirements li.valid::marker {
            content: "✓ ";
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
        
        .form-note {
            font-size: 12px;
            color: #666;
            margin-top: 4px;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form">
            <h1>Registration</h1>
            
            <?php if (!$registrationEnabled): ?>
                <div class="error-message">
                    Registration is currently disabled. Please contact your administrator.
                </div>
                <div style="text-align: center; margin-top: 20px;">
                    <a href="login.php" class="btn-primary">Return to Login</a>
                </div>
            <?php else: ?>
                
                <?php if ($error): ?>
                    <div class="error-message"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="success-message"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                
                <?php if (!$success): ?>
                    <form method="POST" id="registerForm">
                        <div class="form-group">
                            <label for="username">Username: *</label>
                            <input 
                                type="text" 
                                id="username" 
                                name="username" 
                                required
                                pattern="[a-zA-Z0-9_]{3,50}"
                                title="3-50 characters: letters, numbers, and underscores"
                                value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                            >
                            <div class="form-note">3-50 characters. Only letters, numbers, and underscores.</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="email">Email: (optional)</label>
                            <input 
                                type="email" 
                                id="email" 
                                name="email"
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            >
                            <div class="form-note">Optional. Useful for password recovery.</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="password">Password: *</label>
                            <input 
                                type="password" 
                                id="password" 
                                name="password" 
                                required
                                minlength="8"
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
                            >
                            <div class="password-match" id="passwordMatch"></div>
                        </div>
                        
                        <button type="submit" class="btn-primary" id="submitBtn">Register</button>
                    </form>
                    
                    <p class="login-note">
                        Already have an account? <a href="login.php">Log in</a>
                    </p>
                <?php endif; ?>
                
            <?php endif; ?>
        </div>
    </div>

    <script>
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        const passwordMatch = document.getElementById('passwordMatch');
        const submitBtn = document.getElementById('submitBtn');
        
        // Password requirements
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
            const password = passwordInput.value;
            const strength = calculatePasswordStrength(password);
            
            // Update strength bar
            strengthBar.className = 'password-strength-bar';
            if (strength <= 2) {
                strengthBar.classList.add('weak');
                strengthText.textContent = 'Weak';
                strengthText.style.color = '#ef4444';
            } else if (strength <= 4) {
                strengthBar.classList.add('medium');
                strengthText.textContent = 'Average';
                strengthText.style.color = '#f59e0b';
            } else {
                strengthBar.classList.add('strong');
                strengthText.textContent = 'Strong';
                strengthText.style.color = '#10a37f';
            }
            
            // Update requirements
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
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (confirmPassword === '') {
                passwordMatch.textContent = '';
                passwordMatch.className = 'password-match';
            } else if (password === confirmPassword) {
                passwordMatch.textContent = '✓ The passwords match';
                passwordMatch.className = 'password-match valid';
            } else {
                passwordMatch.textContent = '✗ The passwords do not match';
                passwordMatch.className = 'password-match invalid';
            }
            
            checkFormValidity();
        }
        
        function checkFormValidity() {
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            // Check all the requirements
            const allRequirementsMet = Object.values(requirements).every(req => req.test(password));
            const passwordsMatch = password === confirmPassword && password !== '';
            
            submitBtn.disabled = !(allRequirementsMet && passwordsMatch);
        }
        
        passwordInput.addEventListener('input', () => {
            updatePasswordStrength();
            checkPasswordMatch();
        });
        
        confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        
        // Prevent form submission if password is invalid
        document.getElementById('registerForm')?.addEventListener('submit', (e) => {
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('The passwords do not match');
                return false;
            }
            
            const allRequirementsMet = Object.values(requirements).every(req => req.test(password));
            if (!allRequirementsMet) {
                e.preventDefault();
                alert('The password does not meet all the requirements');
                return false;
            }
        });
    </script>
</body>
</html>
