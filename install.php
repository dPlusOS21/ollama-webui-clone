<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

// Create default admin user and cloud configuration
try {
    $auth->register('admin', 'admin');
    
    // Default cloud configuration
    $db->setSetting('cloud_enabled', '1');
    $db->setSetting('ollama_api_key', '');
    
    $message = "Installation complete! Use admin/admin to log in.";
    $success = true;
} catch (Exception $e) {
    $message = "Error during installation: " . $e->getMessage();
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Installation - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form">
            <h1>Installation</h1>
            <div class="<?= $success ? 'success-message' : 'error-message' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
            
            <?php if ($success): ?>
                <div class="cloud-setup-info">
                    <h3>Next steps:</h3>
                    <ol>
                        <li>Log in with admin/admin</li>
                        <li>Go up <strong>Cloud Settings</strong></li>
                        <li>Enter your Ollama API Key</li>
                        <li>Enable cloud models</li>
                    </ol>
                </div>
                <div style="text-align: center; margin-top: 1rem;">
                    <a href="login.php" class="btn-primary">Go to Login</a>
                    <a href="settings.php" class="btn-secondary" style="margin-left: 10px;">Configure Cloud</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
