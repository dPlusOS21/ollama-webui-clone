<?php
/**
 * Script di migrazione database completo
 * Esegui questo file una volta per aggiornare il database con tutte le nuove funzionalità
 */

require_once 'config.php';

echo "=== Migrazione Database Completa ===\n\n";

try {
    $pdo = new PDO("sqlite:" . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✓ Connessione al database riuscita\n";
    
    // Funzione per aggiungere colonna
    function addColumn($pdo, $table, $column, $definition) {
        try {
            $stmt = $pdo->query("PRAGMA table_info($table)");
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $exists = false;
            foreach ($columns as $col) {
                if ($col['name'] === $column) {
                    $exists = true;
                    break;
                }
            }
            
            if (!$exists) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
                echo "✓ Aggiunta colonna '$column' alla tabella '$table'\n";
                return true;
            } else {
                echo "- Colonna '$column' già esistente in '$table'\n";
                return false;
            }
        } catch (PDOException $e) {
            echo "✗ Errore aggiunta colonna '$column': " . $e->getMessage() . "\n";
            return false;
        }
    }
    
    // Funzione per creare tabella
    function createTable($pdo, $tableName, $createQuery) {
        try {
            $pdo->exec($createQuery);
            echo "✓ Tabella '$tableName' creata\n";
            return true;
        } catch (PDOException $e) {
            echo "- Tabella '$tableName' già esistente\n";
            return false;
        }
    }
    
    // Migrazioni tabella users
    echo "\n--- Aggiornamento tabella users ---\n";
    addColumn($pdo, 'users', 'email', 'TEXT UNIQUE');
    addColumn($pdo, 'users', 'role', 'TEXT DEFAULT "user"');
    addColumn($pdo, 'users', 'is_active', 'BOOLEAN DEFAULT 1');
    addColumn($pdo, 'users', 'two_factor_enabled', 'BOOLEAN DEFAULT 0');
    addColumn($pdo, 'users', 'two_factor_secret', 'TEXT');
    addColumn($pdo, 'users', 'updated_at', 'DATETIME DEFAULT CURRENT_TIMESTAMP');
    addColumn($pdo, 'users', 'last_login', 'DATETIME');
    
    // Crea nuove tabelle
    echo "\n--- Creazione nuove tabelle ---\n";
    
    createTable($pdo, 'password_resets', "
        CREATE TABLE IF NOT EXISTS password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token TEXT UNIQUE NOT NULL,
            expires_at DATETIME NOT NULL,
            used BOOLEAN DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users (id)
        )
    ");
    
    createTable($pdo, 'login_logs', "
        CREATE TABLE IF NOT EXISTS login_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            username TEXT,
            ip_address TEXT,
            user_agent TEXT,
            status TEXT,
            message TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users (id)
        )
    ");
    
    createTable($pdo, 'two_factor_sessions', "
        CREATE TABLE IF NOT EXISTS two_factor_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            session_token TEXT UNIQUE NOT NULL,
            expires_at DATETIME NOT NULL,
            verified BOOLEAN DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users (id)
        )
    ");
    
    createTable($pdo, 'message_files', "
        CREATE TABLE IF NOT EXISTS message_files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message_id INTEGER NOT NULL,
            file_name TEXT NOT NULL,
            file_path TEXT NOT NULL,
            file_type TEXT NOT NULL,
            file_size INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (message_id) REFERENCES messages (id)
        )
    ");
    
    // Crea indici
    echo "\n--- Creazione indici ---\n";
    try {
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_logs_user_id ON login_logs(user_id)");
        echo "✓ Indice idx_login_logs_user_id creato\n";
    } catch (Exception $e) {
        echo "- Indice idx_login_logs_user_id già esistente\n";
    }
    
    try {
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_logs_created_at ON login_logs(created_at)");
        echo "✓ Indice idx_login_logs_created_at creato\n";
    } catch (Exception $e) {
        echo "- Indice idx_login_logs_created_at già esistente\n";
    }
    
    try {
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_password_resets_token ON password_resets(token)");
        echo "✓ Indice idx_password_resets_token creato\n";
    } catch (Exception $e) {
        echo "- Indice idx_password_resets_token già esistente\n";
    }
    
    // Assegna ruolo admin al primo utente
    echo "\n--- Assegnazione ruolo admin ---\n";
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
    $adminCount = $stmt->fetchColumn();
    
    if ($adminCount == 0) {
        $pdo->exec("UPDATE users SET role = 'admin' WHERE id = (SELECT MIN(id) FROM users)");
        echo "✓ Ruolo admin assegnato al primo utente\n";
    } else {
        echo "- Esiste già almeno un admin\n";
    }
    
    // Aggiungi impostazioni mancanti
    echo "\n--- Aggiornamento impostazioni ---\n";
    $settings = [
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => 'Ollama WebUI',
        'require_email_verification' => '0',
        'max_login_attempts' => '5',
        'login_lockout_duration' => '900'
    ];
    
    foreach ($settings as $key => $value) {
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key_name, value) VALUES (?, ?)");
        $stmt->execute([$key, $value]);
        echo "✓ Impostazione '$key' aggiunta\n";
    }
    
    // Verifica struttura finale
    echo "\n--- Struttura tabella users ---\n";
    $stmt = $pdo->query("PRAGMA table_info(users)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($columns as $col) {
        echo "- {$col['name']}: {$col['type']}\n";
    }
    
    echo "\n--- Tabelle presenti ---\n";
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($tables as $table) {
        echo "- $table\n";
    }
    
    echo "\n✓✓✓ Migrazione completata con successo! ✓✓✓\n";
    echo "\nPuoi ora eliminare questo file migrate_database.php\n";
    echo "\nNuove funzionalità disponibili:\n";
    echo "- Reset password via email\n";
    echo "- Autenticazione a due fattori (2FA)\n";
    echo "- Gestione ruoli utente (admin/user)\n";
    echo "- Log degli accessi\n";
    echo "- Dashboard admin per gestione utenti\n";
    
} catch (PDOException $e) {
    echo "✗ ERRORE: " . $e->getMessage() . "\n";
    exit(1);
}
?>
