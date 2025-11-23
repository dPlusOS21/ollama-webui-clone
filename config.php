<?php
// Prevents multiple inclusions
if (defined('CONFIG_LOADED')) {
    return;
}
define('CONFIG_LOADED', true);

// Application configuration
define('APP_NAME', 'Ollama PHP WebUI Clone');
define('APP_VERSION', '1.0.0');
define('DB_PATH', __DIR__ . '/data/database.sqlite');
define('UPLOAD_DIR', __DIR__ . '/uploads');

// Ollama Configuration - with override capability
if (!defined('OLLAMA_BASE_URL')) {
    $ollamaUrlConfig = __DIR__ . '/data/ollama_url.json';
    $defaultOllamaUrl = 'http://localhost:11434';

    if (file_exists($ollamaUrlConfig)) {
        $data = json_decode(file_get_contents($ollamaUrlConfig), true);
        if (isset($data['url']) && !empty($data['url'])) {
            define('OLLAMA_BASE_URL', $data['url']);
        } else {
            define('OLLAMA_BASE_URL', $defaultOllamaUrl);
        }
    } else {
        define('OLLAMA_BASE_URL', $defaultOllamaUrl);
    }
}

// Cloud configuration
if (!defined('OLLAMA_CLOUD_URL')) {
    define('OLLAMA_CLOUD_URL', 'https://api.ollama.com');
}

if (!defined('OLLAMA_API_TIMEOUT')) {
    define('OLLAMA_API_TIMEOUT', 30);
}

if (!defined('CLOUD_ENABLED')) {
    define('CLOUD_ENABLED', true);
}

if (!defined('CLOUD_MODEL_SUFFIX')) {
    define('CLOUD_MODEL_SUFFIX', '-cloud');
}

// Security configuration
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', 3600);
}

// Creazione directory necessarie
if (!file_exists(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0755, true);
if (!file_exists(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Loading configuration from database
function loadCloudConfig() {
    if (!defined('OLLAMA_API_KEY') && file_exists(DB_PATH)) {
        try {
            $pdo = new PDO("sqlite:" . DB_PATH);
            $stmt = $pdo->query("SELECT * FROM settings WHERE key_name = 'ollama_api_key'");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($result && !empty($result['value'])) {
                define('OLLAMA_API_KEY', $result['value']);
            }
        } catch (Exception $e) {
            // Ignore errors during startup
        }
    }
}
loadCloudConfig();
?>
