<?php
class EmailManager {
    private $db;
    private $smtpHost;
    private $smtpPort;
    private $smtpUsername;
    private $smtpPassword;
    private $fromEmail;
    private $fromName;
    
    public function __construct($database) {
        $this->db = $database;
        $this->loadConfig();
    }
    
    private function loadConfig() {
        $this->smtpHost = $this->db->getSetting('smtp_host');
        $this->smtpPort = $this->db->getSetting('smtp_port') ?: 587;
        $this->smtpUsername = $this->db->getSetting('smtp_username');
        $this->smtpPassword = $this->db->getSetting('smtp_password');
        $this->fromEmail = $this->db->getSetting('smtp_from_email');
        $this->fromName = $this->db->getSetting('smtp_from_name') ?: 'Ollama WebUI';
    }
    
    public function isConfigured() {
        return !empty($this->smtpHost) && 
               !empty($this->smtpUsername) && 
               !empty($this->smtpPassword) && 
               !empty($this->fromEmail);
    }
    
    /**
     * Send generic email
     */
    public function sendEmail($to, $subject, $htmlBody, $textBody = null) {
        if (!$this->isConfigured()) {
            error_log("Email not configured");
            return false;
        }
        
        if ($textBody === null) {
            $textBody = strip_tags($htmlBody);
        }
        
        // Headers
        $headers = [
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "From: {$this->fromName} <{$this->fromEmail}>",
            "Reply-To: {$this->fromEmail}",
            "X-Mailer: PHP/" . phpversion()
        ];
        
        // Try sending with PHP mail()
        $success = mail($to, $subject, $htmlBody, implode("\r\n", $headers));
        
        if (!$success) {
            error_log("Failed to send email to: $to");
        }
        
        return $success;
    }
    
    /**
     * Send password reset email
     */
    public function sendPasswordResetEmail($email, $username, $resetToken) {
        $resetLink = $this->getBaseUrl() . "/reset_password.php?token=" . urlencode($resetToken);
        
        $subject = "Reset Password - " . APP_NAME;
        
        $htmlBody = $this->getEmailTemplate([
            'title' => 'Reset Password',
            'username' => $username,
            'content' => "
                <p>HI <strong>{$username}</strong>,</p>
                <p>You've requested a password reset. Click the button below to proceed:</p>
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$resetLink}' style='background-color: #10a37f; color: white; padding: 12px 30px; text-decoration: none; border-radius: 6px; display: inline-block;'>
                        Reset Password
                    </a>
                </div>
                <p>Or copy this link into your browser:</p>
                <p style='word-break: break-all; color: #666; font-size: 12px;'>{$resetLink}</p>
                <p style='color: #999; font-size: 12px; margin-top: 30px;'>
                    This link will expire in 1 hour.<br>
                    If you have not requested a reset, please ignore this email..
                </p>
            "
        ]);
        
        return $this->sendEmail($email, $subject, $htmlBody);
    }
    
    /**
     * Send 2FA code
     */
    public function send2FACode($email, $username, $code) {
        $subject = "2FA Verification Code - " . APP_NAME;
        
        $htmlBody = $this->getEmailTemplate([
            'title' => 'Verification Code',
            'username' => $username,
            'content' => "
                <p>Hi <strong>{$username}</strong>,</p>
                <p>Your two-factor authentication verification code is:</p>
                <div style='text-align: center; margin: 30px 0;'>
                    <div style='background-color: #f3f4f6; padding: 20px; border-radius: 8px; display: inline-block;'>
                        <span style='font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #1a1a1a;'>{$code}</span>
                    </div>
                </div>
                <p style='color: #999; font-size: 12px; margin-top: 30px;'>
                    This code will expire in 10 minutes.<br>
                    If you haven't attempted to log in, please change your password immediately.
                </p>
            "
        ]);
        
        return $this->sendEmail($email, $subject, $htmlBody);
    }
    
    /**
     * Send new login notification
     */
    public function sendLoginNotification($email, $username, $ipAddress, $userAgent) {
        $subject = "New Access Detected - " . APP_NAME;
        $loginTime = date('d/m/Y H:i:s');
        
        $htmlBody = $this->getEmailTemplate([
            'title' => 'New Access',
            'username' => $username,
            'content' => "
                <p>Hi <strong>{$username}</strong>,</p>
                <p>We have detected a new login to your account.:</p>
                <div style='background-color: #f3f4f6; padding: 15px; border-radius: 8px; margin: 20px 0;'>
                    <p style='margin: 5px 0;'><strong>Data/Ora:</strong> {$loginTime}</p>
                    <p style='margin: 5px 0;'><strong>IP Address:</strong> {$ipAddress}</p>
                    <p style='margin: 5px 0;'><strong>Browser:</strong> {$userAgent}</p>
                </div>
                <p style='color: #999; font-size: 12px; margin-top: 30px;'>
                    If you do not recognize this login, change your password immediately.
                </p>
            "
        ]);
        
        return $this->sendEmail($email, $subject, $htmlBody);
    }
    
    /**
     * HTML email templates
     */
    private function getEmailTemplate($data) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        </head>
        <body style='margin: 0; padding: 0; background-color: #f5f5f5; font-family: Arial, sans-serif;'>
            <table width='100%' cellpadding='0' cellspacing='0' style='background-color: #f5f5f5; padding: 20px;'>
                <tr>
                    <td align='center'>
                        <table width='600' cellpadding='0' cellspacing='0' style='background-color: #ffffff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);'>
                            <!-- Header -->
                            <tr>
                                <td style='background: linear-gradient(135deg, #10a37f 0%, #0d906f 100%); padding: 30px; text-align: center; border-radius: 8px 8px 0 0;'>
                                    <h1 style='color: #ffffff; margin: 0; font-size: 24px;'>" . APP_NAME . "</h1>
                                </td>
                            </tr>
                            
                            <!-- Body -->
                            <tr>
                                <td style='padding: 40px 30px;'>
                                    <h2 style='color: #1a1a1a; margin-top: 0;'>{$data['title']}</h2>
                                    {$data['content']}
                                </td>
                            </tr>
                            
                            <!-- Footer -->
                            <tr>
                                <td style='background-color: #f8f9fa; padding: 20px; text-align: center; border-radius: 0 0 8px 8px;'>
                                    <p style='color: #666; font-size: 12px; margin: 0;'>
                                        © " . date('Y') . " " . APP_NAME . ". All rights reserved.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        ";
    }
    
    /**
     * Get base site URL
     */
    private function getBaseUrl() {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $script = dirname($_SERVER['SCRIPT_NAME']);
        return $protocol . '://' . $host . $script;
    }
}
?>
