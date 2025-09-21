<?php
/**
 * AJAX Handler Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Classes
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles AJAX requests for the plugin
 *
 * QA Test Plan:
 * - Unit Test: Verify all AJAX actions are registered correctly
 * - Security Test: Confirm nonce validation and capability checks
 * - Integration Test: Test AJAX responses with different user roles
 * - Functional Test: Test all analysis types via AJAX
 */
class SCAFLLM_Ajax_Handler {

    /**
     * API Manager instance
     * @var SCAFLLM_API_Manager
     */
    private $api_manager;

    /**
     * Constructor
     *
     * @param SCAFLLM_API_Manager $api_manager API manager instance
     */
    public function __construct($api_manager) {
        $this->api_manager = $api_manager;
        $this->register_ajax_hooks();
    }

    /**
     * Register AJAX hooks
     *
     * QA Test: Verify all hooks are registered for logged-in users only
     * Security: All actions require authentication
     */
    private function register_ajax_hooks() {
        // Analysis actions (logged-in users only)
        add_action('wp_ajax_scafllm_analyze_content', array($this, 'handle_analyze_content'));
        add_action('wp_ajax_scafllm_chat_request', array($this, 'handle_chat_request'));
        add_action('wp_ajax_scafllm_get_analysis_history', array($this, 'handle_get_analysis_history'));
        add_action('wp_ajax_scafllm_test_connection', array($this, 'handle_test_connection'));
        add_action('wp_ajax_scafllm_get_provider_status', array($this, 'handle_get_provider_status'));

        // Admin-only actions
        add_action('wp_ajax_scafllm_save_provider_settings', array($this, 'handle_save_provider_settings'));
    }

    /**
     * Handle content analysis AJAX request
     *
     * Security: Validates nonce, capabilities, and input
     */
    public function handle_analyze_content() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Get and validate parameters
        $content = sanitize_textarea_field($_POST['content'] ?? '');
        $analysis_type = sanitize_text_field($_POST['analysis_type'] ?? 'readability');
        $post_id = absint($_POST['post_id'] ?? 0);

        if (empty($content)) {
            wp_send_json_error(array(
                'message' => __('Content is required', 'simple-content-analyzer-for-llms')
            ), 400);
        }

        // Create a mock REST request for the API manager
        $request = new WP_REST_Request('POST', '/scafllm/v1/analyze');
        $request->set_param('content', $content);
        $request->set_param('analysis_type', $analysis_type);

        try {
            $result = $this->api_manager->handle_analysis_request($request);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message(),
                    'code' => $result->get_error_code()
                ), 500);
            }

            // Get response data
            $data = $result->get_data();

            wp_send_json_success(array(
                'analysis' => $data,
                'analysis_type' => $analysis_type,
                'timestamp' => current_time('mysql'),
                'rate_limit' => $this->api_manager->get_user_rate_limit_info()
            ));

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Analysis failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ), 500);
        }
    }

    /**
     * Handle chat request AJAX
     *
     * Security: Validates input and checks feature availability
     */
    public function handle_chat_request() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Get and validate parameters
        $message = sanitize_text_field($_POST['message'] ?? '');
        $context = $this->sanitize_chat_context($_POST['context'] ?? array());

        if (empty($message)) {
            wp_send_json_error(array(
                'message' => __('Message is required', 'simple-content-analyzer-for-llms')
            ), 400);
        }

        try {
            $result = $this->api_manager->handle_chat_request($message, $context);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message(),
                    'code' => $result->get_error_code()
                ), 500);
            }

            wp_send_json_success(array(
                'response' => $result['response'],
                'timestamp' => $result['timestamp'],
                'rate_limit' => $this->api_manager->get_user_rate_limit_info()
            ));

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Chat request failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ), 500);
        }
    }

    /**
     * Handle get analysis history AJAX request
     *
     * Security: Only returns current user's history
     */
    public function handle_get_analysis_history() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        $limit = min(50, absint($_POST['limit'] ?? 10));

        try {
            $history = $this->api_manager->get_analysis_history($limit);

            wp_send_json_success(array(
                'history' => $history,
                'total' => count($history)
            ));

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Failed to retrieve history', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ), 500);
        }
    }

    /**
     * Handle test connection AJAX request
     *
     * Security: Admin users only
     */
    public function handle_test_connection() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Check admin capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        $provider = sanitize_text_field($_POST['provider'] ?? '');

        try {
            $result = $this->api_manager->test_provider_connection($provider);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message(),
                    'code' => $result->get_error_code()
                ));
            } else {
                wp_send_json_success(array(
                    'message' => __('Connection test successful', 'simple-content-analyzer-for-llms'),
                    'provider' => $provider
                ));
            }

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Connection test failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ));
        }
    }

    /**
     * Handle get provider status AJAX request
     *
     * Security: Edit posts capability required
     */
    public function handle_get_provider_status() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        try {
            $status = $this->api_manager->get_provider_status();
            $rate_limit = $this->api_manager->get_user_rate_limit_info();

            wp_send_json_success(array(
                'provider_status' => $status,
                'rate_limit' => $rate_limit,
                'available_types' => $this->api_manager->get_available_analysis_types()
            ));

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Failed to get provider status', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ), 500);
        }
    }

    /**
     * Handle save provider settings AJAX request
     *
     * Security: Admin users only, validates all settings
     */
    public function handle_save_provider_settings() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Check admin capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Get and validate settings
        $provider = sanitize_text_field($_POST['provider'] ?? '');
        $api_key = sanitize_text_field($_POST['api_key'] ?? '');
        $settings = $_POST['settings'] ?? array();

        if (empty($provider)) {
            wp_send_json_error(array(
                'message' => __('Provider is required', 'simple-content-analyzer-for-llms')
            ), 400);
        }

        try {
            // Save provider setting
            update_option('scafllm_provider', $provider);

            // Save API key if provided
            if (!empty($api_key)) {
                update_option('scafllm_' . $provider . '_api_key', $api_key);
            }

            // Save additional settings
            foreach ($settings as $key => $value) {
                $sanitized_key = sanitize_key($key);
                $sanitized_value = $this->sanitize_setting_value($sanitized_key, $value);
                update_option('scafllm_' . $sanitized_key, $sanitized_value);
            }

            wp_send_json_success(array(
                'message' => __('Settings saved successfully', 'simple-content-analyzer-for-llms'),
                'provider' => $provider
            ));

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Failed to save settings', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ), 500);
        }
    }

    /**
     * Sanitize chat context data
     *
     * @param array $context Raw context data
     * @return array Sanitized context
     *
     * Security: Validates and sanitizes all context data
     */
    private function sanitize_chat_context($context) {
        if (!is_array($context)) {
            return array();
        }

        $sanitized = array();

        // Sanitize history
        if (isset($context['history']) && is_array($context['history'])) {
            $sanitized['history'] = array();
            foreach ($context['history'] as $entry) {
                if (is_array($entry) && isset($entry['role'], $entry['content'])) {
                    $sanitized['history'][] = array(
                        'role' => in_array($entry['role'], array('user', 'assistant')) ? $entry['role'] : 'user',
                        'content' => sanitize_text_field($entry['content'])
                    );
                }
            }
            // Limit history to prevent token overflow
            $sanitized['history'] = array_slice($sanitized['history'], -10);
        }

        // Sanitize current content if provided
        if (isset($context['current_content'])) {
            $sanitized['current_content'] = sanitize_textarea_field($context['current_content']);
        }

        return $sanitized;
    }

    /**
     * Sanitize setting value based on key
     *
     * @param string $key Setting key
     * @param mixed $value Setting value
     * @return mixed Sanitized value
     *
     * Security: Type-specific sanitization
     */
    private function sanitize_setting_value($key, $value) {
        switch ($key) {
            case 'enable_chat':
            case 'enable_abilities':
                return rest_sanitize_boolean($value);

            case 'rate_limit_requests':
            case 'rate_limit_window':
            case 'max_content_length':
                return absint($value);

            case 'analysis_types':
                if (is_array($value)) {
                    return array_map('sanitize_text_field', $value);
                }
                return array();

            default:
                return sanitize_text_field($value);
        }
    }

    /**
     * Handle errors in a consistent way
     *
     * @param Exception $e Exception object
     * @param string $context Error context
     *
     * QA Test: Verify error logging works correctly
     */
    private function handle_error($e, $context = '') {
        // Log error if debugging is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                '[SCAFLLM AJAX] %s: %s in %s:%d',
                $context,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
        }

        // Return generic error to user
        wp_send_json_error(array(
            'message' => __('An unexpected error occurred. Please try again.', 'simple-content-analyzer-for-llms'),
            'context' => $context
        ), 500);
    }

    /**
     * Validate analysis type
     *
     * @param string $analysis_type Analysis type to validate
     * @return bool Whether type is valid
     */
    private function is_valid_analysis_type($analysis_type) {
        $valid_types = array('readability', 'indexability', 'improvements', 'cross_post');
        return in_array($analysis_type, $valid_types, true);
    }

    /**
     * Get formatted error response
     *
     * @param WP_Error $error Error object
     * @return array Formatted error data
     */
    private function format_error_response($error) {
        return array(
            'code' => $error->get_error_code(),
            'message' => $error->get_error_message(),
            'data' => $error->get_error_data()
        );
    }

    /**
     * Log AJAX request for debugging
     *
     * @param string $action AJAX action name
     * @param array $data Request data
     *
     * QA Test: Verify logging works in debug mode
     * Security: Never log sensitive data like API keys
     */
    private function log_ajax_request($action, $data = array()) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $sanitized_data = array_diff_key($data, array_flip(array('api_key', 'nonce')));
            error_log(sprintf(
                '[SCAFLLM AJAX] Action: %s | User: %d | Data: %s',
                $action,
                get_current_user_id(),
                json_encode($sanitized_data, JSON_UNESCAPED_SLASHES)
            ));
        }
    }
}