<?php
class Database {
    private $pdo;
    
    public function __construct() {
        try {
            $this->pdo = new PDO("sqlite:" . DB_PATH);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->createTables();
            $this->migrateDatabase();
        } catch (PDOException $e) {
            error_log("Database error: " . $e->getMessage());
            die("Database error. Check logs for details.");
        }
    }
    
    private function createTables() {
        $queries = [
            // User table with roles and 2FA
            "CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                email TEXT UNIQUE,
                role TEXT DEFAULT 'user',
                is_active BOOLEAN DEFAULT 1,
                two_factor_enabled BOOLEAN DEFAULT 0,
                two_factor_secret TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_login DATETIME
            )",
            
            // Password reset table
            "CREATE TABLE IF NOT EXISTS password_resets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token TEXT UNIQUE NOT NULL,
                expires_at DATETIME NOT NULL,
                used BOOLEAN DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users (id)
            )",
            
            // Access log table
            "CREATE TABLE IF NOT EXISTS login_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                username TEXT,
                ip_address TEXT,
                user_agent TEXT,
                status TEXT,
                message TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users (id)
            )",
            
            // 2FA Session Table
            "CREATE TABLE IF NOT EXISTS two_factor_sessions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                session_token TEXT UNIQUE NOT NULL,
                expires_at DATETIME NOT NULL,
                verified BOOLEAN DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users (id)
            )",
            
            "CREATE TABLE IF NOT EXISTS chats (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                model TEXT NOT NULL,
                is_cloud BOOLEAN DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users (id)
            )",
            
            "CREATE TABLE IF NOT EXISTS messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                chat_id INTEGER NOT NULL,
                role TEXT NOT NULL,
                content TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (chat_id) REFERENCES chats (id)
            )",
            
            "CREATE TABLE IF NOT EXISTS message_files (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message_id INTEGER NOT NULL,
                file_name TEXT NOT NULL,
                file_path TEXT NOT NULL,
                file_type TEXT NOT NULL,
                file_size INTEGER,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (message_id) REFERENCES messages (id)
            )",
            
            "CREATE TABLE IF NOT EXISTS settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                key_name TEXT UNIQUE NOT NULL,
                value TEXT,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )",
            
            "CREATE TABLE IF NOT EXISTS cloud_models_cache (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                model_name TEXT UNIQUE NOT NULL,
                model_details TEXT,
                last_updated DATETIME DEFAULT CURRENT_TIMESTAMP
            )",
            
            // Performance indices
            "CREATE INDEX IF NOT EXISTS idx_login_logs_user_id ON login_logs(user_id)",
            "CREATE INDEX IF NOT EXISTS idx_login_logs_created_at ON login_logs(created_at)",
            "CREATE INDEX IF NOT EXISTS idx_password_resets_token ON password_resets(token)",
            "CREATE INDEX IF NOT EXISTS idx_password_resets_expires ON password_resets(expires_at)",
            "CREATE INDEX IF NOT EXISTS idx_2fa_sessions_token ON two_factor_sessions(session_token)"
        ];
        
        foreach ($queries as $query) {
            try {
                $this->pdo->exec($query);
            } catch (PDOException $e) {
                error_log("Error creating table: " . $e->getMessage());
            }
        }
        
        $this->initializeSettings();
    }
    
    private function migrateDatabase() {
        try {
            // Add columns to the users table
            $this->addColumnIfNotExists('users', 'email', 'TEXT UNIQUE');
            $this->addColumnIfNotExists('users', 'role', 'TEXT DEFAULT "user"');
            $this->addColumnIfNotExists('users', 'is_active', 'BOOLEAN DEFAULT 1');
            $this->addColumnIfNotExists('users', 'two_factor_enabled', 'BOOLEAN DEFAULT 0');
            $this->addColumnIfNotExists('users', 'two_factor_secret', 'TEXT');
            $this->addColumnIfNotExists('users', 'updated_at', 'DATETIME DEFAULT CURRENT_TIMESTAMP');
            $this->addColumnIfNotExists('users', 'last_login', 'DATETIME');
            
            // Assign admin role to the first user if it doesn't exist
            $this->assignAdminRole();
            
            error_log("Database migration completed successfully");
            
        } catch (Exception $e) {
            error_log("Database migration error: " . $e->getMessage());
        }
    }
    
    private function assignAdminRole() {
        try {
            // Check if there is at least one admin
            $stmt = $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
            $adminCount = $stmt->fetchColumn();
            
            if ($adminCount == 0) {
                // Assign admin role to the first user
                $this->pdo->exec("UPDATE users SET role = 'admin' WHERE id = (SELECT MIN(id) FROM users)");
                error_log("Assigned admin role to first user");
            }
        } catch (Exception $e) {
            error_log("Error assigning admin role: " . $e->getMessage());
        }
    }
    
    private function addColumnIfNotExists($table, $column, $definition) {
        try {
            $stmt = $this->pdo->query("PRAGMA table_info($table)");
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $columnExists = false;
            foreach ($columns as $col) {
                if ($col['name'] === $column) {
                    $columnExists = true;
                    break;
                }
            }
            
            if (!$columnExists) {
                $this->pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
                error_log("Added column $column to table $table");
                return true;
            }
            
            return false;
        } catch (Exception $e) {
            error_log("Error adding column $column to $table: " . $e->getMessage());
            return false;
        }
    }
    
    private function initializeSettings() {
        $defaultSettings = [
            ['ollama_api_key', ''],
            ['cloud_enabled', '1'],
            ['cache_ttl', '3600'],
            ['allow_registration', '1'],
            ['smtp_host', ''],
            ['smtp_port', '587'],
            ['smtp_username', ''],
            ['smtp_password', ''],
            ['smtp_from_email', ''],
            ['smtp_from_name', 'Ollama WebUI'],
            ['require_email_verification', '0'],
            ['max_login_attempts', '5'],
            ['login_lockout_duration', '900']
        ];
        
        foreach ($defaultSettings as $setting) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT OR IGNORE INTO settings (key_name, value) 
                    VALUES (?, ?)
                ");
                $stmt->execute($setting);
            } catch (PDOException $e) {
                error_log("Error initializing setting: " . $e->getMessage());
            }
        }
    }
    
    public function getConnection() {
        return $this->pdo;
    }
    
    public function getSetting($key) {
        try {
            $stmt = $this->pdo->prepare("SELECT value FROM settings WHERE key_name = ?");
            $stmt->execute([$key]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result['value'] : null;
        } catch (PDOException $e) {
            error_log("Error getting setting $key: " . $e->getMessage());
            return null;
        }
    }
    
    public function setSetting($key, $value) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT OR REPLACE INTO settings (key_name, value, updated_at) 
                VALUES (?, ?, CURRENT_TIMESTAMP)
            ");
            return $stmt->execute([$key, $value]);
        } catch (PDOException $e) {
            error_log("Error setting $key: " . $e->getMessage());
            return false;
        }
    }
}
?>
