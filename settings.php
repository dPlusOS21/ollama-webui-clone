<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';
require_once 'includes/CloudManager.php';

$db = new Database();
$auth = new Auth($db);
$cloudManager = new CloudManager($db);

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$message = '';
$error = '';

// Paths configuration
$ollamaUrlConfig = __DIR__ . '/data/ollama_url.json';
$defaultOllamaUrl = 'http://localhost:11434';

// Load current configuration
$currentOllamaUrl = $defaultOllamaUrl;
if (file_exists($ollamaUrlConfig)) {
    $data = json_decode(file_get_contents($ollamaUrlConfig), true);
    if (isset($data['url']) && !empty($data['url'])) {
        $currentOllamaUrl = $data['url'];
    }
}

// If OLLAMA_BASE_URL is defined and different from the file, use that one
if (defined('OLLAMA_BASE_URL') && OLLAMA_BASE_URL !== $defaultOllamaUrl) {
    $currentOllamaUrl = OLLAMA_BASE_URL;
}

$currentCloudEnabled = $db->getSetting('cloud_enabled') === '1';
$currentApiKey = $cloudManager->getApiKey();

// Settings saving management
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Save URL Ollama
        if (isset($_POST['ollama_base_url'])) {
            $ollamaUrl = trim($_POST['ollama_base_url']);
            
            // URL validation
            if (!empty($ollamaUrl)) {
                // Add http:// if missing
                if (!preg_match('#^https?://#', $ollamaUrl)) {
                    $ollamaUrl = 'http://' . $ollamaUrl;
                }
                
                // Full URL validation
                if (filter_var($ollamaUrl, FILTER_VALIDATE_URL)) {
                    $configData = ['url' => $ollamaUrl];
                    
                    // Make sure the given directory exists and is writable
                    $dataDir = dirname($ollamaUrlConfig);
                    if (!is_dir($dataDir)) {
                        if (!mkdir($dataDir, 0755, true)) {
                            throw new Exception('Unable to create the given directory');
                        }
                    }
                    
                    // Verify that the directory is writable
                    if (!is_writable($dataDir)) {
                        throw new Exception('The given directory is not writable. Check permissions.');
                    }
                    
                    // Write the file
                    $result = file_put_contents($ollamaUrlConfig, json_encode($configData, JSON_PRETTY_PRINT));
                    
                    if ($result === false) {
                        $lastError = error_get_last();
                        throw new Exception('Unable to save configuration file: ' . ($lastError['message'] ?? 'Unknown error'));
                    }
                    
                    $message = 'Settings saved successfully!';
                    $currentOllamaUrl = $ollamaUrl;
                    
                } else {
                    throw new Exception('Invalid Ollama URL: ' . $ollamaUrl);
                }
            } else {
                // If the URL is empty, delete the file to use the default
                if (file_exists($ollamaUrlConfig)) {
                    unlink($ollamaUrlConfig);
                }
                $message = 'Settings saved successfully! URL reset to default.';
                $currentOllamaUrl = $defaultOllamaUrl;
            }
        }
        
        // Save API Key Ollama Cloud
        if (isset($_POST['ollama_api_key'])) {
            $apiKey = trim($_POST['ollama_api_key']);
            $success = $cloudManager->setApiKey($apiKey);
            if ($success) {
                $currentApiKey = $apiKey;
                $message = $message ? $message . ' API Key saved.' : 'API Key saved successfully!';
            } else {
                throw new Exception('Unable to save API Key to database.');
            }
        }
        
        // Save cloud enablement
        $cloudEnabled = isset($_POST['cloud_enabled']) ? 1 : 0;
        $db->setSetting('cloud_enabled', $cloudEnabled);
        $currentCloudEnabled = $cloudEnabled;

    } catch (Exception $e) {
        $error = 'Error: ' . $e->getMessage();
        error_log("Settings.php error: " . $e->getMessage());
    }
}

// Cloud connection test
$cloudConnectionStatus = false;
$cloudModels = [];
if (!empty($currentApiKey) && $currentCloudEnabled) {
    try {
        $cloudConnectionStatus = $cloudManager->testConnection();
        if ($cloudConnectionStatus) {
            $cloudModels = $cloudManager->getCloudModels();
        }
    } catch (Exception $e) {
        error_log("Cloud connection test failed: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Ollama PHP WebUI</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        /* CORREZIONE PER LO SCROLLING */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden; /* Previene doppia scrollbar */
        }

        .app-container {
            display: flex;
            height: 100vh; /* Usa tutta l'altezza della viewport */
        }

        .sidebar {
            height: 100vh;
            overflow-y: auto;
        }

        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            height: 100vh;
            overflow: hidden; /* Previene scrollbar nel contenitore principale */
        }

        .settings-container {
            flex: 1;
            max-width: 800px;
            margin: 0 auto;
            padding: 40px 20px;
            overflow-y: auto; /* Permette scrolling solo nel contenuto delle impostazioni */
            height: calc(100vh - 80px); /* Altezza totale meno padding */
        }

        .settings-form {
            background: var(--sidebar-bg);
            padding: 30px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            min-height: fit-content; /* Adatta l'altezza al contenuto */
        }

        .form-section {
            margin-bottom: 40px;
            padding-bottom: 30px;
            border-bottom: 1px solid var(--border-color);
        }

        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .form-section h2 {
            margin-bottom: 20px;
            color: var(--message-text);
            font-size: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            color: var(--message-text);
            font-weight: 500;
        }

        .form-group input[type="text"],
        .form-group input[type="password"] {
            width: 100%;
            max-width: 400px;
            padding: 12px 16px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 6px;
            color: var(--message-text);
            font-size: 15px;
        }

        .form-help {
            display: block;
            margin-top: 6px;
            font-size: 13px;
            color: #666;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
        }

        .btn-primary {
            background: var(--accent-color);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        .btn-secondary {
            background: var(--input-bg);
            color: var(--message-text);
            border: 1px solid var(--input-border);
            padding: 12px 24px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
        }

        .btn-secondary:hover {
            background: var(--hover-bg);
        }

        .system-info {
            background: var(--input-bg);
            padding: 15px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-color);
        }

        .info-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .connection-status {
            margin-top: 20px;
            padding: 15px;
            background: var(--input-bg);
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }

        .status-indicator {
            padding: 10px 15px;
            border-radius: 6px;
            font-weight: 500;
            margin-bottom: 15px;
        }

        .status-online {
            background-color: rgba(16, 163, 127, 0.1);
            color: var(--accent-color);
            border: 1px solid rgba(16, 163, 127, 0.2);
        }

        .status-offline {
            background-color: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .cloud-models h4 {
            margin-bottom: 10px;
            font-size: 14px;
        }

        .models-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }

        .model-card {
            background: var(--sidebar-bg);
            padding: 8px;
            border-radius: 6px;
            border: 1px solid var(--border-color);
            font-size: 12px;
        }

        .model-name {
            font-weight: 500;
            margin-bottom: 2px;
        }

        .model-size {
            color: #666;
            font-size: 11px;
        }

        /* Miglioramenti per mobile */
        @media (max-width: 768px) {
            .settings-container {
                padding: 20px 15px;
                height: calc(100vh - 40px);
            }
            
            .settings-form {
                padding: 20px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn-primary, .btn-secondary {
                width: 100%;
                text-align: center;
            }
        }
/* Styles for the sidebar toggle button */
.sidebar-toggle {
    position: fixed;
    left: 260px; /* Sidebar width + margin */
    top: 20px;
    z-index: 1000;
    background: var(--sidebar-bg);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 10px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: left 0.3s ease;
    color: var(--message-text);
}

.sidebar-toggle:hover {
    background: var(--hover-bg);
}

/* Responsive for mobile */
@media (max-width: 768px) {
    .sidebar-toggle {
        left: 20px;
        top: 15px;
    }
}
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <button class="new-chat-btn" onclick="location.href='index.php'">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19 12H5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M12 19L5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    Return to Chat
                </button>
            </div>
            
            <div class="chat-list">
                <div class="settings-menu">
                    <div class="menu-item active">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 15C13.6569 15 15 13.6569 15 12C15 10.3431 13.6569 9 12 9C10.3431 9 9 10.3431 9 12C9 13.6569 10.3431 15 12 15Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M19.4 15C19.2669 15.3044 19.199 15.6348 19.2 15.969C19.2 16.3032 19.269 16.6336 19.402 16.938C19.535 17.2424 19.729 17.5144 19.971 17.736C20.213 17.9576 20.497 18.1238 20.804 18.223C21.111 18.3222 21.434 18.3524 21.752 18.311C22.07 18.2696 22.375 18.1579 22.644 17.984C22.913 17.8101 23.14 17.5781 23.309 17.304C23.478 17.0299 23.584 16.7203 23.62 16.398C23.656 16.0757 23.621 15.7486 23.518 15.441L22.018 11.441C21.9175 11.1422 21.8791 10.8267 21.9052 10.5136C21.9314 10.2005 22.0216 9.89657 22.17 9.621C22.3184 9.34543 22.5218 9.10418 22.7666 8.91302C23.0115 8.72186 23.2923 8.585 23.59 8.511C23.8877 8.437 24.1957 8.42774 24.497 8.48375C24.7983 8.53976 25.086 8.65983 25.34 8.836C25.594 9.01217 25.808 9.24055 25.967 9.505C26.126 9.76945 26.226 10.0641 26.26 10.369C26.294 10.6739 26.261 10.9817 26.164 11.272L24.664 15.272" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M4.60002 15C4.7331 15.3044 4.801 15.6348 4.80002 15.969C4.80002 16.3032 4.73102 16.6336 4.59802 16.938C4.46502 17.2424 4.27102 17.5144 4.02902 17.736C3.78702 17.9576 3.50302 18.1238 3.19602 18.223C2.88902 18.3222 2.56602 18.3524 2.24802 18.311C1.93002 18.2696 1.62502 18.1579 1.35602 17.984C1.08702 17.8101 0.860015 17.5781 0.691015 17.304C0.522015 17.0299 0.416015 16.7203 0.380015 16.398C0.344015 16.0757 0.379015 15.7486 0.482015 15.441L1.98202 11.441C2.08252 11.1422 2.12092 10.8267 2.09482 10.5136C2.06872 10.2005 1.97852 9.89657 1.83002 9.621C1.68152 9.34543 1.47812 9.10418 1.23327 8.91302C0.988415 8.72186 0.707615 8.585 0.410015 8.511C0.112415 8.437 -0.195585 8.42774 -0.496885 8.48375C-0.798185 8.53976 -1.08589 8.65983 -1.33989 8.836C-1.59389 9.01217 -1.80789 9.24055 -1.96689 9.505C-2.12589 9.76945 -2.22589 10.0641 -2.25989 10.369C-2.29389 10.6739 -2.26089 10.9817 -2.16389 11.272L-0.663885 15.272" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        General Configuration
                    </div>
                </div>
            </div>
<!-- Dopo la sezione "Configurazione Generale" nella sidebar -->
<!--
<div class="menu-item" data-section="account">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="12" cy="7" r="4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    Gestione Account
</div>            
-->
<!-- Nella sidebar, dopo "Configurazione Generale" -->
<div class="menu-item" onclick="window.location.href='change_password.php'">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
        <path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke="currentColor" stroke-width="2"/>
    </svg>
    Change Password
</div>

<div class="menu-item" onclick="window.location.href='setup_2fa.php'">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
        <path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" stroke="currentColor" stroke-width="2"/>
        <circle cx="12" cy="10" r="3" stroke="currentColor" stroke-width="2"/>
    </svg>
    2FA authentication
</div>

<div class="menu-item" onclick="window.location.href='admin_logs.php'">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
        <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" stroke="currentColor" stroke-width="2"/>
    </svg>
    Access Log
</div>

<?php if ($auth->isAdmin()): ?>
<div class="menu-item" onclick="window.location.href='admin_users.php'">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
        <path d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" stroke="currentColor" stroke-width="2"/>
    </svg>
    User Management (Admin)
</div>

<div class="menu-item" onclick="window.location.href='check_database.php'">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
        <path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" 
              stroke="currentColor" stroke-width="2"/>
    </svg>
    Database Diagnostic (Admin)
</div>

<?php endif; ?>

            <div class="sidebar-footer">
                <div class="user-info">
                    <div class="user-avatar">
                        <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                    </div>
                    <div class="user-details">
                        <span class="username"><?= htmlspecialchars($_SESSION['username']) ?></span>
                        <div class="user-actions">
                            <a href="index.php" class="settings-link">Return to Chat</a>
                            <a href="api/auth.php?action=logout" class="logout-btn">You go out</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
<?php if ($auth->isAdmin()): ?>
            <div class="settings-container">
                <h1>General Configuration</h1>
 
                <?php if ($message): ?>
                    <div class="success-message"><?= htmlspecialchars($message) ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="error-message"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                
                <form method="POST" class="settings-form">
                    <div class="form-section">
                        <h2>Local Ollama Server Configuration</h2>
                        
                        <div class="form-group">
                            <label for="ollama_base_url">URL Server Ollama:</label>
                            <input type="text" id="ollama_base_url" name="ollama_base_url" 
                                   value="<?= htmlspecialchars($currentOllamaUrl) ?>" 
                                   placeholder="http://localhost:11434">
                            <span class="form-help">
                                Enter the URL of your local Ollama server. Examples: http://localhost:11434 o http://192.168.1.100:11434<br>
                                Or if you want to use the remote Ollama server directly: https://ollama.com/
                            </span>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2>Ollama Cloud Setup</h2>
                        
                        <div class="form-group">
                            <label for="cloud_enabled">
                                <input type="checkbox" id="cloud_enabled" name="cloud_enabled" value="1" <?= $currentCloudEnabled ? 'checked' : '' ?>>
                                Enable Ollama Cloud
                            </label>
                            <span class="form-help">Enable the use of Ollama cloud models</span>
                        </div>

                        <div class="form-group">
                            <label for="ollama_api_key">API Key Ollama Cloud:</label>
                            <input type="password" id="ollama_api_key" name="ollama_api_key" 
                                   value="<?= htmlspecialchars($currentApiKey) ?>" 
                                   placeholder="Inserisci la tua API Key di Ollama Cloud">
                            <span class="form-help">
                                Get your API Key from <a href="https://ollama.com" target="_blank">ollama.com</a>. 
                                Leave blank to disable the cloud.
                            </span>
                        </div>

                        <?php if (!empty($currentApiKey) && $currentCloudEnabled): ?>
                        <div class="connection-status">
                            <h3>Cloud Connection Status</h3>
                            <?php $cloudConnectionStatus= @file_get_contents(OLLAMA_BASE_URL."/api/tags"); ?>
                            <div class="status-indicator <?= $cloudConnectionStatus ? 'status-online' : 'status-offline' ?>">
                                <?php if ($cloudConnectionStatus): ?>
                                    ✅ Active cloud connection
                                <?php else: ?>
                                    ❌ Unable to connect to Ollama Cloud. Please check your API key.
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($cloudConnectionStatus && !empty($cloudModels)): ?>
                                <div class="cloud-models">
                                    <h4>Cloud Models Available (<?= count($cloudModels) ?>):</h4>
                                    <div class="models-grid">
                                        <?php foreach (array_slice($cloudModels, 0, 6) as $model): ?>
                                            <div class="model-card">
                                                <div class="model-name"><?= htmlspecialchars($model['name']) ?></div>
                                                <div class="model-size"><?= $model['size'] ?? 'N/A' ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if (count($cloudModels) > 6): ?>
                                        <p>... and others <?= count($cloudModels) - 6 ?> models</p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-section">
<?php endif; ?>
                        <h2>System Information</h2>
                        <div class="system-info">
                            <div class="info-item">
                                <strong>Application Version:</strong>
                                <span><?= htmlspecialchars(defined('APP_VERSION') ? APP_VERSION : '1.0.0') ?></span>
                            </div>
                            
                            <div class="info-item">
                                <strong>Database path:</strong>
                                <span><?= htmlspecialchars(DB_PATH) ?></span>
                            </div>
                            
                            <div class="info-item">
                                <strong>Directory Upload:</strong>
                                <span><?= htmlspecialchars(UPLOAD_DIR) ?></span>
                            </div>
                            
                            <div class="info-item">
                                <strong>Config File:</strong>
                                <span><?= htmlspecialchars($ollamaUrlConfig) ?></span>
                            </div>
                            
                            <div class="info-item">
                                <strong>Status Config:</strong>
                                <span>
                                    <?php if (file_exists($ollamaUrlConfig)): ?>
                                        ✅ File config present
                                    <?php else: ?>
                                        ⚠️ Using default configuration
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
<?php if ($auth->isAdmin()): ?>
                    <div class="form-actions">
                        <button type="submit" class="btn-primary">Save Settings</button>
                        <button type="button" class="btn-secondary" onclick="testOllamaConnection()">Local Ollama Connection Test</button>
                        <button type="button" class="btn-secondary" onclick="resetOllamaConfig()">Restore Defaults</button>
                    </div>
                </form>
<?php endif; ?>
            </div>
        </div>
    </div>
<!-- Sidebar Toggle Button -->
    <button class="sidebar-toggle" id="sidebarToggle">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M3 12H21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M3 6H21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M3 18H21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </button>

    <script>
    function testOllamaConnection() {
        const url = document.getElementById('ollama_base_url').value;
        if (!url) {
            alert('Inserisci un URL Ollama valido');
            return;
        }

        const testBtn = event.target;
        const originalText = testBtn.textContent;
        testBtn.textContent = 'Test in corso...';
        testBtn.disabled = true;

        // Simple connection test
        fetch(url + '/api/tags')
            .then(response => {
                if (response.ok) {
                    alert('✅ Connection to local Ollama successful!');
                } else {
                    alert('❌ Unable to connect to local Ollama. Please check l\'URL.');
                }
            })
            .catch(error => {
                alert('❌ Connection error: ' + error.message);
            })
            .finally(() => {
                testBtn.textContent = originalText;
                testBtn.disabled = false;
            });
    }

    function resetOllamaConfig() {
        if (confirm('Are you sure you want to restore l\'URL of Ollama at default value (http://localhost:11434)?')) {
            document.getElementById('ollama_base_url').value = 'http://localhost:11434';
            document.querySelector('form').submit();
        }
    }

// Sidebar initialization
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');

    // Close the sidebar on startup on mobile only
    if (sidebar && sidebarToggle && window.innerWidth <= 768) {
        sidebar.classList.add('collapsed');
        sidebarToggle.style.left = '0px';
    }

    // Toggle sidebar
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function() {
            sidebar.classList.toggle('collapsed');
            
            // Manage button position
            if (sidebar.classList.contains('collapsed')) {
                sidebarToggle.style.left = '0px';
            } else {
                sidebarToggle.style.left = '260px';
            }
        });
    }

    // Close sidebar on mobile when clicking outside
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 768) {
            if (!sidebar.contains(e.target) && !sidebarToggle.contains(e.target)) {
                sidebar.classList.add('collapsed');
                if (sidebarToggle) {
                    sidebarToggle.style.left = '0px';
                }
            }
        }
    });
});
    </script>
<script>
// Tab management in settings
document.querySelectorAll('.menu-item').forEach(item => {
    item.addEventListener('click', function() {
        const section = this.getAttribute('data-section');
        
        if (section === 'account') {
            window.location.href = 'change_password.php';
        }
    });
});
</script>
</body>
</html>

