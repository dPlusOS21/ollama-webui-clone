<?php
require_once '../config.php';
require_once '../includes/Database.php';
require_once '../includes/Auth.php';
require_once '../includes/OllamaClient.php';

// Clears any previous buffers
while (ob_get_level()) {
    ob_end_clean();
}

$db = new Database();
$auth = new Auth($db);

if (!$auth->isLoggedIn()) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

// Debug
error_log("OLLAMA.PHP CALLED - Action: " . ($_GET['action'] ?? 'None'));

$ollama = new OllamaClient();
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        // === MODELS LIST ===================================================
        case 'models':
            $models = $ollama->getModels();

            if (is_array($models)) {
                echo json_encode($models);
            } elseif (is_string($models)) {
                $ollama_data = json_decode($models, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new Exception('Non-JSON response from Ollama: ' . json_last_error_msg());
                }

                $formatted_response = [
                    'local' => [],
                    'cloud' => [],
                    'models' => $ollama_data['models'] ?? []
                ];

                if (isset($ollama_data['models']) && is_array($ollama_data['models'])) {
                    foreach ($ollama_data['models'] as $model) {
                        if (!empty($model['remote_model'])) {
                            $formatted_response['cloud'][] = $model;
                        } else {
                            $formatted_response['local'][] = $model;
                        }
                    }
                }

                echo json_encode($formatted_response);
            } else {
                // fallback
                $formatted_response = getModelsDirectly();
                echo json_encode($formatted_response);
            }
            break;

        // === GENERATE RESPONSE FROM MODEL =====================================
        case 'generate':
            $data = json_decode(file_get_contents('php://input'), true);
            $model = $data['model'] ?? '';
            $prompt = $data['prompt'] ?? '';

            if (!$model || !$prompt) {
                throw new Exception('Model and prompt required');
            }

            $response = $ollama->generateResponse($model, $prompt);
            echo json_encode($response);
            break;

        // === INVALID ACTION ===============================================
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

// ============================================================================
// DIRECT FALLBACK FUNCTION
// ============================================================================
function getModelsDirectly() {
    if (!defined('OLLAMA_BASE_URL')) {
        throw new Exception('OLLAMA_BASE_URL constant not defined in config.php');
    }

    $url = rtrim(OLLAMA_BASE_URL, '/') . "/api/tags";

    $context = stream_context_create([
        'http' => [
            'timeout' => 10,
            'ignore_errors' => true
        ]
    ]);

    $response = @file_get_contents($url, false, $context);

    if ($response === FALSE) {
        $error = error_get_last();
        throw new Exception('Unable to connect to Ollama: ' . ($error['message'] ?? 'Unknown error'));
    }

    $ollama_data = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Non-JSON response from Ollama: ' . json_last_error_msg());
    }

    $formatted_response = [
        'local' => [],
        'cloud' => [],
        'models' => $ollama_data['models'] ?? []
    ];

    if (isset($ollama_data['models']) && is_array($ollama_data['models'])) {
        foreach ($ollama_data['models'] as $model) {
            if (!empty($model['remote_model'])) {
                $formatted_response['cloud'][] = $model;
            } else {
                $formatted_response['local'][] = $model;
            }
        }
    }

    return $formatted_response;
}
?>
