<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/Auth.php';

$db = new Database();
$auth = new Auth($db);

// Verifica che ci sia una sessione 2FA attiva
if (!isset($_SESSION['2fa_required']) || !isset($_SESSION['2fa_user_id'])) {
    header('Location: login.php');
    exit;
}

// Verifica timeout (10 minuti)
if (!isset($_SESSION['2fa_timestamp']) || time() - $_SESSION['2fa_timestamp'] > 600) {
    session_destroy();
    session_start();
    header('Location: login.php?error=timeout');
    exit;
}

$error = '';
$username = $_SESSION['2fa_username'] ?? 'Utente';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = $_POST['code'] ?? '';
    
    try {
        if (empty($code)) {
            throw new Exception('Inserisci il codice di verifica');
        }
        
        if (!preg_match('/^[0-9]{6}$/', $code)) {
            throw new Exception('Il codice deve contenere 6 cifre');
        }
        
        if ($auth->verify2FA($code)) {
            // Redirect alla homepage
            header('Location: index.php');
            exit;
        } else {
            throw new Exception('Codice non valido. Riprova.');
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifica 2FA - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        .verification-code-input {
            text-align: center;
            font-size: 32px;
            letter-spacing: 10px;
            font-family: monospace;
            padding: 20px;
            background: var(--input-bg);
            border: 2px solid var(--input-border);
            border-radius: 8px;
            color: var(--message-text);
            width: 100%;
            max-width: 300px;
            margin: 20px auto;
            display: block;
        }
        
        .verification-code-input:focus {
            border-color: var(--accent-color);
            outline: none;
        }
        
        .timer {
            text-align: center;
            color: #999;
            font-size: 14px;
            margin-top: 15px;
        }
        
        .timer.warning {
            color: #f59e0b;
        }
        
        .help-text {
            text-align: center;
            color: #999;
            font-size: 13px;
            margin-top: 20px;
            line-height: 1.6;
        }
        
        .security-icon {
            text-align: center;
            font-size: 48px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form">
            <div class="security-icon">🔐</div>
            
            <h1>Verifica Identità</h1>
            
            <p style="text-align: center; color: #ccc; margin-bottom: 20px;">
                Ciao <strong><?= htmlspecialchars($username) ?></strong>
            </p>
            
            <?php if ($error): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <p style="text-align: center; color: #999; font-size: 14px; margin-bottom: 25px;">
                Inserisci il codice a 6 cifre dalla tua app di autenticazione
            </p>
            
            <form method="POST" id="verify2FAForm">
                <input 
                    type="text" 
                    id="code" 
                    name="code" 
                    class="verification-code-input"
                    maxlength="6" 
                    pattern="[0-9]{6}"
                    placeholder="000000"
                    required
                    autofocus
                    autocomplete="off"
                >
                
                <div class="timer" id="timer"></div>
                
                <button type="submit" class="btn-primary" style="width: 100%; margin-top: 20px;">
                    Verifica
                </button>
            </form>
            
            <div class="help-text">
                Non hai accesso all'app?<br>
                Contatta l'amministratore per assistenza.
            </div>
            
            <div style="text-align: center; margin-top: 25px;">
                <a href="api/auth.php?action=logout" style="color: var(--accent-color); font-size: 14px;">
                    ← Annulla e torna al login
                </a>
            </div>
        </div>
    </div>

    <script>
        // Timer countdown
        const startTime = <?= $_SESSION['2fa_timestamp'] ?? time() ?>;
        const timeLimit = 600; // 10 minuti
        
        function updateTimer() {
            const now = Math.floor(Date.now() / 1000);
            const elapsed = now - startTime;
            const remaining = timeLimit - elapsed;
            
            if (remaining <= 0) {
                window.location.href = 'login.php?error=timeout';
                return;
            }
            
            const minutes = Math.floor(remaining / 60);
            const seconds = remaining % 60;
            const timerElement = document.getElementById('timer');
            
            timerElement.textContent = `Tempo rimanente: ${minutes}:${seconds.toString().padStart(2, '0')}`;
            
            if (remaining < 60) {
                timerElement.classList.add('warning');
            }
        }
        
        // Aggiorna timer ogni secondo
        updateTimer();
        setInterval(updateTimer, 1000);
        
        // Auto-format e auto-submit
        const codeInput = document.getElementById('code');
        
        codeInput.addEventListener('input', function(e) {
            // Permetti solo numeri
            this.value = this.value.replace(/[^0-9]/g, '');
            
            // Auto-submit quando raggiunge 6 cifre
            if (this.value.length === 6) {
                setTimeout(() => {
                    document.getElementById('verify2FAForm').submit();
                }, 300);
            }
        });
        
        // Previeni paste di testo non numerico
        codeInput.addEventListener('paste', function(e) {
            e.preventDefault();
            const pastedText = (e.clipboardData || window.clipboardData).getData('text');
            const numbers = pastedText.replace(/[^0-9]/g, '').substring(0, 6);
            this.value = numbers;
            
            if (numbers.length === 6) {
                setTimeout(() => {
                    document.getElementById('verify2FAForm').submit();
                }, 300);
            }
        });
    </script>
</body>
</html>
