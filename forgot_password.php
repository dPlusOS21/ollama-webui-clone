<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

$error = '';
$success = '';
$emailSent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    try {
        if (empty($email)) {
            throw new Exception('Enter an email address');
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email');
        }
        
        $auth->createPasswordResetToken($email);
        
        $emailSent = true;
        $success = 'If your email address is registered, you will receive instructions for resetting your password.';
        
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
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form">
            <h1>Reset Password</h1>
            
            <?php if ($error): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="success-message"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            
            <?php if (!$emailSent): ?>
                <p style="color: #999; font-size: 14px; margin-bottom: 20px;">
                    Enter your email address and we'll send you instructions to reset your password.
                </p>
                
                <form method="POST">
                    <div class="form-group">
                        <label for="email">Email:</label>
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            required
                            autofocus
                            placeholder="your-email@example.com"
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                        >
                    </div>
                    
                    <button type="submit" class="btn-primary">Send Reset Email</button>
                </form>
            <?php else: ?>
                <div style="text-align: center; margin-top: 20px;">
                    <p style="color: #999; font-size: 14px;">
                        Check your email inbox (and your spam folder!) for instructions.
                    </p>
                </div>
            <?php endif; ?>
            
            <div style="text-align: center; margin-top: 20px;">
                <a href="login.php" style="color: var(--accent-color); font-size: 14px;">
                    ← Return to Login
                </a>
            </div>
        </div>
    </div>
</body>
</html>
