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

if (!$auth->isAdmin()) {
    die('Access denied. Only administrators can access this page.');
}

// ============================================================================
// AJAX HANDLING FOR TOGGLE_STATUS (disable/enable user)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    
    $ajaxAction = $_POST['ajax_action'] ?? '';
    $targetUserId = intval($_POST['user_id'] ?? 0);
    $newIsActive = intval($_POST['is_active'] ?? 0);
    
    if ($ajaxAction === 'toggle_status') {
        if ($targetUserId == $auth->getCurrentUserId()) {
            echo json_encode(['success' => false, 'message' => 'You cannot disable your own account']);
            exit;
        }
        
        try {
            $pdo = $db->getConnection();
            
            // UPDATE: Set the new value (0 or 1)
            $stmt = $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?");
            $result = $stmt->execute([$newIsActive, $targetUserId]);
            
            if (!$result) {
                throw new Exception('Database update error');
            }
            
            // Verify that the value has actually been updated
            $verifyStmt = $pdo->prepare("SELECT is_active FROM users WHERE id = ?");
            $verifyStmt->execute([$targetUserId]);
            $row = $verifyStmt->fetch(PDO::FETCH_ASSOC);
            $realStatus = intval($row['is_active'] ?? 0);
            
            echo json_encode([
                'success' => true,
                'message' => $newIsActive ? 'User enabled' : 'User disabled',
                'newStatus' => $newIsActive ? 'Active' : 'Disabled',
                'newButtonText' => $newIsActive ? 'Disable' : 'Enabled',
                'isActive' => $newIsActive,
                'realStatus' => $realStatus
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error DB: ' . $e->getMessage()]);
        }
        exit;
    }
}

// ============================================================================
// NORMAL ACTIONS MANAGEMENT (POST form - role change, 2FA reset, delete)
// ============================================================================
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['ajax_action'])) {
    $action = $_POST['action'] ?? '';
    $targetUserId = intval($_POST['user_id'] ?? 0);
    
    try {
        $pdo = $db->getConnection();
        
        switch ($action) {
            case 'change_role':
                $newRole = $_POST['new_role'] ?? '';
                if (empty($newRole) || !in_array($newRole, ['user', 'admin'])) {
                    throw new Exception('Invalid role');
                }
                if ($targetUserId == $auth->getCurrentUserId()) {
                    throw new Exception('You can\'t change your own role');
                }
                
                $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
                $stmt->execute([$newRole, $targetUserId]);
                
                $success = 'Role successfully updated';
                header('Refresh: 1; url=' . $_SERVER['PHP_SELF']);
                break;
                
            case 'delete_user':
                if ($targetUserId == $auth->getCurrentUserId()) {
                    throw new Exception('NYou cannot delete your own account');
                }
                
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$targetUserId]);
                
                $success = 'User permanently deleted';
                header('Refresh: 1; url=' . $_SERVER['PHP_SELF']);
                break;
                
            case 'reset_2fa':
                if ($targetUserId == $auth->getCurrentUserId()) {
                    throw new Exception('You cannot reset your own 2FA from here');
                }
                
                $stmt = $pdo->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = ?");
                $stmt->execute([$targetUserId]);
                
                $success = '2FA reset for user';
                header('Refresh: 1; url=' . $_SERVER['PHP_SELF']);
                break;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ============================================================================
// LOAD ALL USERS WITH FULL CONVERSION (FIX APPLIED)
// ============================================================================
$users = [];
$totalUsers = 0;
$activeUsers = 0;
$admins = 0;
$users2FA = 0;

try {
    $pdo = $db->getConnection();
    
    try {
        // QUERY TO LOAD USERS
        $stmt = $pdo->query("SELECT id, username, email, role, is_active, two_factor_enabled, created_at, last_login FROM users ORDER BY created_at DESC");
        $usersRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // *** CRUCIAL CONVERSION: Convert ALL values ​​from string to integer ***
        $users = array_map(function($user) {
            return [
                'id' => intval($user['id'] ?? 0),
                'username' => $user['username'] ?? '',
                'email' => $user['email'] ?? null,
                'role' => $user['role'] ?? 'user',
                'is_active' => intval($user['is_active'] ?? 1),    // <--- CORRECTION APPLIED
                'two_factor_enabled' => intval($user['two_factor_enabled'] ?? 0),  // <--- CCORRECTION APPLIED
                'created_at' => $user['created_at'] ?? '',
                'last_login' => $user['last_login'] ?? null
            ];
        }, $usersRaw);
        
    } catch (PDOException $e) {
        // FALLBACK for databases without new columns
        $stmt = $pdo->query("SELECT id, username, email, role, is_active, created_at FROM users ORDER BY created_at DESC");
        $usersBasic = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Conversion also in fallback - FIX APPLIED
        $users = array_map(function($user) {
            return [
                'id' => intval($user['id'] ?? 0),
                'username' => $user['username'] ?? '',
                'email' => $user['email'] ?? null,
                'role' => $user['role'] ?? 'user',
                'is_active' => intval($user['is_active'] ?? 1),  // <--- FIX: Now use the value from DB
                'two_factor_enabled' => 0,
                'created_at' => $user['created_at'] ?? '',
                'last_login' => null
            ];
        }, $usersBasic);
    }
    
    // CCalculate statistics AFTER conversion - CORRECTION APPLIED
    $totalUsers = count($users);
    $activeUsers = count(array_filter($users, fn($u) => $u['is_active'] === 1));  // <--- STRICT USE (===)
    $admins = count(array_filter($users, fn($u) => $u['role'] === 'admin'));      // <--- STRICT USE (===)
    $users2FA = count(array_filter($users, fn($u) => $u['two_factor_enabled'] === 1)); // <--- STRICT USE (===)
    
} catch (Exception $e) {
    $error = 'Error loading users: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: var(--sidebar-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 20px;
            text-align: center;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: var(--accent-color);
            margin: 10px 0;
        }
        
        .stat-label {
            color: #999;
            font-size: 14px;
        }
        
        .users-table-container {
            background: var(--sidebar-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            overflow-x: auto;
        }
        
        .users-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .users-table th {
            text-align: left;
            padding: 12px;
            background: #2a2a2a;
            color: #e5e7eb;
            font-weight: 600;
            font-size: 14px;
            border-bottom: 2px solid var(--border-color);
        }
        
        .users-table td {
            padding: 12px;
            border-bottom: 1px solid var(--border-color);
            color: #ccc;
            font-size: 14px;
        }
        
        .users-table tr:hover {
            background: rgba(255, 255, 255, 0.02);
        }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
        }
        
        .badge-admin {
            background: rgba(139, 92, 246, 0.2);
            color: #a78bfa;
            border: 1px solid #a78bfa;
        }
        
        .badge-user {
            background: rgba(59, 130, 246, 0.2);
            color: #60a5fa;
            border: 1px solid #60a5fa;
        }
        
        .badge-active {
            background: rgba(16, 163, 127, 0.2);
            color: var(--accent-color);
            border: 1px solid var(--accent-color);
        }
        
        .badge-inactive {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            border: 1px solid #ef4444;
        }
        
        .action-select {
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            color: var(--message-text);
            padding: 6px 10px;
            border-radius: 4px;
            font-size: 12px;
            cursor: pointer;
        }
        
        .action-button {
            background: var(--accent-color);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 12px;
            cursor: pointer;
            margin-left: 5px;
            transition: all 0.2s;
        }
        
        .action-button:hover {
            background: var(--accent-hover);
        }
        
        .action-button.danger {
            background: #ef4444;
        }
        
        .action-button.danger:hover {
            background: #dc2626;
        }
        
        .action-button.delete {
            background: #b91c1c;
        }
        
        .action-button.delete:hover {
            background: #991b1b;
        }
        
        .search-box {
            margin-bottom: 20px;
        }
        
        .search-box input {
            width: 100%;
            max-width: 400px;
            padding: 12px 16px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 6px;
            color: var(--message-text);
            font-size: 14px;
        }
        
        .current-user-row {
            background: rgba(16, 163, 127, 0.05) !important;
        }
        
        .actions-cell {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
            align-items: center;
        }
        
        .success-message {
            background: rgba(16, 163, 127, 0.1);
            border: 1px solid var(--accent-color);
            color: var(--accent-color);
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
        
        .error-message {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid #ef4444;
            color: #ef4444;
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <h1 style="color: var(--message-text); margin: 0;">User Management</h1>
            <div>
                <a type="button" href="index.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Return to Chat</a> 
                <a type="button" href="settings.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Settings</a>
                <a type="button" href="admin_logs.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">View Log</a>
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="error-message">❌ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message">✅ <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <!-- STATISTICS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Users</div>
                <div class="stat-value"><?= $totalUsers ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Active Users</div>
                <div class="stat-value"><?= $activeUsers ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Administrators</div>
                <div class="stat-value"><?= $admins ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">With 2FA</div>
                <div class="stat-value"><?= $users2FA ?></div>
            </div>
        </div>
        
        <!-- USER TABLE -->
        <div class="users-table-container">
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="🔍 Search for users..." onkeyup="searchUsers()">
            </div>
            
            <table class="users-table" id="usersTable">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>State</th>
                        <th>2FA</th>
                        <th>Registered</th>
                        <th>Last Access</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr class="<?= $user['id'] == $auth->getCurrentUserId() ? 'current-user-row' : '' ?>" data-user-id="<?= $user['id'] ?>">
                            <td>
                                <strong><?= htmlspecialchars($user['username']) ?></strong>
                                <?php if ($user['id'] == $auth->getCurrentUserId()): ?>
                                    <span class="badge" style="background: rgba(16, 163, 127, 0.2); color: var(--accent-color); margin-left: 8px;">Tu</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($user['email'] ?? 'N/A') ?></td>
                            <td>
                                <span class="badge badge-<?= $user['role'] ?>">
                                    <?= $user['role'] == 'admin' ? '👑 Admin' : '👤 User' ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $user['is_active'] === 1 ? 'badge-active' : 'badge-inactive' ?>" data-status="<?= $user['id'] ?>">
                                    <?= $user['is_active'] === 1 ? '✓ Active' : '✗ Disabled' ?>
                                </span>
                            </td>
                            <td>
                                <?= $user['two_factor_enabled'] === 1 ? '🔐 Enabled' : '-' ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($user['created_at'])) ?></td>
                            <td>
                                <?= $user['last_login'] ? date('d/m/Y H:i', strtotime($user['last_login'])) : 'Mai' ?>
                            </td>
                            <td>
                                <?php if ($user['id'] != $auth->getCurrentUserId()): ?>
                                    <div class="actions-cell">
                                        <!-- ROLE CHANGE -->
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Do you confirm the change of role?');">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <input type="hidden" name="action" value="change_role">
                                            <select name="new_role" class="action-select" onchange="this.form.submit();">
                                                <option value="">Role...</option>
                                                <option value="user" <?= $user['role'] == 'user' ? 'selected' : '' ?>>User</option>
                                                <option value="admin" <?= $user['role'] == 'admin' ? 'selected' : '' ?>>Admin</option>
                                            </select>
                                        </form>
                                        
                                        <!-- DISABLE / ENABLE (AJAX) - FIX APPLIED: use === for strict comparison -->
                                        <button type="button" class="action-button <?= $user['is_active'] === 1 ? 'danger' : '' ?>" data-user-id="<?= $user['id'] ?>" data-is-active="<?= $user['is_active'] ?>" onclick="toggleUserStatus(this)">
                                            <?= $user['is_active'] === 1 ? 'Disable' : 'Enabled' ?>
                                        </button>
                                        
                                        <!-- 2FA RESET - FIX APPLIED: use === for close comparison -->
                                        <?php if ($user['two_factor_enabled'] === 1): ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Reset 2FA for this user?');">
                                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                <input type="hidden" name="action" value="reset_2fa">
                                                <button type="submit" class="action-button danger">
                                                    Reset 2FA
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <!-- DELETE USER -->
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('ATTENTION!\n\nAre you sure you want to PERMANENTLY DELETE the user? &quot;<?= htmlspecialchars($user['username']) ?>&quot;?\n\nThis action CANNOT be undone!');">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <input type="hidden" name="action" value="delete_user">
                                            <button type="submit" class="action-button delete">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span style="color: #666; font-size: 12px;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        /**
         * Function to search for users in the table
         */
        function searchUsers() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('usersTable');
            const rows = table.getElementsByTagName('tr');
            
            for (let i = 1; i < rows.length; i++) {
                const row = rows[i];
                const text = row.textContent.toLowerCase();
                
                if (text.indexOf(filter) > -1) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            }
        }
        
        /**
         * Function to disable/enable a user via AJAX
         * @param {HTMLElement} button - The button clicked
         */
        function toggleUserStatus(button) {
            const userId = button.getAttribute('data-user-id');
            const currentIsActive = parseInt(button.getAttribute('data-is-active'));
            const newIsActive = currentIsActive ? 0 : 1; // Inverti: 1->0, 0->1
            
            const actionText = currentIsActive ? 'disable' : 'enable';
            
            if (!confirm('Are you sure you want ' + actionText + ' this user?')) {
                return;
            }
            
            // Prepare data for AJAX request
            const formData = new FormData();
            formData.append('ajax_action', 'toggle_status');
            formData.append('user_id', userId);
            formData.append('is_active', newIsActive); // Send the NEW value (0 or 1)
            
            // Send AJAX request
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // ✅ Update button
                    button.textContent = data.newButtonText;
                    button.setAttribute('data-is-active', data.isActive ? '1' : '0');
                    
                    // Change hazard class - IMPROVED FIX
                    if (data.isActive) {
                        button.classList.remove('danger');
                    } else {
                        button.classList.add('danger');
                    }
                    
                    // ✅ Update your status badge
                    const statusBadge = document.querySelector('[data-status="' + userId + '"]');
                    if (statusBadge) {
                        statusBadge.textContent = data.newStatus === 'Active' ? '✓ Active' : '✗ Disabled';
                        statusBadge.className = 'badge ' + (data.newStatus === 'Active' ? 'badge-active' : 'badge-inactive');
                    }
                    
                    // ✅ Show success message
                    alert('✅ ' + data.message);
                    
                    // Reload page after 1 second for full sync
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                    
                } else {
                    // ❌ Error
                    alert('❌ Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('AJAX Error:', error);
                alert('❌ Connection error: ' + error);
            });
        }
    </script>
</body>
</html>
