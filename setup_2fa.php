<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';
require_once 'includes/TwoFactorAuth.php';

$db = new Database();
$auth = new Auth($db);
$twoFA = new TwoFactorAuth($db);

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$userId = $auth->getCurrentUserId();
$userInfo = $auth->getUserInfo($userId);
$error = '';
$success = '';
$step = 1; // 1=show QR, 2=verify code, 3=completed

// Check if 2FA is already enabled
$is2FAEnabled = $twoFA->isEnabled($userId);

// Request management
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action === 'enable') {
            // Generate new secret
            $secret = $twoFA->enable($userId);
            $_SESSION['temp_2fa_secret'] = $secret;
            $step = 1;
            
        } elseif ($action === 'verify') {
            // Check confirmation code
            $code = $_POST['code'] ?? '';
            $secret = $_SESSION['temp_2fa_secret'] ?? '';
            
            if (empty($code)) {
                throw new Exception('Enter the verification code');
            }
            
            if (empty($secret)) {
                throw new Exception('Session expired. Try again.');
            }
            
            if ($twoFA->verifyCode($secret, $code)) {
                // Confirm activation
                unset($_SESSION['temp_2fa_secret']);
                $step = 3;
                $success = 'Two-factor authentication successfully enabled!';
                $is2FAEnabled = true;
            } else {
                throw new Exception('Invalid code. Try again.');
            }
            
        } elseif ($action === 'disable') {
            // Disable 2FA
            $password = $_POST['password'] ?? '';
            
            if (empty($password)) {
                throw new Exception('Enter your password to confirm');
            }
            
            // Verify password
            $pdo = $db->getConnection();
            $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user || !password_verify($password, $user['password_hash'])) {
                throw new Exception('Incorrect password');
            }
            
            $twoFA->disable($userId);
            $success = 'Two-factor authentication disabled.';
            $is2FAEnabled = false;
            
        } elseif ($action === 'cancel') {
            unset($_SESSION['temp_2fa_secret']);
            header('Location: setup_2fa.php');
            exit;
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// If we are in the setup process, retrieve the secret
$secret = $_SESSION['temp_2fa_secret'] ?? null;
if ($secret) {
    $step = 2;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2FA authentication - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        .two-factor-container {
            max-width: 600px;
            margin: 40px auto;
            padding: 20px;
        }
        
        .two-factor-card {
            background: var(--sidebar-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 20px;
        }
        
        .two-factor-card h2 {
            margin-top: 0;
            color: var(--message-text);
            font-size: 22px;
        }
        
        .qr-code-container {
            text-align: center;
            padding: 20px;
            background: white;
            border-radius: 8px;
            margin: 20px 0;
        }
        
        .qr-code-container img {
            max-width: 250px;
            height: auto;
        }
        
        .secret-key {
            background: #2a2a2a;
            border: 1px solid #404040;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
            text-align: center;
        }
        
        .secret-key-label {
            font-size: 12px;
            color: #999;
            margin-bottom: 8px;
        }
        
        .secret-key-value {
            font-family: 'Courier New', monospace;
            font-size: 16px;
            color: var(--accent-color);
            font-weight: bold;
            letter-spacing: 2px;
            word-break: break-all;
        }
        
        .verification-code-input {
            text-align: center;
            font-size: 24px;
            letter-spacing: 8px;
            font-family: monospace;
            padding: 15px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 8px;
            color: var(--message-text);
        }
        
        .instructions {
            background: #2a2a2a;
            border: 1px solid #404040;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .instructions h3 {
            margin-top: 0;
            color: var(--accent-color);
            font-size: 16px;
        }
        
        .instructions ol {
            margin: 10px 0;
            padding-left: 25px;
        }
        
        .instructions li {
            margin: 10px 0;
            color: #ccc;
            line-height: 1.6;
        }
        
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-enabled {
            background: rgba(16, 163, 127, 0.2);
            color: var(--accent-color);
            border: 1px solid var(--accent-color);
        }
        
        .status-disabled {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            border: 1px solid #ef4444;
        }
        
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .button-group button,
        .button-group a {
            flex: 1;
        }
    </style>
</head>
<body>
    <div class="two-factor-container">
        <h1 style="color: var(--message-text);">
            Two-Factor Authentication (2FA)
        </h1>
        
        <?php if ($error): ?>
            <div class="error-message"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <?php if (!$is2FAEnabled && $step === 1): ?>
            <!-- Status: 2FA Disabled -->
            <div class="two-factor-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2>Current Status</h2>
                    <span class="status-badge status-disabled">Disabled</span>
                </div>
                
                <p style="color: #ccc; line-height: 1.6;">
                    Two-factor authentication adds an extra layer of security to your account
                    by requiring a code from your authentication app in addition to your password.
                </p>
                
                <div class="instructions">
                    <h3>How does it work?</h3>
                    <ol>
                        <li>Install an authenticator app (Google Authenticator, Authy, Microsoft Authenticator, etc.)</li>
                        <li>Scan the QR code we will show you</li>
                        <li>Enter the verification code to confirm</li>
                        <li>From now on, you will have to enter a code from the app every time you log in.</li>
                    </ol>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="action" value="enable">
                    <button type="submit" class="btn-primary" style="width: 100%;">
                        Enable 2FA
                    </button>
                </form>
            </div>
            
        <?php elseif ($step === 2 && $secret): ?>
            <!-- Step 2: Scan QR Code and Verify -->
            <div class="two-factor-card">
                <h2>Set up the Authentication App</h2>
                
                <div class="instructions">
                    <h3>Steps:</h3>
                    <ol>
                        <li>Open your authenticator app</li>
                        <li>Scan the QR code below</li>
                        <li>Enter the 6-digit code that appears in the app</li>
                    </ol>
                </div>
                
                <div class="qr-code-container">
                    <img src="<?= $twoFA->getQRCodeImage($userInfo['username'], $secret) ?>" 
                         alt="QR Code 2FA">
                </div>
                
                <div class="secret-key">
                    <div class="secret-key-label">Manual Key (if you can't scan the QR code):</div>
                    <div class="secret-key-value"><?= htmlspecialchars($secret) ?></div>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="action" value="verify">
                    
                    <div class="form-group">
                        <label for="code">Verification code:</label>
                        <input 
                            type="text" 
                            id="code" 
                            name="code" 
                            class="verification-code-input"
                            maxlength="6" 
                            pattern="[0-9]{6}"
                            placeholder="000000"
                            required
                            autofocus
                        >
                    </div>
                    
                    <div class="button-group">
                        <button type="submit" class="btn-primary">Check and Activate</button>
                        <button type="submit" name="action" value="cancel" class="btn-secondary">Cancel</button>
                    </div>
                </form>
            </div>
            
        <?php elseif ($is2FAEnabled): ?>
            <!-- Status: 2FA Enabled -->
            <div class="two-factor-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2>Current Status</h2>
                    <span class="status-badge status-enabled">✓ Enabled</span>
                </div>
                
                <p style="color: #ccc; line-height: 1.6;">
                    Two-factor authentication is enabled on your account. 
                    Each time you log in, you will be asked to enter a code from your app.
                </p>
                
                <div class="instructions">
                    <h3>⚠️ Attention</h3>
                    <p style="color: #f59e0b; margin: 10px 0;">
                        If you disable 2FA, your account will only be protected by your password.
                        Make sure you have a strong password.
                    </p>
                </div>
                
                <form method="POST" onsubmit="return confirm('Are you sure you want to disable 2FA?');">
                    <input type="hidden" name="action" value="disable">
                    
                    <div class="form-group">
                        <label for="password">Confirm with your password:</label>
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            class="form-control"
                            style="background: var(--input-bg); border: 1px solid var(--input-border); color: var(--message-text); padding: 12px; border-radius: 6px; width: 100%;"
                            required
                        >
                    </div>
                    
                    <button type="submit" class="btn-primary" style="width: 100%; background: #ef4444;">
                        Disable 2FA
                    </button>
                </form>
            </div>
        <?php endif; ?>
        
        <div style="text-align: center; margin-top: 30px;">
                <a type="button" href="index.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Return to Chat</a>
                <a type="button" href="settings.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Settings</a>
                <a type="button"  href="change_password.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Change Password</a>
        </div>
    </div>

    <script>
        // Auto-submit when code is complete
        const codeInput = document.getElementById('code');
        if (codeInput) {
            codeInput.addEventListener('input', function(e) {
                // Only allow numbers
                this.value = this.value.replace(/[^0-9]/g, '');
                
                // Auto-submit when it reaches 6 digits
                if (this.value.length === 6) {
                    // Small delay for UX
                    setTimeout(() => {
                        this.form.submit();
                    }, 300);
                }
            });
        }
    </script>
</body>
</html>
