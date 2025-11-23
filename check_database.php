<?php
/**
 * Database Diagnostic Script
 * Check the status of the database and features
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config.php';

?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Diagnostic</title>
<style>
    :root {
        --sidebar-bg: #171717;
        --main-bg: #0d0d0d;
        --message-text: #ffffff;
        --input-bg: #1a1a1a;
        --border-color: #2a2a2a;
        --accent-color: #10a37f;
        --accent-hover: #0d906f;
        --hover-bg: #2a2a2a;
    }

    body {
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        max-width: 1000px;
        margin: 40px auto;
        padding: 20px;
        background: var(--main-bg);
        color: var(--message-text);
    }
    .card {
        background: var(--sidebar-bg);
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 20px;
        border: 1px solid var(--border-color);
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }
    h1 { 
        color: var(--message-text); 
        margin-bottom: 30px;
        font-size: 28px;
        font-weight: 600;
    }
    h2 { 
        color: var(--message-text); 
        margin-top: 0; 
        font-size: 20px;
        margin-bottom: 15px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin: 10px 0;
        background: var(--input-bg);
        border-radius: 8px;
        overflow: hidden;
        border: 1px solid var(--border-color);
    }
    th, td {
        text-align: left;
        padding: 12px;
        border-bottom: 1px solid var(--border-color);
        color: var(--message-text);
    }
    th { 
        background: var(--hover-bg); 
        font-weight: 600;
        color: var(--message-text);
    }
    tr:hover {
        background: var(--hover-bg);
    }
    .status-ok { 
        color: var(--accent-color); 
        font-weight: bold; 
    }
    .status-error { 
        color: #ef4444; 
        font-weight: bold; 
    }
    .status-warning { 
        color: #f59e0b; 
        font-weight: bold; 
    }
    .action-button {
        display: inline-block;
        background: var(--accent-color);
        color: white;
        padding: 12px 24px;
        text-decoration: none;
        border-radius: 6px;
        margin-top: 10px;
        border: none;
        cursor: pointer;
        font-size: 14px;
        font-weight: 500;
        transition: background-color 0.2s;
    }
    .action-button:hover {
        background: var(--accent-hover);
    }
    .code {
        background: var(--input-bg);
        padding: 12px;
        border-radius: 6px;
        font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
        font-size: 13px;
        overflow-x: auto;
        border: 1px solid var(--border-color);
        color: var(--message-text);
    }
    ul {
        padding-left: 20px;
        color: var(--message-text);
    }
    li {
        margin-bottom: 8px;
    }
    p {
        color: var(--message-text);
        line-height: 1.5;
    }
    
    /* Additional styles for better integration */
    .card:last-child {
        margin-bottom: 0;
    }
    
    /* Style for secondary buttons */
    .action-button.secondary {
        background: #666;
    }
    .action-button.secondary:hover {
        background: #555;
    }
    
    /* Improve table responsiveness */
    @media (max-width: 768px) {
        body {
            padding: 15px;
            margin: 20px auto;
        }
        
        table {
            display: block;
            overflow-x: auto;
        }
        
        .action-button {
            display: block;
            width: 100%;
            text-align: center;
            margin: 10px 0;
        }
    }
</style>
</head>
<body>
    <h1>🔍 Database Diagnostic - <?= APP_NAME ?></h1>

    <?php
        echo '<div style="margin-top: 20px;">';
        echo '<a href="index.php" class="action-button secondary">← Return to Chat</a>';
        echo '<a href="settings.php" class="action-button secondary" style="margin-left: 10px;">← Return to Settings</a>';
        echo '<a href="admin_users.php" class="action-button" style="margin-left: 10px;">👥 User Management</a>';
        echo '<a href="admin_logs.php" class="action-button" style="margin-left: 10px;">📊 View Log</a>';
        echo '</div>';

    try {
        $pdo = new PDO("sqlite:" . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        echo '<div class="card">';
        echo '<h2>✓ Database connection</h2>';
        echo '<p class="status-ok">Successfully connected to the database: ' . DB_PATH . '</p>';
        echo '</div>';
        
        // Check tables
        echo '<div class="card">';
        echo '<h2>📋 Database Tables</h2>';
        
        $requiredTables = [
            'users' => 'User management',
            'chats' => 'Chat',
            'messages' => 'Messagges',
            'settings' => 'Settings',
            'password_resets' => 'Reset password (new)',
            'login_logs' => 'Log accessi (nuovo)',
            'two_factor_sessions' => '2FA Sessions (new)',
            'message_files' => 'Attached files'
        ];
        
        echo '<table>';
        echo '<tr><th>Table</th><th>Description</th><th>State</th></tr>';
        
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
        $existingTables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($requiredTables as $table => $description) {
            $exists = in_array($table, $existingTables);
            $status = $exists ? '<span class="status-ok">✓ Present</span>' : '<span class="status-error">✗ Missing</span>';
            echo "<tr><td><strong>$table</strong></td><td>$description</td><td>$status</td></tr>";
        }
        
        echo '</table>';
        
        $missingTables = array_diff(array_keys($requiredTables), $existingTables);
        if (!empty($missingTables)) {
            echo '<p class="status-warning">⚠️ Some tables are missing. Perform database migration.</p>';
            echo '<a href="migrate_database.php" class="action-button">Perform Database Migration</a>';
        } else {
            echo '<p class="status-ok">✓ All required tables are present</p>';
        }
        
        echo '</div>';
        
        // Check users table columns
        echo '<div class="card">';
        echo '<h2>👤 Users Table Structure</h2>';
        
        $requiredColumns = [
            'id' => 'INTEGER',
            'username' => 'TEXT',
            'password_hash' => 'TEXT',
            'email' => 'TEXT',
            'role' => 'TEXT',
            'is_active' => 'BOOLEAN',
            'two_factor_enabled' => 'BOOLEAN',
            'two_factor_secret' => 'TEXT',
            'created_at' => 'DATETIME',
            'updated_at' => 'DATETIME',
            'last_login' => 'DATETIME'
        ];
        
        $stmt = $pdo->query("PRAGMA table_info(users)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo '<table>';
        echo '<tr><th>Column</th><th>Type</th><th>State</th></tr>';
        
        $existingColumns = array_column($columns, 'name');
        
        foreach ($requiredColumns as $column => $type) {
            $exists = in_array($column, $existingColumns);
            $status = $exists ? '<span class="status-ok">✓ Present</span>' : '<span class="status-error">✗ Missing</span>';
            echo "<tr><td><strong>$column</strong></td><td>$type</td><td>$status</td></tr>";
        }
        
        echo '</table>';
        
        $missingColumns = array_diff(array_keys($requiredColumns), $existingColumns);
        if (!empty($missingColumns)) {
            echo '<p class="status-warning">⚠️ Some columns are missing. Migrate the database.</p>';
        } else {
            echo '<p class="status-ok">✓ All required columns are present</p>';
        }
        
        echo '</div>';
        
        // Verify users
        echo '<div class="card">';
        echo '<h2>👥 Users</h2>';
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM users");
        $totalUsers = $stmt->fetchColumn();
        
        echo "<p>Total users: <strong>$totalUsers</strong></p>";
        
        if ($totalUsers > 0) {
            try {
                $stmt = $pdo->query("SELECT username, role, is_active, two_factor_enabled FROM users LIMIT 5");
                $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo '<table>';
                echo '<tr><th>Username</th><th>Role</th><th>Active</th><th>2FA</th></tr>';
                
                foreach ($users as $user) {
                    $role = $user['role'] ?? 'user';
                    $active = ($user['is_active'] ?? 1) ? 'Sì' : 'No';
                    $twoFA = ($user['two_factor_enabled'] ?? 0) ? 'Enabled' : 'Disabled';
                    
                    echo "<tr>";
                    echo "<td><strong>{$user['username']}</strong></td>";
                    echo "<td>$role</td>";
                    echo "<td>$active</td>";
                    echo "<td>$twoFA</td>";
                    echo "</tr>";
                }
                
                echo '</table>';
                
                // Verify admin
                $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
                $adminCount = $stmt->fetchColumn();
                
                if ($adminCount == 0) {
                    echo '<p class="status-warning">⚠️ No administrators found! Migrate to assign the admin role.</p>';
                } else {
                    echo "<p class=\"status-ok\">✓ Found $adminCount administrators</p>";
                }
                
            } catch (PDOException $e) {
                echo '<p class="status-warning">⚠️ Unable to read user details: ' . $e->getMessage() . '</p>';
                echo '<p>There are probably some columns missing in the users table.</p>';
            }
        } else {
            echo '<p class="status-warning">⚠️ No users in the database. Run install.php</p>';
            echo '<a href="install.php" class="action-button">Run Installation</a>';
        }
        
        echo '</div>';
        
        // Verify log
        if (in_array('login_logs', $existingTables)) {
            echo '<div class="card">';
            echo '<h2>📊 Access Log</h2>';
            
            $stmt = $pdo->query("SELECT COUNT(*) FROM login_logs");
            $totalLogs = $stmt->fetchColumn();
            
            echo "<p>Recorded events: <strong>$totalLogs</strong></p>";
            
            if ($totalLogs > 0) {
                $stmt = $pdo->query("
                    SELECT status, COUNT(*) as count 
                    FROM login_logs 
                    GROUP BY status
                ");
                $stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo '<table>';
                echo '<tr><th>Type</th><th>Count</th></tr>';
                foreach ($stats as $stat) {
                    echo "<tr><td>{$stat['status']}</td><td>{$stat['count']}</td></tr>";
                }
                echo '</table>';
            }
            
            echo '</div>';
        }
        
        // Action summary
        echo '<div class="card">';
        echo '<h2>🔧 Available Shares</h2>';
        
        if (!empty($missingTables) || !empty($missingColumns)) {
            echo '<p class="status-warning"><strong>⚠️ Database not updated</strong></p>';
            echo '<p>Migrate to add new features:</p>';
            echo '<a href="migrate_database.php" class="action-button">📥 Run Database Migration</a>';
        } else {
            echo '<p class="status-ok"><strong>✓ Database updated</strong></p>';
            echo '<p>All features are available:</p>';
            echo '<ul>';
            echo '<li>✓ Advanced user management</li>';
            echo '<li>✓ Two-factor authentication (2FA)</li>';
            echo '<li>✓ Reset password via email</li>';
            echo '<li>✓ Access log</li>';
            echo '<li>✓ Administrator dashboard</li>';
            echo '</ul>';
        }
        
        echo '<div style="margin-top: 20px;">';
        echo '<a href="index.php" class="action-button secondary">← Return to Chat</a>';
        echo '<a href="settings.php" class="action-button secondary" style="margin-left: 10px;">← Return to Settings</a>';
        echo '<a href="admin_users.php" class="action-button" style="margin-left: 10px;">👥 User Management</a>';
        echo '<a href="admin_logs.php" class="action-button" style="margin-left: 10px;">📊 View Log</a>';
        echo '</div>';
        
        echo '</div>';
        
        // Info sistema
        echo '<div class="card">';
        echo '<h2>ℹ️ System Information</h2>';
        echo '<table>';
        echo '<tr><th>Property</th><th>Value</th></tr>';
        echo '<tr><td>PHP Version</td><td>' . PHP_VERSION . '</td></tr>';
        echo '<tr><td>Database Path</td><td>' . DB_PATH . '</td></tr>';
        echo '<tr><td>Database Size</td><td>' . (file_exists(DB_PATH) ? round(filesize(DB_PATH) / 1024, 2) . ' KB' : 'N/A') . '</td></tr>';
        echo '<tr><td>Uploads Dir</td><td>' . (is_dir(UPLOAD_DIR) ? '✓ Present' : '✗ Missing') . '</td></tr>';
        echo '<tr><td>Session Timeout</td><td>' . SESSION_TIMEOUT . ' seconds</td></tr>';
        echo '</table>';
        echo '</div>';
        
    } catch (PDOException $e) {
        echo '<div class="card">';
        echo '<h2 class="status-error">✗ Database Connection Error</h2>';
        echo '<p>Unable to connect to database:</p>';
        echo '<div class="code">' . htmlspecialchars($e->getMessage()) . '</div>';
        echo '<p>VVerify that the database file exists and is writable:</p>';
        echo '<div class="code">' . htmlspecialchars(DB_PATH) . '</div>';
        echo '</div>';
    }
    ?>

    <div style="text-align: center; margin-top: 40px; color: #999; font-size: 12px;">
        <p>Diagnostic script - <?= APP_NAME ?> v<?= APP_VERSION ?></p>
    </div>
</body>
</html>
