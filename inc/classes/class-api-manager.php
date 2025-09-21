<?php
/**
 * API Manager Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Classes
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manages LLM provider instances and API requests
 *
 * QA Test Plan:
 * - Unit Test: Verify provider instantiation and selection
 * - Integration Test: Test API request routing to correct provider
 * - Security Test: Confirm rate limiting and input validation
 * - Functional Test: Test all analysis types with different providers
 */
class SCAFLLM_API_Manager {

    /**
     * Settings instance
     * @var SCAFLLM_Settings
     */
    private $settings;

    /**
     * Provider instances cache
     * @var array
     */
    private $providers = array();

    /**
     * Rate limiting cache
     * @var array
     */
    private $rate_limits = array();

    /**
     * Constructor
     *
     * @param SCAFLLM_Settings $settings Settings instance
     */
    public function __construct($settings) {
        $this->settings = $settings;
        $this->init_rate_limiting();
    }

    /**
     * Initialize rate limiting system
     *
     * QA Test: Verify rate limits are enforced correctly
     */
    private function init_rate_limiting() {
        // Clean up old rate limit entries
        add_action('wp_scheduled_delete', array($this, 'cleanup_rate_limits'));

        // Schedule cleanup if not already scheduled
        if (!wp_next_scheduled('wp_scheduled_delete')) {
            wp_schedule_event(time(), 'hourly', 'wp_scheduled_delete');
        }
    }

    /**
     * Get provider instance
     *
     * @param string $provider_name Provider name (optional, uses setting default)
     * @return object|WP_Error Provider instance or error
     *
     * Security: Only instantiate known, configured providers
     */
    public function get_provider($provider_name = null) {
        if ($provider_name === null) {
            $provider_name = $this->settings->get_option('provider', 'openai');
        }

        // Return cached instance if available
        if (isset($this->providers[$provider_name])) {
            return $this->providers[$provider_name];
        }

        // Validate provider
        $available_providers = $this->settings->get_providers();
        if (!array_key_exists($provider_name, $available_providers)) {
            return new WP_Error(
                'invalid_provider',
                sprintf(__('Invalid provider: %s', 'simple-content-analyzer-for-llms'), $provider_name)
            );
        }

        // Get provider credentials
        $credentials = $this->get_provider_credentials($provider_name);
        if (is_wp_error($credentials)) {
            return $credentials;
        }

        // Instantiate provider
        $provider_instance = $this->instantiate_provider($provider_name, $credentials);
        if (is_wp_error($provider_instance)) {
            return $provider_instance;
        }

        // Cache the instance
        $this->providers[$provider_name] = $provider_instance;

        return $provider_instance;
    }

    /**
     * Get provider credentials
     *
     * @param string $provider_name Provider name
     * @return array|WP_Error Credentials or error
     *
     * Security: Validates credentials exist before returning
     */
    private function get_provider_credentials($provider_name) {
        $api_key = $this->settings->get_option($provider_name . '_api_key');

        if (empty($api_key)) {
            return new WP_Error(
                'missing_credentials',
                sprintf(__('No API key configured for %s', 'simple-content-analyzer-for-llms'), $provider_name)
            );
        }

        return array('api_key' => $api_key);
    }

    /**
     * Instantiate provider class
     *
     * @param string $provider_name Provider name
     * @param array $credentials Provider credentials
     * @return object|WP_Error Provider instance or error
     *
     * QA Test: Verify all provider classes load correctly
     */
    private function instantiate_provider($provider_name, $credentials) {
        $class_map = array(
            'openai' => 'SCAFLLM\\Providers\\OpenAI_Provider',
            'anthropic' => 'SCAFLLM\\Providers\\Anthropic_Provider',
            'perplexity' => 'SCAFLLM\\Providers\\Perplexity_Provider',
            'gemini' => 'SCAFLLM\\Providers\\Gemini_Provider',
        );

        if (!isset($class_map[$provider_name])) {
            return new WP_Error(
                'provider_not_found',
                sprintf(__('Provider class not found for: %s', 'simple-content-analyzer-for-llms'), $provider_name)
            );
        }

        $class_name = $class_map[$provider_name];

        if (!class_exists($class_name)) {
            return new WP_Error(
                'provider_class_missing',
                sprintf(__('Provider class not loaded: %s', 'simple-content-analyzer-for-llms'), $class_name)
            );
        }

        try {
            $provider = new $class_name();
            $provider->set_credentials($credentials);

            // Validate configuration
            if (!$provider->validate_configuration()) {
                return new WP_Error(
                    'invalid_configuration',
                    sprintf(__('Invalid configuration for provider: %s', 'simple-content-analyzer-for-llms'), $provider_name)
                );
            }

            return $provider;
        } catch (Exception $e) {
            return new WP_Error(
                'provider_instantiation_error',
                sprintf(__('Failed to create provider instance: %s', 'simple-content-analyzer-for-llms'), $e->getMessage())
            );
        }
    }

    /**
     * Handle analysis request from REST API
     *
     * @param WP_REST_Request $request REST request object
     * @return WP_REST_Response|WP_Error Analysis response or error
     *
     * Security: Validates all inputs and enforces rate limits
     */
    public function handle_analysis_request($request) {
        // Check rate limits
        $rate_limit_check = $this->check_rate_limit();
        if (is_wp_error($rate_limit_check)) {
            return rest_ensure_response($rate_limit_check);
        }

        // Get and validate parameters
        $content = $request->get_param('content');
        $analysis_type = $request->get_param('analysis_type') ?: 'readability';

        if (empty($content)) {
            return new WP_Error(
                'missing_content',
                __('Content is required for analysis', 'simple-content-analyzer-for-llms'),
                array('status' => 400)
            );
        }

        // Validate analysis type
        $enabled_types = $this->settings->get_option('analysis_types', array('readability', 'indexability', 'improvements', 'cross_post'));
        if (!in_array($analysis_type, $enabled_types)) {
            return new WP_Error(
                'invalid_analysis_type',
                __('Invalid or disabled analysis type', 'simple-content-analyzer-for-llms'),
                array('status' => 400)
            );
        }

        // Check content length
        $max_length = $this->settings->get_option('max_content_length', 10000);
        if (strlen($content) > $max_length) {
            return new WP_Error(
                'content_too_long',
                sprintf(__('Content exceeds maximum length of %d characters', 'simple-content-analyzer-for-llms'), $max_length),
                array('status' => 400)
            );
        }

        // Get provider and perform analysis
        $provider = $this->get_provider();
        if (is_wp_error($provider)) {
            return rest_ensure_response($provider);
        }

        // Record rate limit usage
        $this->record_rate_limit_usage();

        // Perform analysis based on type
        $result = $this->perform_analysis($provider, $analysis_type, $content);

        if (is_wp_error($result)) {
            return rest_ensure_response($result);
        }

        // Store analysis history
        $this->store_analysis_history($analysis_type, $content, $result);

        return rest_ensure_response($result);
    }

    /**
     * Perform analysis using provider
     *
     * @param object $provider Provider instance
     * @param string $analysis_type Type of analysis
     * @param string $content Content to analyze
     * @return array|WP_Error Analysis result or error
     *
     * QA Test: Test all analysis types with all providers
     */
    private function perform_analysis($provider, $analysis_type, $content) {
        try {
            switch ($analysis_type) {
                case 'readability':
                    return $provider->analyze_readability($content);

                case 'indexability':
                    return $provider->analyze_indexability($content);

                case 'improvements':
                    return $provider->get_improvements($content);

                case 'cross_post':
                    return $provider->get_cross_post_recommendations($content);

                default:
                    return new WP_Error(
                        'unsupported_analysis',
                        __('Unsupported analysis type', 'simple-content-analyzer-for-llms')
                    );
            }
        } catch (Exception $e) {
            return new WP_Error(
                'analysis_error',
                sprintf(__('Analysis failed: %s', 'simple-content-analyzer-for-llms'), $e->getMessage())
            );
        }
    }

    /**
     * Check rate limits for current user
     *
     * @return bool|WP_Error True if allowed, error if rate limited
     *
     * Security: Prevents API quota abuse
     */
    private function check_rate_limit() {
        $user_id = get_current_user_id();
        $rate_limit = $this->settings->get_option('rate_limit_requests', 60);
        $window = $this->settings->get_option('rate_limit_window', 3600);

        $cache_key = 'scafllm_rate_limit_' . $user_id;
        $current_requests = get_transient($cache_key);

        if ($current_requests === false) {
            $current_requests = 0;
        }

        if ($current_requests >= $rate_limit) {
            return new WP_Error(
                'rate_limit_exceeded',
                sprintf(__('Rate limit exceeded. Maximum %d requests per hour allowed.', 'simple-content-analyzer-for-llms'), $rate_limit),
                array('status' => 429)
            );
        }

        return true;
    }

    /**
     * Record rate limit usage
     *
     * QA Test: Verify rate limit counters increment correctly
     */
    private function record_rate_limit_usage() {
        $user_id = get_current_user_id();
        $window = $this->settings->get_option('rate_limit_window', 3600);
        $cache_key = 'scafllm_rate_limit_' . $user_id;

        $current_requests = get_transient($cache_key);
        if ($current_requests === false) {
            $current_requests = 0;
        }

        $current_requests++;
        set_transient($cache_key, $current_requests, $window);
    }

    /**
     * Store analysis history in database
     *
     * @param string $analysis_type Analysis type
     * @param string $content Original content
     * @param array $result Analysis result
     *
     * QA Test: Verify history is stored correctly
     * Security: Sanitize all data before storage
     */
    private function store_analysis_history($analysis_type, $content, $result) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'scafllm_analysis_history';
        $user_id = get_current_user_id();
        $provider = $this->settings->get_option('provider', 'openai');

        // Truncate content for storage
        $stored_content = substr($content, 0, 1000);

        $wpdb->insert(
            $table_name,
            array(
                'post_id' => get_the_ID() ?: 0,
                'user_id' => $user_id,
                'provider' => $provider,
                'analysis_type' => $analysis_type,
                'request' => wp_json_encode(array('content' => $stored_content)),
                'response' => wp_json_encode($result),
                'created_at' => current_time('mysql'),
            ),
            array('%d', '%d', '%s', '%s', '%s', '%s', '%s')
        );
    }

    /**
     * Get analysis history for current user
     *
     * @param int $limit Number of records to retrieve
     * @return array Analysis history
     *
     * Security: Only return current user's history
     */
    public function get_analysis_history($limit = 10) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'scafllm_analysis_history';
        $user_id = get_current_user_id();

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table_name} WHERE user_id = %d ORDER BY created_at DESC LIMIT %d",
                $user_id,
                $limit
            ),
            ARRAY_A
        );

        // Decode JSON fields
        foreach ($results as &$result) {
            $result['request'] = json_decode($result['request'], true);
            $result['response'] = json_decode($result['response'], true);
        }

        return $results;
    }

    /**
     * Handle chat request
     *
     * @param string $message User message
     * @param array $context Chat context
     * @return array|WP_Error Chat response or error
     *
     * Security: Validate and sanitize all inputs
     */
    public function handle_chat_request($message, $context = array()) {
        // Check if chat is enabled
        if (!$this->settings->is_feature_enabled('chat')) {
            return new WP_Error(
                'chat_disabled',
                __('Chat feature is disabled', 'simple-content-analyzer-for-llms')
            );
        }

        // Check rate limits
        $rate_limit_check = $this->check_rate_limit();
        if (is_wp_error($rate_limit_check)) {
            return $rate_limit_check;
        }

        // Validate message
        if (empty($message) || strlen($message) > 1000) {
            return new WP_Error(
                'invalid_message',
                __('Message is required and must be less than 1000 characters', 'simple-content-analyzer-for-llms')
            );
        }

        // Get provider
        $provider = $this->get_provider();
        if (is_wp_error($provider)) {
            return $provider;
        }

        // Record usage
        $this->record_rate_limit_usage();

        try {
            $response = $provider->chat($message, $context);
            return array(
                'response' => $response,
                'timestamp' => current_time('mysql'),
            );
        } catch (Exception $e) {
            return new WP_Error(
                'chat_error',
                sprintf(__('Chat request failed: %s', 'simple-content-analyzer-for-llms'), $e->getMessage())
            );
        }
    }

    /**
     * Get provider status information
     *
     * @return array Provider status
     */
    public function get_provider_status() {
        $current_provider = $this->settings->get_option('provider', 'openai');
        $provider = $this->get_provider();

        $status = array(
            'current_provider' => $current_provider,
            'configured' => !is_wp_error($provider),
            'capabilities' => array(),
            'rate_limit' => array(),
        );

        if (!is_wp_error($provider)) {
            $status['capabilities'] = $provider->get_capabilities();
            $status['rate_limit'] = $provider->get_rate_limit_info();
        }

        return $status;
    }

    /**
     * Test provider connection
     *
     * @param string $provider_name Provider to test
     * @return bool|WP_Error True if connection successful, error otherwise
     *
     * QA Test: Test connection with valid/invalid credentials
     */
    public function test_provider_connection($provider_name = null) {
        $provider = $this->get_provider($provider_name);

        if (is_wp_error($provider)) {
            return $provider;
        }

        try {
            // Test with a simple content analysis
            $test_content = "This is a test message to verify the API connection.";
            $result = $provider->analyze_readability($test_content);

            if (is_wp_error($result) || (is_array($result) && isset($result['error']))) {
                return new WP_Error(
                    'connection_test_failed',
                    __('Provider connection test failed', 'simple-content-analyzer-for-llms')
                );
            }

            return true;
        } catch (Exception $e) {
            return new WP_Error(
                'connection_error',
                sprintf(__('Connection test error: %s', 'simple-content-analyzer-for-llms'), $e->getMessage())
            );
        }
    }

    /**
     * Clean up old rate limit entries
     *
     * QA Test: Verify cleanup removes expired entries only
     */
    public function cleanup_rate_limits() {
        global $wpdb;

        // Clean up old analysis history (keep last 30 days)
        $table_name = $wpdb->prefix . 'scafllm_analysis_history';
        $wpdb->query(
            "DELETE FROM {$table_name} WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
    }

    /**
     * Get available analysis types
     *
     * @return array Available analysis types
     */
    public function get_available_analysis_types() {
        $enabled_types = $this->settings->get_option('analysis_types', array('readability', 'indexability', 'improvements', 'cross_post'));
        $all_types = $this->settings->get_analysis_types();

        $available = array();
        foreach ($enabled_types as $type) {
            if (isset($all_types[$type])) {
                $available[$type] = $all_types[$type];
            }
        }

        return $available;
    }

    /**
     * Get rate limit info for current user
     *
     * @return array Rate limit information
     */
    public function get_user_rate_limit_info() {
        $user_id = get_current_user_id();
        $rate_limit = $this->settings->get_option('rate_limit_requests', 60);
        $cache_key = 'scafllm_rate_limit_' . $user_id;

        $current_requests = get_transient($cache_key);
        if ($current_requests === false) {
            $current_requests = 0;
        }

        $remaining = max(0, $rate_limit - $current_requests);

        return array(
            'limit' => $rate_limit,
            'used' => $current_requests,
            'remaining' => $remaining,
            'reset_time' => time() + $this->settings->get_option('rate_limit_window', 3600),
        );
    }
}