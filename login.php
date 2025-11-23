<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

$error = '';
$registrationEnabled = $db->getSetting('allow_registration') === '1';

if ($_POST) {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    try {
        $result = $auth->login($username, $password);
        
        if ($result === '2fa_required') {
            // Redirect to 2FA verification page
            header('Location: verify_2fa.php');
            exit;
        } elseif ($result === true) {
            header('Location: index.php');
            exit;
        } else {
            $error = 'Credenziali non valide';
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// URL error handling
if (isset($_GET['error'])) {
    if ($_GET['error'] === 'timeout') {
        $error = 'Your 2FA session has expired. Please log in again.';
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        .login-links {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            font-size: 14px;
        }
        
        .login-links a {
            color: var(--accent-color);
            text-decoration: none;
            transition: opacity 0.2s;
        }
        
        .login-links a:hover {
            opacity: 0.8;
            text-decoration: underline;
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
            background: var(--border-color);
        }
        
        .divider span {
            background: var(--sidebar-bg);
            padding: 0 12px;
            position: relative;
            color: #666;
            font-size: 12px;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form">
            <h1><?= APP_NAME ?></h1>
            
            <?php if ($error): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label for="username">Username:</label>
                    <input 
                        type="text" 
                        id="username" 
                        name="username" 
                        required
                        autofocus
                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                    >
                </div>
                
                <div class="form-group">
                    <label for="password">Password:</label>
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        required
                    >
                </div>
                
                <button type="submit" class="btn-primary">Log in</button>
            </form>
            
            <p class="login-note">
                Default: admin/admin - Change your password after your first login
            </p>
            
            <div class="login-links">
                <?php if ($registrationEnabled): ?>
                    <a href="register.php">Create an account</a>
                <?php endif; ?>
                <a href="forgot_password.php">Forgotten password?</a>
            </div>
        </div>
    </div>
</body>
</html>
