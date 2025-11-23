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

// Check if login_logs table exists
$pdo = $db->getConnection();
try {
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='login_logs'");
    $tableExists = $stmt->fetch();
    
    if (!$tableExists) {
        die('
            <div style="font-family: Arial; padding: 40px; max-width: 600px; margin: 0 auto;">
                <h1 style="color: #ef4444;">⚠️ Log Table Not Found</h1>
                <p>The log table does not yet exist in the database.</p>
                <p><strong>Solution:</strong> Run the file <code>migrate_database.php</code></p>
                <p><a href="migrate_database.php" style="display: inline-block; background: #10a37f; color: white; padding: 10px 20px; text-decoration: none; border-radius: 6px; margin-top: 20px;">Run Migration</a></p>
                <p><a href="index.php" style="color: #666; font-size: 14px;">← Return to Chat</a></p>
            </div>
        ');
    }
} catch (Exception $e) {
    die('Database check error: ' . $e->getMessage());
}

// Filter parameters
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 50;
$offset = ($page - 1) * $perPage;

$filterUsername = $_GET['username'] ?? '';
$filterStatus = $_GET['status'] ?? '';
$filterDays = isset($_GET['days']) ? intval($_GET['days']) : 7;

// Query base
$whereConditions = [];
$params = [];

if (!empty($filterUsername)) {
    $whereConditions[] = "username LIKE ?";
    $params[] = "%$filterUsername%";
}

if (!empty($filterStatus)) {
    $whereConditions[] = "status = ?";
    $params[] = $filterStatus;
}

if ($filterDays > 0) {
    $whereConditions[] = "created_at > datetime('now', '-' || ? || ' days')";
    $params[] = $filterDays;
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Only admin can see all logs
if (!$auth->isAdmin()) {
    $userId = $auth->getCurrentUserId();
    if (!empty($whereClause)) {
        $whereClause .= " AND user_id = ?";
    } else {
        $whereClause = "WHERE user_id = ?";
    }
    $params[] = $userId;
}

// Total count
$countQuery = "SELECT COUNT(*) FROM login_logs $whereClause";
$stmt = $pdo->prepare($countQuery);
$stmt->execute($params);
$totalLogs = $stmt->fetchColumn();
$totalPages = ceil($totalLogs / $perPage);

// Upload log
$query = "SELECT * FROM login_logs $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params[] = $perPage;
$params[] = $offset;

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistics
$stats = [
    'total' => 0,
    'success' => 0,
    'failed' => 0,
    'pending_2fa' => 0
];

$statsQuery = "SELECT status, COUNT(*) as count FROM login_logs $whereClause GROUP BY status";
$stmt = $pdo->prepare($statsQuery);
$stmt->execute(array_slice($params, 0, -2)); // Remove LIMIT and OFFSET
$statsResults = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($statsResults as $stat) {
    $stats['total'] += $stat['count'];
    if (isset($stats[$stat['status']])) {
        $stats[$stat['status']] = $stat['count'];
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Log - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        body {
            margin: 0;
            padding: 0;
            height: 100vh;
            overflow: hidden;
        }
        
        .logs-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
            height: 100vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .header-section {
            flex-shrink: 0;
            margin-bottom: 20px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
            flex-shrink: 0;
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
            margin: 10px 0;
        }
        
        .stat-value.success { color: var(--accent-color); }
        .stat-value.failed { color: #ef4444; }
        .stat-value.pending { color: #f59e0b; }
        
        .stat-label {
            color: #999;
            font-size: 14px;
        }
        
        .filters-container {
            background: var(--sidebar-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            flex-shrink: 0;
        }
        
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 5px;
            color: #ccc;
            font-size: 13px;
        }
        
        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 8px 12px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 6px;
            color: var(--message-text);
            font-size: 14px;
        }
        
        .logs-table-container {
            background: var(--sidebar-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            flex: 1;
            overflow-y: auto;
            overflow-x: auto;
            min-height: 0;
            display: flex;
            flex-direction: column;
        }
        
        .logs-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .logs-table th {
            text-align: left;
            padding: 12px;
            background: var(--sidebar-bg);
            color: #e5e7eb;
            font-weight: 600;
            font-size: 13px;
            border-bottom: 2px solid var(--border-color);
            white-space: nowrap;
            position: sticky;
            top: -20px;
            z-index: 10;
        }
        
        .logs-table td {
            padding: 12px;
            border-bottom: 1px solid var(--border-color);
            color: #ccc;
            font-size: 13px;
        }
        
        .logs-table tr:hover {
            background: rgba(255, 255, 255, 0.02);
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
        }
        
        .status-success {
            background: rgba(16, 163, 127, 0.2);
            color: var(--accent-color);
        }
        
        .status-failed {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }
        
        .status-pending {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 20px;
            padding-top: 20px;
            flex-shrink: 0;
        }
        
        .pagination a,
        .pagination span {
            padding: 8px 12px;
            background: var(--sidebar-bg);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            color: var(--message-text);
            text-decoration: none;
            font-size: 14px;
        }
        
        .pagination a:hover {
            background: var(--hover-bg);
        }
        
        .pagination .current {
            background: var(--accent-color);
            border-color: var(--accent-color);
            color: white;
        }
        
        .ip-address {
            font-family: monospace;
            font-size: 12px;
            color: #999;
        }
        
        .user-agent {
            font-size: 11px;
            color: #777;
            max-width: 250px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
    </style>
</head>
<body>
    <div class="logs-container">
        <div class="header-section">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
                <h1 style="color: var(--message-text); margin: 0;">
                    📊 Access Log
                    <?php if (!$auth->isAdmin()): ?>
                        <span style="font-size: 16px; color: #999;">(Your logins)</span>
                    <?php endif; ?>
                </h1>
                <div>
                    <?php if ($auth->isAdmin()): ?>
                        <a type="button" href="admin_users.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">User Management</a>
                    <?php endif; ?>
                <a type="button" href="settings.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Settings</a>
                <a type="button" href="index.php" class="btn-primary" style="flex: 1; text-align: center; padding: 12px;">Return to Chat</a>
                </div>
            </div>
            
            <!-- Statistiche -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Total Events</div>
                    <div class="stat-value"><?= $stats['total'] ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Login Successful</div>
                    <div class="stat-value success"><?= $stats['success'] ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Login Failures</div>
                    <div class="stat-value failed"><?= $stats['failed'] ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Waiting for 2FA</div>
                    <div class="stat-value pending"><?= $stats['pending_2fa'] ?></div>
                </div>
            </div>
            
            <!-- Filtri -->
            <div class="filters-container">
                <form method="GET" action="">
                    <div class="filters-grid">
                        <?php if ($auth->isAdmin()): ?>
                        <div class="filter-group">
                            <label>Username</label>
                            <input type="text" name="username" placeholder="Filter by username" value="<?= htmlspecialchars($filterUsername) ?>">
                        </div>
                        <?php endif; ?>
                        
                        <div class="filter-group">
                            <label>State</label>
                            <select name="status">
                                <option value="">Everyone</option>
                                <option value="success" <?= $filterStatus == 'success' ? 'selected' : '' ?>>Success</option>
                                <option value="failed" <?= $filterStatus == 'failed' ? 'selected' : '' ?>>Failed</option>
                                <option value="pending_2fa" <?= $filterStatus == 'pending_2fa' ? 'selected' : '' ?>>Pending 2FA</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Period</label>
                            <select name="days">
                                <option value="1" <?= $filterDays == 1 ? 'selected' : '' ?>>Last 24 hours</option>
                                <option value="7" <?= $filterDays == 7 ? 'selected' : '' ?>>Last 7 days</option>
                                <option value="30" <?= $filterDays == 30 ? 'selected' : '' ?>>Last 30 days</option>
                                <option value="90" <?= $filterDays == 90 ? 'selected' : '' ?>>Last 90 days</option>
                                <option value="0" <?= $filterDays == 0 ? 'selected' : '' ?>>Always</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <button type="submit" class="btn-primary" style="width: 100%;">Apply Filters</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Log table -->
        <div class="logs-table-container">
            <table class="logs-table">
                <thead>
                    <tr>
                        <th>Date/Time</th>
                        <?php if ($auth->isAdmin()): ?>
                            <th>Username</th>
                        <?php endif; ?>
                        <th>State</th>
                        <th>Message</th>
                        <th>IP Address</th>
                        <th>User Agent</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="<?= $auth->isAdmin() ? '6' : '5' ?>" style="text-align: center; padding: 40px; color: #666;">
                                No logs found with the selected filters
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td style="white-space: nowrap;">
                                    <?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?>
                                </td>
                                <?php if ($auth->isAdmin()): ?>
                                    <td>
                                        <strong><?= htmlspecialchars($log['username'] ?? 'N/A') ?></strong>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <span class="status-badge status-<?= htmlspecialchars($log['status']) ?>">
                                        <?php
                                        switch ($log['status']) {
                                            case 'success':
                                                echo '✓ Success';
                                                break;
                                            case 'failed':
                                                echo '✗ Failed';
                                                break;
                                            case 'pending_2fa':
                                                echo '⏳ Pending 2FA';
                                                break;
                                            default:
                                                echo htmlspecialchars($log['status']);
                                        }
                                        ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($log['message']) ?></td>
                                <td class="ip-address"><?= htmlspecialchars($log['ip_address']) ?></td>
                                <td>
                                    <div class="user-agent" title="<?= htmlspecialchars($log['user_agent']) ?>">
                                        <?= htmlspecialchars($log['user_agent']) ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>&username=<?= urlencode($filterUsername) ?>&status=<?= urlencode($filterStatus) ?>&days=<?= $filterDays ?>">
                            ← Previous
                        </a>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <?php if ($i == $page): ?>
                            <span class="current"><?= $i ?></span>
                        <?php else: ?>
                            <a href="?page=<?= $i ?>&username=<?= urlencode($filterUsername) ?>&status=<?= urlencode($filterStatus) ?>&days=<?= $filterDays ?>">
                                <?= $i ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1 ?>&username=<?= urlencode($filterUsername) ?>&status=<?= urlencode($filterStatus) ?>&days=<?= $filterDays ?>">
                            Next →
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
