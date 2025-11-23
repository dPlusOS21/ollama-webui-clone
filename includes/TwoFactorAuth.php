<?php
/**
 * Two-Factor Authentication (TOTP) Class
 * Compatible with Google Authenticator, Authy, etc.
 */
class TwoFactorAuth {
    private $db;
    private $codeLength = 6;
    private $period = 30; // seconds
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    /**
     * Generate a random secret for 2FA
     */
    public function generateSecret($length = 32) {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; // Base32
        $secret = '';
        $max = strlen($chars) - 1;
        
        for ($i = 0; $i < $length; $i++) {
            $secret .= $chars[random_int(0, $max)];
        }
        
        return $secret;
    }
    
    /**
     * Enable 2FA for a user
     */
    public function enable($userId) {
        $secret = $this->generateSecret();
        
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            UPDATE users 
            SET two_factor_enabled = 1, 
                two_factor_secret = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        
        $success = $stmt->execute([$secret, $userId]);
        
        if ($success) {
            return $secret;
        }
        
        return false;
    }
    
    /**
     * Disable 2FA for a user
     */
    public function disable($userId) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            UPDATE users 
            SET two_factor_enabled = 0, 
                two_factor_secret = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        
        return $stmt->execute([$userId]);
    }
    
    /**
     * Check if a user has 2FA enabled
     */
    public function isEnabled($userId) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("SELECT two_factor_enabled, two_factor_secret FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $user && $user['two_factor_enabled'] == 1 && !empty($user['two_factor_secret']);
    }
    
    /**
     * Get secret for a user
     */
    public function getSecret($userId) {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("SELECT two_factor_secret FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result ? $result['two_factor_secret'] : null;
    }
    
    /**
     * Generate TOTP code
     */
    public function generateCode($secret, $timeSlice = null) {
        if ($timeSlice === null) {
            $timeSlice = floor(time() / $this->period);
        }
        
        $secretKey = $this->base32Decode($secret);
        
        // Pack time into binary string
        $time = chr(0).chr(0).chr(0).chr(0).pack('N*', $timeSlice);
        
        // Hash it with HMAC-SHA1
        $hash = hash_hmac('sha1', $time, $secretKey, true);
        
        // Use last nibble of result as index
        $offset = ord(substr($hash, -1)) & 0x0F;
        
        // Grab 4 bytes of the result
        $hashPart = substr($hash, $offset, 4);
        
        // Unpack binary value
        $value = unpack('N', $hashPart);
        $value = $value[1];
        
        // Only 32 bits
        $value = $value & 0x7FFFFFFF;
        
        $modulo = pow(10, $this->codeLength);
        
        return str_pad($value % $modulo, $this->codeLength, '0', STR_PAD_LEFT);
    }
    
    /**
     * Check TOTP code
     */
    public function verifyCode($secret, $code, $discrepancy = 1) {
        $currentTimeSlice = floor(time() / $this->period);
        
        // Check current time slice and +/- discrepancy
        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            $calculatedCode = $this->generateCode($secret, $currentTimeSlice + $i);
            
            if ($this->timingSafeEquals($calculatedCode, $code)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verify code for a user
     */
    public function verifyUserCode($userId, $code) {
        $secret = $this->getSecret($userId);
        
        if (!$secret) {
            return false;
        }
        
        return $this->verifyCode($secret, $code);
    }
    
    /**
     * Generate URL for QR code (Google Authenticator)
     */
    public function getQRCodeUrl($username, $secret, $issuer = null) {
        if ($issuer === null) {
            $issuer = APP_NAME;
        }
        
        $url = 'otpauth://totp/' . urlencode($issuer . ':' . $username);
        $url .= '?secret=' . $secret;
        $url .= '&issuer=' . urlencode($issuer);
        
        return $url;
    }
    
    /**
     * Generate QR code as a base64 image
     */
    public function getQRCodeImage($username, $secret, $issuer = null) {
        $url = $this->getQRCodeUrl($username, $secret, $issuer);
        
        // Use external API to generate QR codes
        $qrApiUrl = 'https://api.qrserver.com/v1/create-qr-code/';
        $qrApiUrl .= '?size=200x200&data=' . urlencode($url);
        
        return $qrApiUrl;
    }
    
    /**
     * Base32 decoding
     */
    private function base32Decode($secret) {
        if (empty($secret)) return '';
        
        $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $base32charsFlipped = array_flip(str_split($base32chars));
        
        $paddingCharCount = substr_count($secret, '=');
        $allowedValues = [6, 4, 3, 1, 0];
        
        if (!in_array($paddingCharCount, $allowedValues)) return false;
        
        for ($i = 0; $i < 4; $i++) {
            if ($paddingCharCount == $allowedValues[$i] &&
                substr($secret, -($allowedValues[$i])) != str_repeat('=', $allowedValues[$i])) {
                return false;
            }
        }
        
        $secret = str_replace('=', '', $secret);
        $secret = str_split($secret);
        $binaryString = '';
        
        for ($i = 0; $i < count($secret); $i = $i + 8) {
            $x = '';
            
            if (!in_array($secret[$i], $base32chars)) return false;
            
            for ($j = 0; $j < 8; $j++) {
                $x .= str_pad(base_convert(@$base32charsFlipped[@$secret[$i + $j]], 10, 2), 5, '0', STR_PAD_LEFT);
            }
            
            $eightBits = str_split($x, 8);
            
            for ($z = 0; $z < count($eightBits); $z++) {
                $binaryString .= (($y = chr(base_convert($eightBits[$z], 2, 10))) || ord($y) == 48) ? $y : '';
            }
        }
        
        return $binaryString;
    }
    
    /**
     * Timing-safe comparison
     */
    private function timingSafeEquals($safe, $user) {
        if (function_exists('hash_equals')) {
            return hash_equals($safe, $user);
        }
        
        $safeLen = strlen($safe);
        $userLen = strlen($user);
        
        if ($userLen != $safeLen) {
            return false;
        }
        
        $result = 0;
        
        for ($i = 0; $i < $userLen; $i++) {
            $result |= (ord($safe[$i]) ^ ord($user[$i]));
        }
        
        return $result === 0;
    }
}
?>
