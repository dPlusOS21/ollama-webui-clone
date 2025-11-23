<?php
class OllamaClient {
    private $baseUrl;
    private $cloudManager;
    
    public function __construct($cloudManager = null) {
        $this->baseUrl = OLLAMA_BASE_URL;
        $this->cloudManager = $cloudManager;
    }
    
    public function getModels($includeCloud = true) {
        $localModels = $this->getLocalModels();
        
        if ($includeCloud && $this->cloudManager && $this->cloudManager->isCloudEnabled()) {
            $cloudModels = $this->cloudManager->getCloudModels();
            return [
                'local' => $localModels,
                'cloud' => $cloudModels
            ];
        }
        
        return ['local' => $localModels, 'cloud' => []];
    }
    
    private function getLocalModels() {
        try {
            $response = $this->makeRequest('/api/tags', 'GET');
            return $response['models'] ?? [];
        } catch (Exception $e) {
            error_log("Local models error: " . $e->getMessage());
            return [];
        }
    }
    
    public function generateResponse($model, $messages, $isCloud = false, $callback = null) {
        if ($isCloud && $this->cloudManager) {
            return $this->cloudManager->generateCloudResponse($model, $messages, $callback);
        } else {
            return $this->generateLocalResponse($model, $messages, $callback);
        }
    }
    
    private function generateLocalResponse($model, $messages, $callback) {
        $data = [
            'model' => $model,
            'messages' => $messages,
            'stream' => true
        ];
        
        $this->makeStreamRequest('/api/chat', 'POST', $data, $callback);
    }
    
    private function makeRequest($endpoint, $method = 'GET', $data = null) {
        $url = $this->baseUrl . $endpoint;
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, OLLAMA_API_TIMEOUT);
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json'
            ]);
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            throw new Exception("Ollama API error: HTTP $httpCode");
        }
        
        return json_decode($response, true);
    }
    
    private function makeStreamRequest($endpoint, $method = 'POST', $data = null, $callback) {
        $url = $this->baseUrl . $endpoint;
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $data) use ($callback) {
            $lines = explode("\n", $data);
            foreach ($lines as $line) {
                if (strpos($line, 'data: ') === 0) {
                    $json = substr($line, 6);
                    if ($json !== '[DONE]') {
                        $callback(json_decode($json, true));
                    }
                }
            }
            return strlen($data);
        });
        
        curl_exec($ch);
        curl_close($ch);
    }
}
?>
