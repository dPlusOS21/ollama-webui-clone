<?php
// Debug: Show all errors
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once '../config.php';
require_once '../includes/Database.php';
require_once '../includes/Auth.php';
require_once '../includes/OllamaClient.php';
require_once '../includes/CloudManager.php';

$db = new Database();
$auth = new Auth($db);
$cloudManager = new CloudManager($db);
$ollama = new OllamaClient($cloudManager);

if (!$auth->isLoggedIn()) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo = $db->getConnection();
$userId = $auth->getCurrentUserId();

// Upload configuration
$uploadDir = __DIR__ . '/../uploads';
$documentsDir = $uploadDir . '/documents';
$imagesDir = $uploadDir . '/images';

// Create directories if they don't exist
if (!is_dir($documentsDir)) {
    if (!mkdir($documentsDir, 0755, true)) {
        error_log("Unable to create directory: $documentsDir");
    }
}
if (!is_dir($imagesDir)) {
    if (!mkdir($imagesDir, 0755, true)) {
        error_log("Unable to create directory: $imagesDir");
    }
}

$chatId = $_GET['chat_id'] ?? null;

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($chatId) {
            try {
                $stmt = $pdo->prepare("
                    SELECT role, content, created_at 
                    FROM messages 
                    WHERE chat_id = ? 
                    ORDER BY created_at ASC
                ");
                $stmt->execute([$chatId]);
                $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                header('Content-Type: application/json');
                echo json_encode($messages);
            } catch (Exception $e) {
                error_log("Errore GET messages: " . $e->getMessage());
                http_response_code(500);
                echo json_encode(['error' => 'Internal Server Error']);
            }
        } else {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'chat_id required']);
        }
        break;
        
    case 'POST':
        try {
            $input = file_get_contents('php://input');
            if (empty($input)) {
                throw new Exception('Empty input data');
            }
            
            $data = json_decode($input, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception('Invalid JSON: ' . json_last_error_msg());
            }
            
            $message = $data['message'] ?? '';
            $chatId = $data['chat_id'] ?? null;
            $model = $data['model'] ?? 'llama2';
            $isCloud = $data['is_cloud'] ?? false;
            $files = $data['files'] ?? [];
            
            error_log("Message received: " . substr($message, 0, 100));
            error_log("Chat ID: " . ($chatId ?: 'null'));
            error_log("Model: $model");
            error_log("Files count: " . count($files));
            
            // If there is no message but there are files, create a default message
            if (empty($message) && !empty($files)) {
                $fileNames = array_map(function($file) {
                    return $file['name'] ?? 'Unknown file';
                }, $files);
                $message = "I have attached " . count($files) . " file: " . implode(', ', $fileNames);
            }
            
            if (empty($message) && empty($files)) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Requested message or attached files']);
                exit;
            }
            
            // Verify that the cloud is enabled if required
            if ($isCloud && !$cloudManager->isCloudEnabled()) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Cloud not configured or enabled']);
                exit;
            }
            
            if (!$chatId) {
                // Create new chat
                $stmt = $pdo->prepare("
                    INSERT INTO chats (user_id, title, model, is_cloud) 
                    VALUES (?, ?, ?, ?)
                ");
                $title = substr($message, 0, 50) . (strlen($message) > 50 ? '...' : '');
                $stmt->execute([$userId, $title, $model, $isCloud ? 1 : 0]);
                $chatId = $pdo->lastInsertId();
                error_log("New chat created with ID: $chatId");
            } else {
                // Verify that the chat belongs to the user
                $stmt = $pdo->prepare("SELECT id FROM chats WHERE id = ? AND user_id = ?");
                $stmt->execute([$chatId, $userId]);
                if (!$stmt->fetch()) {
                    http_response_code(404);
                    header('Content-Type: application/json');
                    echo json_encode(['error' => 'Chat not found']);
                    exit;
                }
            }
            
            // Save user message with file information
            $messageWithFiles = $message;
            $savedFiles = [];
            
            if (!empty($files)) {
                $fileInfo = "\n\n[Attached files: " . count($files) . "]\n";
                foreach ($files as $file) {
                    $fileInfo .= "- " . ($file['name'] ?? 'Unknown') . " (" . ($file['type'] ?? 'Type unknown') . ")\n";
                    
                    // Save the file physically
                    $savedFile = saveUploadedFile($file, $documentsDir, $imagesDir);
                    if ($savedFile) {
                        $savedFiles[] = $savedFile;
                    }
                }
                $messageWithFiles .= $fileInfo;
            }
            
            $stmt = $pdo->prepare("INSERT INTO messages (chat_id, role, content) VALUES (?, 'user', ?)");
            $stmt->execute([$chatId, $messageWithFiles]);
            $messageId = $pdo->lastInsertId();
            
            error_log("User message saved with ID: $messageId");
            
            // Save file information to the database
            if (!empty($savedFiles)) {
                foreach ($savedFiles as $fileData) {
                    $stmt = $pdo->prepare("
                        INSERT INTO message_files (message_id, file_name, file_path, file_type, file_size) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $messageId,
                        $fileData['name'],
                        $fileData['path'],
                        $fileData['type'],
                        $fileData['size']
                    ]);
                    error_log("Saved file: " . $fileData['name']);
                }
            }
            
            // Configuring Server-Sent Events
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');
            
            // Disable compression and buffering
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', 1);
            }
            @ini_set('zlib.output_compression', 0);
            @ini_set('output_buffering', 0);
            @ini_set('implicit_flush', 1);
            
            // Send headers immediately
            if (ob_get_level() > 0) {
                ob_end_flush();
            }
            ob_implicit_flush(true);
            
            $responseContent = '';
            
            // Prepare the prompt by including the contents of the files
            $fullPrompt = $message;
            
            // Add file contents to prompt if present
            if (!empty($files)) {
                $fileContext = "\n\nContext from attached files:\n";
                foreach ($files as $file) {
                    if (isset($file['content'])) {
                        $fileContext .= "=== Start of file: " . ($file['name'] ?? 'Unknown') . " ===\n";
                        
                        // For images, use a description instead of binary content
                        if (strpos($file['type'] ?? '', 'image/') === 0) {
                            $fileContext .= "[Image file: " . ($file['name'] ?? 'Unknown') . "]\n";
                        } else {
                            // For text files, include the contents (truncated if too long)
                            $content = $file['content'];
                            if (strlen($content) > 10000) {
                                $content = substr($content, 0, 10000) . "\n...[truncated content]...";
                            }
                            $fileContext .= $content . "\n";
                        }
                        
                        $fileContext .= "=== End of file: " . ($file['name'] ?? 'Unknown') . " ===\n\n";
                    }
                }
                $fullPrompt = $fileContext . "\nRequest: " . $message;
            }
            
            error_log("Send request to Ollama with prompt: " . substr($fullPrompt, 0, 200));
            
            // Call to Ollama
            $currentApiKey = $cloudManager->getApiKey();
                        
            $url = OLLAMA_BASE_URL . '/api/chat';

            $postData = [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $fullPrompt
                    ]
                ],
                'stream' => true
            ];

            // Header with API key
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $currentApiKey
            ];

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => implode("\r\n", $headers),
                    'content' => json_encode($postData),
                    'timeout' => 60,
                    'ignore_errors' => true
                ]
            ]);

            $stream = fopen($url, 'r', false, $context);

            if (!$stream) {
                throw new Exception('Unable to connect to Ollama Cloud or remote server.');
            }

            $responseContent = '';

            while (!feof($stream)) {
                $line = fgets($stream);
                if ($line === false || trim($line) === '') {
                    continue;
                }

                // JSON decoding (JSONL streaming)
                $data = json_decode(trim($line), true);

                if (json_last_error() === JSON_ERROR_NONE) {
                    if (isset($data['message']['content'])) {
                        $content = $data['message']['content'];
                        $responseContent .= $content;

                        // Send the chunk as an SSE event
                        $eventData = json_encode([
                            'content' => $content,
                            'type' => 'chunk'
                        ]);
                        echo "data: {$eventData}\n\n";

                        if (ob_get_level() > 0) ob_flush();
                        flush();
                    }

                    if (isset($data['error'])) {
                        throw new Exception($data['error']);
                    }

                    if (isset($data['done']) && $data['done']) {
                        break;
                    }
                }
            }

            fclose($stream);

            // Send completion event
            $completionData = json_encode([
                'done' => true,
                'type' => 'completion'
            ]);
            echo "data: {$completionData}\n\n";
            if (ob_get_level() > 0) ob_flush();
            flush();
            
            // Save complete answer to database
            if (!empty($responseContent)) {
                $stmt = $pdo->prepare("INSERT INTO messages (chat_id, role, content) VALUES (?, 'assistant', ?)");
                $stmt->execute([$chatId, $responseContent]);
                
                // Update chat timestamp and preview
                $stmt = $pdo->prepare("UPDATE chats SET updated_at = CURRENT_TIMESTAMP, last_message = ? WHERE id = ?");
                $preview = substr($responseContent, 0, 100) . (strlen($responseContent) > 100 ? '...' : '');
                $stmt->execute([$preview, $chatId]);
                
                error_log("AI response saved for chat ID: $chatId");
            }
            
        } catch (Exception $e) {
            error_log("Error in POST messages.php: " . $e->getMessage());
            
            // Send error as SSE event
            $errorData = json_encode([
                'error' => $e->getMessage(),
                'type' => 'error'
            ]);
            echo "data: {$errorData}\n\n";
            if (ob_get_level() > 0) ob_flush();
            flush();
        }
        
        break;

    case 'DELETE':
        try {
            if (!$chatId) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'chat_id required']);
                exit;
            }

            // Verify that the chat belongs to the user
            $stmt = $pdo->prepare("SELECT id FROM chats WHERE id = ? AND user_id = ?");
            $stmt->execute([$chatId, $userId]);
            if (!$stmt->fetch()) {
                http_response_code(404);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Chat not found']);
                exit;
            }

            // Start a transaction
            $pdo->beginTransaction();
            
            // Recover the paths of files to be deleted
            $stmt = $pdo->prepare("
                SELECT mf.file_path 
                FROM message_files mf 
                INNER JOIN messages m ON mf.message_id = m.id 
                WHERE m.chat_id = ?
            ");
            $stmt->execute([$chatId]);
            $filesToDelete = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Delete physical files
            foreach ($filesToDelete as $filePath) {
                $absolutePath = __DIR__ . '/../' . $filePath;
                if (file_exists($absolutePath)) {
                    unlink($absolutePath);
                }
            }

            // Delete files associated with messages
            $stmt = $pdo->prepare("
                DELETE FROM message_files 
                WHERE message_id IN (SELECT id FROM messages WHERE chat_id = ?)
            ");
            $stmt->execute([$chatId]);

            // Delete chat messages
            $stmt = $pdo->prepare("DELETE FROM messages WHERE chat_id = ?");
            $stmt->execute([$chatId]);

            // Delete the chat
            $stmt = $pdo->prepare("DELETE FROM chats WHERE id = ?");
            $stmt->execute([$chatId]);

            $pdo->commit();
            
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Chat successfully deleted']);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error in DELETE messages.php: " . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Error while deleting: ' . $e->getMessage()]);
        }
        break;
        
    default:
        http_response_code(405);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Method not allowed']);
        break;
}

/**
 * Save an uploaded file to the filesystem
 */
function saveUploadedFile($fileData, $documentsDir, $imagesDir) {
    if (!isset($fileData['content']) || !isset($fileData['name'])) {
        error_log("Missing file data for saving");
        return null;
    }
    
    $fileName = $fileData['name'];
    $fileType = $fileData['type'] ?? 'application/octet-stream';
    $fileContent = $fileData['content'];
    
    // Determine the destination directory
    if (strpos($fileType, 'image/') === 0) {
        $targetDir = $imagesDir;
    } else {
        $targetDir = $documentsDir;
    }
    
    // Generate a unique name for the file
    $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
    $uniqueFileName = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);
    $relativePath = 'uploads/' . (strpos($fileType, 'image/') === 0 ? 'images/' : 'documents/') . $uniqueFileName;
    $absolutePath = $targetDir . '/' . $uniqueFileName;
    
    // Decode the base64 and save the file
    if (strpos($fileContent, 'base64,') !== false) {
        $fileContent = substr($fileContent, strpos($fileContent, 'base64,') + 7);
    }
    
    $fileDataDecoded = base64_decode($fileContent);
    if ($fileDataDecoded === false) {
        error_log("Unable to decode base64 file: $fileName");
        return null;
    }
    
    if (file_put_contents($absolutePath, $fileDataDecoded) === false) {
        error_log("Unable to save file: $absolutePath");
        return null;
    }
    
    error_log("File saved successfully: $absolutePath");
    
    return [
        'name' => $fileName,
        'path' => $relativePath,
        'type' => $fileType,
        'size' => strlen($fileDataDecoded)
    ];
}
?>
