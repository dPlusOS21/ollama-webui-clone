<?php
class CloudManager {
    private $db;
    private $apiKey;
    
    public function __construct($database) {
        $this->db = $database;
        $this->apiKey = $this->db->getSetting('ollama_api_key');
    }
    
    public function isCloudEnabled() {
        return $this->db->getSetting('cloud_enabled') === '1' && !empty($this->apiKey);
    }
    
    public function getApiKey() {
        return $this->apiKey;
    }
    
    public function setApiKey($apiKey) {
        $this->apiKey = $apiKey;
        return $this->db->setSetting('ollama_api_key', $apiKey);
    }
    
    public function getCloudModels() {
        // Check cache first
        $cachedModels = $this->getCachedModels();
        if ($cachedModels) {
            return $cachedModels;
        }
        
        // Fetch from API cloud
        $models = $this->fetchCloudModels();
        if ($models) {
            $this->cacheModels($models);
        }
        
        return $models;
    }
    
    private function getCachedModels() {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT model_details FROM cloud_models_cache 
            WHERE last_updated > datetime('now', '-1 hour')
        ");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result ? json_decode($result['model_details'], true) : null;
    }
    
    private function cacheModels($models) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            INSERT OR REPLACE INTO cloud_models_cache (model_name, model_details) 
            VALUES ('all_models', ?)
        ");
        return $stmt->execute([json_encode($models)]);
    }
    
    private function fetchCloudModels() {
        if (!$this->apiKey) {
            return [];
        }
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => OLLAMA_CLOUD_URL . '/api/tags',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => OLLAMA_API_TIMEOUT,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey
            ]
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            $data = json_decode($response, true);
            return $data['models'] ?? [];
        }
        
        error_log("Cloud API error: HTTP $httpCode - $response");
        return [];
    }
    
    public function testConnection() {
        $models = $this->getCloudModels();
        return !empty($models);
    }
}
?>
