<?php
require_once '../config.php';
require_once '../includes/Database.php';
require_once '../includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

if (!$auth->isLoggedIn()) {
    http_response_code(401);
    exit('Unauthorized');
}

$fileId = $_GET['file_id'] ?? null;
$filePath = $_GET['file_path'] ?? null;

if (!$fileId && !$filePath) {
    http_response_code(400);
    exit('File ID or path required');
}

$pdo = $db->getConnection();
$userId = $auth->getCurrentUserId();

try {
    if ($fileId) {
        // Retrieve the file path from the database
        $stmt = $pdo->prepare("
            SELECT mf.file_path, mf.file_name, mf.file_type 
            FROM message_files mf 
            INNER JOIN messages m ON mf.message_id = m.id 
            INNER JOIN chats c ON m.chat_id = c.id 
            WHERE mf.id = ? AND c.user_id = ?
        ");
        $stmt->execute([$fileId, $userId]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$file) {
            http_response_code(404);
            exit('File non trovato');
        }
        
        $filePath = $file['file_path'];
        $fileName = $file['file_name'];
        $fileType = $file['file_type'];
    } else {
        // Verify that the user has access to the file
        $stmt = $pdo->prepare("
            SELECT mf.file_name, mf.file_type 
            FROM message_files mf 
            INNER JOIN messages m ON mf.message_id = m.id 
            INNER JOIN chats c ON m.chat_id = c.id 
            WHERE mf.file_path = ? AND c.user_id = ?
        ");
        $stmt->execute([$filePath, $userId]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$file) {
            http_response_code(404);
            exit('File not found');
        }
        
        $fileName = $file['file_name'];
        $fileType = $file['file_type'];
    }
    
    $absolutePath = __DIR__ . '/../' . $filePath;
    
    if (!file_exists($absolutePath)) {
        http_response_code(404);
        exit('File not found on server');
    }
    
    // Set download headers
    header('Content-Type: ' . $fileType);
    header('Content-Disposition: inline; filename="' . $fileName . '"');
    header('Content-Length: ' . filesize($absolutePath));
    header('Cache-Control: public, max-age=3600');
    
    readfile($absolutePath);
    exit;
    
} catch (Exception $e) {
    http_response_code(500);
    exit('Internal Server Error');
}
?>
