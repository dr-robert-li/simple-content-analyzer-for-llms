<?php
/**
 * Base Provider Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Providers
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Abstract base class for all LLM providers
 *
 * QA Test Plan:
 * - Unit Test: Verify abstract methods are properly defined
 * - Integration Test: Test rate limiting and error handling
 * - Security Test: Ensure API keys are properly encrypted
 * - Performance Test: Test HTTP request timeout handling
 */
abstract class SCAFLLM_Provider_Base implements SCAFLLM_LLM_Provider_Interface {

    /**
     * Provider name
     * @var string
     */
    protected $provider_name;

    /**
     * API endpoint URL
     * @var string
     */
    protected $api_endpoint;

    /**
     * API key for authentication
     * @var string
     */
    protected $api_key;

    /**
     * Default model to use
     * @var string
     */
    protected $default_model;

    /**
     * Request timeout in seconds
     * @var int
     */
    protected $timeout = 30;

    /**
     * Rate limiting storage
     * @var array
     */
    protected $rate_limits = array();

    /**
     * Constructor
     *
     * @param string $api_key Encrypted API key
     */
    public function __construct($api_key = '') {
        $this->api_key = $this->decrypt_api_key($api_key);
        $this->init_provider();
    }

    /**
     * Initialize provider-specific settings
     *
     * @return void
     */
    abstract protected function init_provider();

    /**
     * Make HTTP request to LLM API
     *
     * @param string $endpoint API endpoint
     * @param array $data Request data
     * @param array $headers Additional headers
     * @return array|WP_Error Response data or error
     *
     * Security: Uses WordPress HTTP API with timeout and validation
     */
    protected function make_request($endpoint, $data = array(), $headers = array()) {
        // Check rate limiting
        $rate_limit_check = $this->check_rate_limit();
        if (is_wp_error($rate_limit_check)) {
            return $rate_limit_check;
        }

        // Prepare default headers
        $default_headers = array(
            'Content-Type' => 'application/json',
            'User-Agent' => 'WordPress/' . get_bloginfo('version') . ' SimpleContentAnalyzerForLLMs/' . SCAFLLM_VERSION,
        );

        $headers = array_merge($default_headers, $headers);

        // Prepare request arguments
        $args = array(
            'method' => 'POST',
            'headers' => $headers,
            'body' => wp_json_encode($data),
            'timeout' => $this->timeout,
            'sslverify' => true,
        );

        // Make request
        $response = wp_remote_request($endpoint, $args);

        // Handle WordPress HTTP errors
        if (is_wp_error($response)) {
            SCAFLLM_Security::log_security_event('api_request_failed', array(
                'provider' => $this->provider_name,
                'error' => $response->get_error_message()
            ), 'error');
            return $response;
        }

        // Get response body and code
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        // Log the request for rate limiting
        $this->log_request();

        // Handle HTTP error codes
        if ($response_code >= 400) {
            $error_message = $this->parse_error_response($response_body, $response_code);
            return new WP_Error(
                'api_error',
                $error_message,
                array('status' => $response_code)
            );
        }

        // Parse JSON response
        $parsed_response = json_decode($response_body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error(
                'json_parse_error',
                __('Invalid JSON response from API', 'simple-content-analyzer-for-llms')
            );
        }

        return $parsed_response;
    }

    /**
     * Parse error response from API
     *
     * @param string $response_body Response body
     * @param int $response_code HTTP response code
     * @return string Error message
     */
    protected function parse_error_response($response_body, $response_code) {
        $parsed = json_decode($response_body, true);

        if (isset($parsed['error']['message'])) {
            return $parsed['error']['message'];
        }

        if (isset($parsed['error'])) {
            return is_string($parsed['error']) ? $parsed['error'] : wp_json_encode($parsed['error']);
        }

        // Default error messages based on HTTP codes
        switch ($response_code) {
            case 401:
                return __('Invalid API key or authentication failed', 'simple-content-analyzer-for-llms');
            case 403:
                return __('Access forbidden - check your API permissions', 'simple-content-analyzer-for-llms');
            case 429:
                return __('Rate limit exceeded - please try again later', 'simple-content-analyzer-for-llms');
            case 500:
                return __('Server error - please try again later', 'simple-content-analyzer-for-llms');
            default:
                return sprintf(__('API request failed with status %d', 'simple-content-analyzer-for-llms'), $response_code);
        }
    }

    /**
     * Check rate limiting
     *
     * @return bool|WP_Error True if allowed, error if rate limited
     */
    protected function check_rate_limit() {
        $rate_limit_key = 'scafllm_rate_limit_' . $this->provider_name . '_' . get_current_user_id();
        $current_count = get_transient($rate_limit_key);

        if ($current_count === false) {
            $current_count = 0;
        }

        // Get rate limit settings
        $max_requests = get_option('scafllm_rate_limit_requests', 60);
        $time_window = get_option('scafllm_rate_limit_window', 3600);

        if ($current_count >= $max_requests) {
            return new WP_Error(
                'rate_limit_exceeded',
                sprintf(
                    __('Rate limit exceeded. Maximum %d requests per hour allowed.', 'simple-content-analyzer-for-llms'),
                    $max_requests
                )
            );
        }

        return true;
    }

    /**
     * Log API request for rate limiting
     *
     * @return void
     */
    protected function log_request() {
        $rate_limit_key = 'scafllm_rate_limit_' . $this->provider_name . '_' . get_current_user_id();
        $current_count = get_transient($rate_limit_key);

        if ($current_count === false) {
            $current_count = 0;
        }

        $time_window = get_option('scafllm_rate_limit_window', 3600);
        set_transient($rate_limit_key, $current_count + 1, $time_window);
    }

    /**
     * Get current rate limit status
     *
     * @return array Rate limit information
     */
    public function get_rate_limit_status() {
        $rate_limit_key = 'scafllm_rate_limit_' . $this->provider_name . '_' . get_current_user_id();
        $current_count = get_transient($rate_limit_key);
        $max_requests = get_option('scafllm_rate_limit_requests', 60);

        if ($current_count === false) {
            $current_count = 0;
        }

        return array(
            'remaining' => max(0, $max_requests - $current_count),
            'limit' => $max_requests,
            'used' => $current_count
        );
    }

    /**
     * Decrypt API key
     *
     * @param string $encrypted_key Encrypted API key
     * @return string Decrypted API key
     *
     * Security: Uses WordPress security functions for decryption
     */
    protected function decrypt_api_key($encrypted_key) {
        if (empty($encrypted_key)) {
            return '';
        }

        // If it's already decrypted (for compatibility)
        if (strpos($encrypted_key, '••••') === false && strlen($encrypted_key) > 10) {
            return $encrypted_key;
        }

        return SCAFLLM_Security::decrypt_data($encrypted_key);
    }

    /**
     * Test API connection
     *
     * @return bool|WP_Error True if connected, error otherwise
     */
    abstract public function test_connection();

    /**
     * Validate content length
     *
     * @param string $content Content to validate
     * @return bool|WP_Error True if valid, error otherwise
     */
    protected function validate_content_length($content) {
        $max_length = get_option('scafllm_max_content_length', 50000);

        if (strlen($content) > $max_length) {
            return new WP_Error(
                'content_too_long',
                sprintf(
                    __('Content exceeds maximum length of %d characters', 'simple-content-analyzer-for-llms'),
                    $max_length
                )
            );
        }

        if (empty(trim($content))) {
            return new WP_Error(
                'content_empty',
                __('Content cannot be empty', 'simple-content-analyzer-for-llms')
            );
        }

        return true;
    }

    /**
     * Sanitize content for API request
     *
     * @param string $content Raw content
     * @return string Sanitized content
     */
    protected function sanitize_content($content) {
        // Apply security filters
        $content = apply_filters('scafllm_sanitize_content', $content);

        // Remove excessive whitespace
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);

        return $content;
    }

    /**
     * Get provider name
     *
     * @return string Provider name
     */
    public function get_provider_name() {
        return $this->provider_name;
    }

    /**
     * Get default model
     *
     * @return string Default model name
     */
    public function get_default_model() {
        return $this->default_model;
    }

    /**
     * Check if provider is configured
     *
     * @return bool Whether provider has valid configuration
     */
    public function is_configured() {
        return !empty($this->api_key) && !empty($this->api_endpoint);
    }

    /**
     * Format analysis prompt based on type
     *
     * @param string $content Content to analyze
     * @param string $analysis_type Type of analysis
     * @return string Formatted prompt
     */
    protected function format_analysis_prompt($content, $analysis_type) {
        $prompts = array(
            'readability' => "Analyze the following content for readability and provide:\n1. A readability score out of 100\n2. Specific feedback on clarity, sentence structure, and vocabulary\n3. 3-5 actionable suggestions for improvement\n\nContent:\n%s",

            'indexability' => "Analyze the following content for LLM/AI search indexability and provide:\n1. Indexability factors with scores (1-10): content_quality, keyword_relevance, structure_clarity, information_density, context_completeness\n2. 3-5 specific recommendations for improving AI search visibility\n\nContent:\n%s",

            'improvements' => "Analyze the following content and provide improvement suggestions categorized by:\n1. Content Structure\n2. Clarity and Flow\n3. Engagement\n4. SEO Optimization\n5. Call-to-Action\n\nProvide 2-3 specific suggestions per category.\n\nContent:\n%s",

            'cross_post' => "Analyze the following content and provide platform-specific recommendations for:\n1. Twitter/X (280 characters with key message)\n2. LinkedIn (professional tone, 1-2 paragraphs)\n3. Facebook (engaging, casual tone)\n4. Instagram (visual-friendly description)\n\nContent:\n%s"
        );

        $prompt_template = isset($prompts[$analysis_type]) ? $prompts[$analysis_type] : $prompts['readability'];
        return sprintf($prompt_template, $content);
    }
}