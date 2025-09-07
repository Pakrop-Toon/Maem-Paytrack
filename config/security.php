<?php
// Security configuration and helper functions
class SecurityHelper {
    
    public static function configureSession() {
        // Configure session settings BEFORE starting the session
        if (session_status() === PHP_SESSION_NONE) {
            // Set session configuration before starting
            ini_set('session.cookie_httponly', 1);
            ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
            ini_set('session.cookie_samesite', 'Strict');
            ini_set('session.use_strict_mode', 1);
            ini_set('session.gc_maxlifetime', $_ENV['SESSION_LIFETIME'] ?? 3600);
            
            // Now start the session
            session_start();
        }
        
        // Regenerate session ID periodically for security
        if (!isset($_SESSION['last_regeneration'])) {
            $_SESSION['last_regeneration'] = time();
        } elseif (time() - $_SESSION['last_regeneration'] > 300) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
    
    public static function generateCSRFToken() {
        // Ensure session is started
        if (session_status() === PHP_SESSION_NONE) {
            self::configureSession();
        }
        
        if (!isset($_SESSION['csrf_token']) || !isset($_SESSION['csrf_token_time']) 
            || time() - $_SESSION['csrf_token_time'] > ($_ENV['CSRF_TOKEN_EXPIRY'] ?? 1800)) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['csrf_token_time'] = time();
        }
        return $_SESSION['csrf_token'];
    }
    
    public static function validateCSRFToken($token) {
        // Ensure session is started
        if (session_status() === PHP_SESSION_NONE) {
            self::configureSession();
        }
        
        if (!isset($_SESSION['csrf_token']) || !isset($_SESSION['csrf_token_time'])) {
            return false;
        }
        
        if (time() - $_SESSION['csrf_token_time'] > ($_ENV['CSRF_TOKEN_EXPIRY'] ?? 1800)) {
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
    
    public static function sanitizeOutput($data) {
        if (is_array($data)) {
            return array_map([self::class, 'sanitizeOutput'], $data);
        }
        return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    }
    
    public static function validateInput($input, $type = 'string', $options = []) {
        switch ($type) {
            case 'email':
                return filter_var($input, FILTER_VALIDATE_EMAIL);
            case 'int':
                return filter_var($input, FILTER_VALIDATE_INT, $options);
            case 'float':
                return filter_var($input, FILTER_VALIDATE_FLOAT, $options);
            case 'url':
                return filter_var($input, FILTER_VALIDATE_URL);
            case 'string':
            default:
                return filter_var($input, FILTER_SANITIZE_STRING);
        }
    }
    
    public static function rateLimitCheck($identifier, $max_attempts = 5, $time_window = 300) {
        // Ensure session is started
        if (session_status() === PHP_SESSION_NONE) {
            self::configureSession();
        }
        
        $cache_key = 'rate_limit_' . $identifier;
        
        if (!isset($_SESSION[$cache_key])) {
            $_SESSION[$cache_key] = ['count' => 0, 'time' => time()];
        }
        
        $rate_data = $_SESSION[$cache_key];
        
        if (time() - $rate_data['time'] > $time_window) {
            $_SESSION[$cache_key] = ['count' => 1, 'time' => time()];
            return true;
        }
        
        if ($rate_data['count'] >= $max_attempts) {
            return false;
        }
        
        $_SESSION[$cache_key]['count']++;
        return true;
    }
    
    public static function setSecurityHeaders() {
        // Only set headers if they haven't been sent
        if (!headers_sent()) {
            header('X-XSS-Protection: 1; mode=block');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            
            // Remove server information
            header_remove('Server');
            header_remove('X-Powered-By');
            
            // Content Security Policy
            $csp = "default-src 'self'; " .
                   "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; " .
                   "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; " .
                   "img-src 'self' data: https:; " .
                   "font-src 'self' https://cdnjs.cloudflare.com; " .
                   "connect-src 'self'";
            header("Content-Security-Policy: $csp");
        }
    }
}

// Initialize security headers first (before any output)
SecurityHelper::setSecurityHeaders();