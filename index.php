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

// Carica i modelli disponibili all'avvio
require_once 'includes/OllamaClient.php';
$ollama = new OllamaClient();
$models = [];
try {
    $modelsData = $ollama->getModels();
    $models = $modelsData['models'] ?? [];
} catch (Exception $e) {
    $error = "Impossibile connettersi a Ollama: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ollama WebUI</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <!-- Aggiungi il tema CSS di Highlight.js -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.11.1/styles/github-dark.min.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🤖</text></svg>">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <button class="new-chat-btn" id="newChatBtn">New chat</button>
            </div>
            
            <div class="chat-list" id="chatList">
                <div class="chat-list-loading">Loading chat...</div>
            </div>
            
<div class="sidebar-footer">
    <div class="user-info">
        <span class="username"><?= htmlspecialchars($_SESSION['username']) ?></span>
        <div class="user-actions">
            <a href="settings.php" class="settings-link">Settings</a>
            <a href="api/auth.php?action=logout" class="logout-btn">You go out</a>
        </div>
    </div>
</div>        </div>

        <!-- Main Chat Area -->
        <div class="main-content">
            <div class="chat-container">
                <!-- Messages Container -->
                <div class="messages-container" id="messagesContainer">
                    <div class="welcome-message">
                        <div class="welcome-icon">🤖</div>
                        <h1>Welcome to Ollama PHP WebUI</h1>
                        <p>Select a model and start chatting</p>
                        
                        <?php if (!empty($models)): ?>
                            <div class="models-list">
                                <h3>Models available:</h3>
                                <?php foreach ($models as $model): ?>
                                    <div class="model-item"><?= htmlspecialchars($model['name']) ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif (isset($error)): ?>
                            <div class="error-message">
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Input Area -->
                <div class="input-container">
                    <div class="model-selector">
                        <select id="modelSelect">
                            <option value="">Select a model...</option>
                            <?php if (!empty($models)): ?>
                                <?php foreach ($models as $model): ?>
                                    <option value="<?= htmlspecialchars($model['name']) ?>">
                                        <?= htmlspecialchars($model['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

    <!-- Aggiungi questa sezione per i file allegati -->
    <div class="attached-files" id="attachedFiles" style="display: none;">
        <div class="attached-files-header">
            <span>Attached files:</span>
            <button type="button" class="clear-files-btn" id="clearFilesBtn">Remove all</button>
        </div>
        <div class="attached-files-list" id="attachedFilesList"></div>
    </div>
    
    <form id="messageForm" class="message-form">
        <div class="input-group">
            <div class="message-input-container">
                <!-- Aggiungi il pulsante per allegare file -->
                <button type="button" class="attach-file-btn" id="attachFileBtn" title="Attached files">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M14 2v6h6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 13H8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 17H8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M10 9H8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                
                <textarea 
                    id="messageInput" 
                    placeholder="Write a message..." 
                    rows="1"
                    autocomplete="off"
                ></textarea>
                
                <input type="file" id="fileInput" multiple style="display: none;" accept=".txt,.pdf,.doc,.docx,.xls,.xlsx,.csv,.json,.xml,.html,.css,.js,.py,.java,.cpp,.c,.php,.md,.jpg,.jpeg,.png,.gif,.webp">
                
                <button type="submit" class="send-button" id="sendBtn" title="Send message (Ctrl+Enter)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M22 2L11 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M22 2L15 22L11 13L2 9L22 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>
        </div>
        
        <div class="input-footer">
            <div class="shortcut-hint">
                <kbd>Ctrl</kbd> + <kbd>Enter</kbd> to send
            </div>
        </div>
    </form>
</div>
                    
                </div>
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

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay" style="display: none;">
        <div class="loading-spinner">
            <div class="spinner"></div>
            <p>Processing in progress...</p>
        </div>
    </div>
    <script src="assets/js/app.js"></script>
    <!-- Includi queste librerie nell'head del tuo HTML -->
<script src="vendor/marked.js"></script>
<script src="vendor/highlight.js"></script>
<!--<link rel="stylesheet" href="vendor/highlight.css">-->

</body>
</html>
