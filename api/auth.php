<?php
require_once '../config.php';
require_once '../includes/Database.php';
require_once '../includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'logout':
        $auth->logout();
        echo json_encode(['success' => true]);
        header('Location: ../login.php');
        break;
        
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
}
?>
