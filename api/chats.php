<?php
// Disable error output to the screen, but log them
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../data/php_errors.log');

// Start output buffering to catch any unwanted output
ob_start();

try {
    require_once '../config.php';
    require_once '../includes/Database.php';
    require_once '../includes/Auth.php';

    $db = new Database();
    $auth = new Auth($db);

    if (!$auth->isLoggedIn()) {
        throw new Exception('Unauthorized');
    }

    $pdo = $db->getConnection();
    $userId = $auth->getCurrentUserId();

    // Set JSON header
    header('Content-Type: application/json');

    // Determine the HTTP method
    $method = $_SERVER['REQUEST_METHOD'];

    // Decode any JSON from the body
    $input = [];
    if (in_array($method, ['POST', 'PUT', 'PATCH'])) {
        $raw = file_get_contents('php://input');
        if (!empty($raw)) {
            $input = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception('Invalid JSON in request body');
            }
        }
    }

    switch ($method) {
        /* ======================================================
           GET – User's chat list
        ====================================================== */
        case 'GET':
            $stmt = $pdo->prepare("
                SELECT c.*, 
                       (SELECT content 
                        FROM messages 
                        WHERE chat_id = c.id 
                        ORDER BY created_at DESC 
                        LIMIT 1) AS last_message
                FROM chats c
                WHERE c.user_id = ?
                ORDER BY c.updated_at DESC
            ");
            $stmt->execute([$userId]);
            $chats = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Clears buffer and sends response
            ob_clean();
            echo json_encode($chats);
            break;

        /* ======================================================
           POST – Create a new chat
        ====================================================== */
        case 'POST':
            $title = trim($input['title'] ?? 'New Chat');
            $model = trim($input['model'] ?? 'llama2');

            $stmt = $pdo->prepare("INSERT INTO chats (user_id, title, model) VALUES (?, ?, ?)");
            $stmt->execute([$userId, $title, $model]);

            $chatId = $pdo->lastInsertId();
            
            ob_clean();
            echo json_encode([
                'id' => (int)$chatId, 
                'title' => $title, 
                'model' => $model
            ]);
            break;

        /* ======================================================
           PUT – Update chat title
        ====================================================== */
        case 'PUT':
            $chatId = $input['chat_id'] ?? null;
            $newTitle = trim($input['title'] ?? '');

            if (!$chatId || $newTitle === '') {
                throw new Exception('Missing parameters: chat_id and title are required');
            }

            // Check chat properties
            $check = $pdo->prepare("SELECT id FROM chats WHERE id = ? AND user_id = ?");
            $check->execute([$chatId, $userId]);
            if (!$check->fetch()) {
                throw new Exception('Chat not found or does not belong to the user');
            }

            // Update title and timestamp
            $stmt = $pdo->prepare("UPDATE chats SET title = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $success = $stmt->execute([$newTitle, $chatId]);

            if ($success) {
                ob_clean();
                echo json_encode([
                    'success' => true, 
                    'chat_id' => (int)$chatId, 
                    'title' => $newTitle
                ]);
            } else {
                throw new Exception('Error updating title');
            }
            break;

        /* ======================================================
           DELETE – Delete chats and associated messages
        ====================================================== */
        case 'DELETE':
            // Supports both ?id= and ?chat_id=
            $chatId = $_GET['id'] ?? $_GET['chat_id'] ?? null;

            if (!$chatId) {
                throw new Exception('Chat ID missing');
            }

            // Check ownership
            $stmt = $pdo->prepare("SELECT id FROM chats WHERE id = ? AND user_id = ?");
            $stmt->execute([$chatId, $userId]);
            if (!$stmt->fetch()) {
                throw new Exception('Chat not found');
            }

            // Start transaction
            $pdo->beginTransaction();
            
            try {
                // Delete messages and chats
                $pdo->prepare("DELETE FROM messages WHERE chat_id = ?")->execute([$chatId]);
                $pdo->prepare("DELETE FROM chats WHERE id = ?")->execute([$chatId]);
                
                $pdo->commit();
                
                ob_clean();
                echo json_encode(['success' => true]);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                throw new Exception('Error while deleting:: ' . $e->getMessage());
            }
            break;

        /* ======================================================
           Method not supported
        ====================================================== */
        default:
            throw new Exception('Method not supported', 405);
    }

} catch (Exception $e) {
    // Clears buffer and sends JSON error
    ob_clean();
    
    // Determine appropriate HTTP code
    $httpCode = 500;
    if (strpos($e->getMessage(), 'Unauthorized') !== false) {
        $httpCode = 401;
    } elseif (strpos($e->getMessage(), 'not found') !== false) {
        $httpCode = 404;
    } elseif (strpos($e->getMessage(), 'Method not supported') !== false) {
        $httpCode = 405;
    } elseif (strpos($e->getMessage(), 'Missing parameters') !== false) {
        $httpCode = 400;
    }
    
    http_response_code($httpCode);
    echo json_encode(['error' => $e->getMessage()]);
    
    // Error log
    error_log("Chats.php error: " . $e->getMessage());
}

// Close buffer
ob_end_flush();
?>
