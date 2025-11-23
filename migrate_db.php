<?php
/**
 * Script di migrazione database
 * Esegui questo file una volta per aggiornare il database
 */

require_once 'config.php';

echo "=== Migrazione Database ===\n\n";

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
    
    // Migrazioni
    echo "\n--- Aggiornamento tabella users ---\n";
    addColumn($pdo, 'users', 'email', 'TEXT UNIQUE');
    addColumn($pdo, 'users', 'updated_at', 'DATETIME DEFAULT CURRENT_TIMESTAMP');
    addColumn($pdo, 'users', 'last_login', 'DATETIME');
    
    // Verifica struttura finale
    echo "\n--- Struttura tabella users ---\n";
    $stmt = $pdo->query("PRAGMA table_info(users)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($columns as $col) {
        echo "- {$col['name']}: {$col['type']}\n";
    }
    
    echo "\n✓ Migrazione completata con successo!\n";
    echo "\nPuoi ora eliminare questo file migrate_database.php\n";
    
} catch (PDOException $e) {
    echo "✗ ERRORE: " . $e->getMessage() . "\n";
    exit(1);
}
?>
