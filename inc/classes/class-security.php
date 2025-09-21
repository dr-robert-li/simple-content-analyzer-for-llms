<?php
/**
 * Security Utilities Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Classes
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles security-related functionality for the plugin
 *
 * QA Test Plan:
 * - Unit Test: Verify all sanitization and validation methods
 * - Security Test: Test XSS prevention and CSRF protection
 * - Integration Test: Test security in different WordPress contexts
 * - Penetration Test: Attempt various security exploits
 */
class SCAFLLM_Security {

    /**
     * Initialize security measures
     *
     * QA Test: Verify all security hooks are properly registered
     */
    public static function init() {
        // Content Security Policy headers
        add_action('admin_init', array(__CLASS__, 'add_security_headers'));

        // Input validation filters
        add_filter('scafllm_sanitize_content', array(__CLASS__, 'sanitize_content_input'));
        add_filter('scafllm_validate_api_key', array(__CLASS__, 'validate_api_key'));

        // Rate limiting hooks
        add_action('wp_login_failed', array(__CLASS__, 'handle_failed_login'));
        add_action('wp_login', array(__CLASS__, 'handle_successful_login'));
    }

    /**
     * Add security headers for admin pages
     *
     * Security: Adds CSP and other security headers
     */
    public static function add_security_headers() {
        global $pagenow;

        // Only add headers on plugin admin pages
        if (!in_array($pagenow, array('options-general.php', 'post.php', 'post-new.php'))) {
            return;
        }

        // Content Security Policy
        $csp_policy = "default-src 'self'; " .
                     "script-src 'self' 'unsafe-inline' 'unsafe-eval' " .
                     "https://api.openai.com https://api.anthropic.com " .
                     "https://api.perplexity.ai https://generativelanguage.googleapis.com; " .
                     "connect-src 'self' " .
                     "https://api.openai.com https://api.anthropic.com " .
                     "https://api.perplexity.ai https://generativelanguage.googleapis.com; " .
                     "style-src 'self' 'unsafe-inline'; " .
                     "img-src 'self' data:; " .
                     "font-src 'self' data:;";

        header("Content-Security-Policy: " . $csp_policy);

        // Additional security headers
        header("X-Content-Type-Options: nosniff");
        header("X-Frame-Options: SAMEORIGIN");
        header("X-XSS-Protection: 1; mode=block");
        header("Referrer-Policy: strict-origin-when-cross-origin");
    }

    /**
     * Sanitize content input for LLM analysis
     *
     * @param string $content Raw content input
     * @return string Sanitized content
     *
     * Security: Removes potentially harmful content while preserving text
     */
    public static function sanitize_content_input($content) {
        if (!is_string($content)) {
            return '';
        }

        // Remove null bytes
        $content = str_replace("\0", '', $content);

        // Remove potentially harmful scripts and tags
        $content = wp_kses($content, array(
            'p' => array(),
            'br' => array(),
            'strong' => array(),
            'em' => array(),
            'b' => array(),
            'i' => array(),
            'u' => array(),
            'h1' => array(),
            'h2' => array(),
            'h3' => array(),
            'h4' => array(),
            'h5' => array(),
            'h6' => array(),
            'ul' => array(),
            'ol' => array(),
            'li' => array(),
            'blockquote' => array()
        ));

        // Remove excessive whitespace
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);

        // Limit content length for security
        $max_length = 50000; // 50KB limit
        if (strlen($content) > $max_length) {
            $content = substr($content, 0, $max_length);
        }

        return $content;
    }

    /**
     * Validate API key format
     *
     * @param string $api_key API key to validate
     * @return string|WP_Error Validated API key or error
     *
     * Security: Validates API key format without exposing it
     */
    public static function validate_api_key($api_key) {
        if (empty($api_key)) {
            return new WP_Error(
                'empty_api_key',
                __('API key cannot be empty', 'simple-content-analyzer-for-llms')
            );
        }

        // Remove any potential HTML/JS
        $api_key = wp_strip_all_tags($api_key);
        $api_key = trim($api_key);

        // Check length (most API keys are between 20-100 characters)
        if (strlen($api_key) < 10 || strlen($api_key) > 200) {
            return new WP_Error(
                'invalid_api_key_length',
                __('API key length is invalid', 'simple-content-analyzer-for-llms')
            );
        }

        // Check for suspicious characters
        if (!preg_match('/^[a-zA-Z0-9\-_\.\/\+]+$/', $api_key)) {
            return new WP_Error(
                'invalid_api_key_format',
                __('API key contains invalid characters', 'simple-content-analyzer-for-llms')
            );
        }

        return $api_key;
    }

    /**
     * Verify nonce and user capabilities
     *
     * @param string $nonce_action Nonce action name
     * @param string $capability Required capability
     * @return bool|WP_Error True if valid, error otherwise
     *
     * Security: Comprehensive permission checking
     */
    public static function verify_request_security($nonce_action, $capability = 'edit_posts') {
        // Check if user is logged in
        if (!is_user_logged_in()) {
            return new WP_Error(
                'user_not_logged_in',
                __('User not logged in', 'simple-content-analyzer-for-llms')
            );
        }

        // Verify nonce
        $nonce = $_REQUEST['nonce'] ?? $_REQUEST['_wpnonce'] ?? '';
        if (!wp_verify_nonce($nonce, $nonce_action)) {
            return new WP_Error(
                'invalid_nonce',
                __('Security verification failed', 'simple-content-analyzer-for-llms')
            );
        }

        // Check user capabilities
        if (!current_user_can($capability)) {
            return new WP_Error(
                'insufficient_permissions',
                __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            );
        }

        return true;
    }

    /**
     * Rate limit API requests per user
     *
     * @param int $user_id User ID
     * @param int $limit Request limit per window
     * @param int $window Time window in seconds
     * @return bool|WP_Error True if allowed, error if rate limited
     *
     * Security: Prevents API abuse and quota exhaustion
     */
    public static function check_rate_limit($user_id, $limit = 60, $window = 3600) {
        $cache_key = "scafllm_rate_limit_user_{$user_id}";
        $current_requests = get_transient($cache_key);

        if ($current_requests === false) {
            $current_requests = 0;
        }

        if ($current_requests >= $limit) {
            return new WP_Error(
                'rate_limit_exceeded',
                sprintf(
                    __('Rate limit exceeded. Maximum %d requests per hour allowed.', 'simple-content-analyzer-for-llms'),
                    $limit
                )
            );
        }

        // Increment counter
        set_transient($cache_key, $current_requests + 1, $window);

        return true;
    }

    /**
     * Sanitize and validate settings before saving
     *
     * @param array $settings Raw settings array
     * @return array Sanitized settings
     *
     * Security: Validates all setting types and values
     */
    public static function sanitize_settings($settings) {
        $sanitized = array();

        foreach ($settings as $key => $value) {
            switch ($key) {
                case 'provider':
                    $valid_providers = array('openai', 'anthropic', 'perplexity', 'gemini');
                    $sanitized[$key] = in_array($value, $valid_providers) ? $value : 'openai';
                    break;

                case 'enable_chat':
                case 'enable_abilities':
                    $sanitized[$key] = rest_sanitize_boolean($value);
                    break;

                case 'analysis_types':
                    if (is_array($value)) {
                        $valid_types = array('readability', 'indexability', 'improvements', 'cross_post');
                        $sanitized[$key] = array_intersect($value, $valid_types);
                    } else {
                        $sanitized[$key] = array('readability');
                    }
                    break;

                case 'rate_limit_requests':
                case 'rate_limit_window':
                case 'max_content_length':
                    $sanitized[$key] = max(1, absint($value));
                    break;

                default:
                    if (strpos($key, 'api_key') !== false) {
                        $validated = self::validate_api_key($value);
                        if (!is_wp_error($validated)) {
                            $sanitized[$key] = $validated;
                        }
                    } else {
                        $sanitized[$key] = sanitize_text_field($value);
                    }
                    break;
            }
        }

        return $sanitized;
    }

    /**
     * Encrypt sensitive data before storage
     *
     * @param string $data Data to encrypt
     * @param string $key Encryption key (optional)
     * @return string Encrypted data
     *
     * Security: Uses WordPress salts for encryption
     */
    public static function encrypt_data($data, $key = null) {
        if (empty($data)) {
            return '';
        }

        if ($key === null) {
            $key = wp_salt('AUTH_SALT');
        }

        $iv = substr(wp_salt('SECURE_AUTH_SALT'), 0, 16);
        $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);

        return base64_encode($encrypted);
    }

    /**
     * Decrypt sensitive data from storage
     *
     * @param string $encrypted_data Encrypted data
     * @param string $key Encryption key (optional)
     * @return string Decrypted data
     *
     * Security: Decryption only in memory, never logged
     */
    public static function decrypt_data($encrypted_data, $key = null) {
        if (empty($encrypted_data)) {
            return '';
        }

        if ($key === null) {
            $key = wp_salt('AUTH_SALT');
        }

        $iv = substr(wp_salt('SECURE_AUTH_SALT'), 0, 16);
        $data = base64_decode($encrypted_data);

        return openssl_decrypt($data, 'AES-256-CBC', $key, 0, $iv);
    }

    /**
     * Log security events
     *
     * @param string $event Event description
     * @param array $context Additional context
     * @param string $level Log level (info, warning, error)
     *
     * Security: Logs security events for monitoring
     */
    public static function log_security_event($event, $context = array(), $level = 'info') {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }

        $user_id = get_current_user_id();
        $ip_address = self::get_client_ip();

        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'event' => $event,
            'user_id' => $user_id,
            'ip_address' => $ip_address,
            'context' => $context,
            'level' => $level
        );

        error_log(sprintf(
            '[SCAFLLM Security %s] %s | User: %d | IP: %s | Context: %s',
            strtoupper($level),
            $event,
            $user_id,
            $ip_address,
            json_encode($context, JSON_UNESCAPED_SLASHES)
        ));
    }

    /**
     * Get client IP address safely
     *
     * @return string Client IP address
     *
     * Security: Handles various proxy configurations
     */
    public static function get_client_ip() {
        $ip_keys = array(
            'HTTP_CF_CONNECTING_IP',     // Cloudflare
            'HTTP_CLIENT_IP',            // Proxy
            'HTTP_X_FORWARDED_FOR',      // Load balancer/proxy
            'HTTP_X_FORWARDED',          // Proxy
            'HTTP_X_CLUSTER_CLIENT_IP',  // Cluster
            'HTTP_FORWARDED_FOR',        // Proxy
            'HTTP_FORWARDED',            // Proxy
            'REMOTE_ADDR'                // Standard
        );

        foreach ($ip_keys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = explode(',', $ip)[0];
                }
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Handle failed login attempts for rate limiting
     *
     * @param string $username Username that failed login
     *
     * Security: Track failed attempts for brute force protection
     */
    public static function handle_failed_login($username) {
        $ip = self::get_client_ip();
        $cache_key = "scafllm_failed_login_{$ip}";

        $attempts = get_transient($cache_key) ?: 0;
        $attempts++;

        set_transient($cache_key, $attempts, 3600); // 1 hour

        self::log_security_event('failed_login_attempt', array(
            'username' => $username,
            'ip' => $ip,
            'attempts' => $attempts
        ), 'warning');

        // Block after 5 failed attempts
        if ($attempts >= 5) {
            set_transient("scafllm_blocked_ip_{$ip}", true, 3600);
            self::log_security_event('ip_blocked_brute_force', array(
                'ip' => $ip,
                'attempts' => $attempts
            ), 'error');
        }
    }

    /**
     * Handle successful login
     *
     * @param string $user_login Username that logged in
     *
     * Security: Clear failed attempts on successful login
     */
    public static function handle_successful_login($user_login) {
        $ip = self::get_client_ip();
        delete_transient("scafllm_failed_login_{$ip}");
        delete_transient("scafllm_blocked_ip_{$ip}");
    }

    /**
     * Check if IP is blocked
     *
     * @param string $ip IP address to check
     * @return bool Whether IP is blocked
     */
    public static function is_ip_blocked($ip = null) {
        if ($ip === null) {
            $ip = self::get_client_ip();
        }

        return get_transient("scafllm_blocked_ip_{$ip}") === true;
    }

    /**
     * Validate file upload security
     *
     * @param array $file File array from $_FILES
     * @return bool|WP_Error True if valid, error otherwise
     *
     * Security: Comprehensive file upload validation
     */
    public static function validate_file_upload($file) {
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return new WP_Error(
                'upload_error',
                __('File upload failed', 'simple-content-analyzer-for-llms')
            );
        }

        // Check file size (limit to 1MB)
        if ($file['size'] > 1048576) {
            return new WP_Error(
                'file_too_large',
                __('File size exceeds limit', 'simple-content-analyzer-for-llms')
            );
        }

        // Check file type
        $allowed_types = array('text/plain', 'text/csv', 'application/json');
        if (!in_array($file['type'], $allowed_types)) {
            return new WP_Error(
                'invalid_file_type',
                __('Invalid file type', 'simple-content-analyzer-for-llms')
            );
        }

        // Check file extension
        $file_info = pathinfo($file['name']);
        $allowed_extensions = array('txt', 'csv', 'json');
        if (!isset($file_info['extension']) || !in_array(strtolower($file_info['extension']), $allowed_extensions)) {
            return new WP_Error(
                'invalid_file_extension',
                __('Invalid file extension', 'simple-content-analyzer-for-llms')
            );
        }

        return true;
    }

    /**
     * Generate secure random token
     *
     * @param int $length Token length
     * @return string Random token
     *
     * Security: Cryptographically secure random token generation
     */
    public static function generate_secure_token($length = 32) {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($length / 2));
        } elseif (function_exists('openssl_random_pseudo_bytes')) {
            return bin2hex(openssl_random_pseudo_bytes($length / 2));
        } else {
            // Fallback for older PHP versions
            return wp_generate_password($length, false);
        }
    }
}