<?php
require_once '../config.php';
require_once '../includes/Database.php';
require_once '../includes/Auth.php';
require_once '../includes/CloudManager.php';

$db = new Database();
$auth = new Auth($db);
$cloudManager = new CloudManager($db);

if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'test_connection':
            $success = $cloudManager->testConnection();
            echo json_encode(['success' => $success]);
            break;
            
        case 'get_models':
            $models = $cloudManager->getCloudModels();
            echo json_encode(['models' => $models]);
            break;
            
        case 'set_api_key':
            $data = json_decode(file_get_contents('php://input'), true);
            $apiKey = $data['api_key'] ?? '';
            
            if (empty($apiKey)) {
                http_response_code(400);
                echo json_encode(['error' => 'API Key required']);
                break;
            }
            
            $success = $cloudManager->setApiKey($apiKey);
            echo json_encode(['success' => $success]);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
