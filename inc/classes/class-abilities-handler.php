<?php
/**
 * Abilities Handler Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Classes
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles WordPress Abilities API integration
 *
 * QA Test Plan:
 * - Unit Test: Verify ability registration and execution
 * - Integration Test: Test Abilities API with different LLM providers
 * - Security Test: Confirm all ability executions are secure
 * - Functional Test: Test natural language workflows
 */
class SCAFLLM_Abilities_Handler {

    /**
     * API Manager instance
     * @var SCAFLLM_API_Manager
     */
    private $api_manager;

    /**
     * Registered abilities
     * @var array
     */
    private $abilities = array();

    /**
     * Constructor
     *
     * @param SCAFLLM_API_Manager $api_manager API manager instance
     */
    public function __construct($api_manager) {
        $this->api_manager = $api_manager;
        $this->init_hooks();
        $this->register_abilities();
    }

    /**
     * Initialize WordPress hooks
     *
     * QA Test: Verify abilities are registered at correct time
     */
    private function init_hooks() {
        add_action('init', array($this, 'maybe_register_abilities_api'));
        add_action('wp_ajax_scafllm_execute_ability', array($this, 'handle_ability_execution'));
        add_filter('wp_abilities_register_abilities', array($this, 'register_wp_abilities'));
    }

    /**
     * Register abilities with WordPress Abilities API if available
     *
     * QA Test: Verify compatibility with Abilities API versions
     */
    public function maybe_register_abilities_api() {
        // Check if Abilities API is available
        if (!function_exists('wp_register_ability') || !class_exists('WP_Ability')) {
            return;
        }

        // Check if feature is enabled
        if (!$this->is_abilities_enabled()) {
            return;
        }

        $this->register_wp_abilities();
    }

    /**
     * Register abilities with WordPress Abilities API
     *
     * @param array $abilities Existing abilities (for filter)
     * @return array Updated abilities array
     *
     * Security: All abilities include capability checks
     */
    public function register_wp_abilities($abilities = array()) {
        if (!$this->is_abilities_enabled()) {
            return $abilities;
        }

        // Content Analysis Ability
        $abilities['scafllm_analyze_content'] = array(
            'name' => __('Analyze Content for LLMs', 'simple-content-analyzer-for-llms'),
            'description' => __('Analyze content for readability, LLM indexability, improvements, and cross-posting recommendations', 'simple-content-analyzer-for-llms'),
            'capability' => 'edit_posts',
            'callback' => array($this, 'execute_content_analysis'),
            'parameters' => array(
                'content' => array(
                    'type' => 'string',
                    'required' => true,
                    'description' => __('Content to analyze', 'simple-content-analyzer-for-llms')
                ),
                'analysis_type' => array(
                    'type' => 'string',
                    'required' => false,
                    'default' => 'readability',
                    'enum' => array('readability', 'indexability', 'improvements', 'cross_post'),
                    'description' => __('Type of analysis to perform', 'simple-content-analyzer-for-llms')
                )
            ),
            'examples' => array(
                array(
                    'description' => __('Analyze post readability', 'simple-content-analyzer-for-llms'),
                    'parameters' => array(
                        'content' => 'Your blog post content here...',
                        'analysis_type' => 'readability'
                    )
                )
            )
        );

        // Content Improvement Ability
        $abilities['scafllm_improve_content'] = array(
            'name' => __('Get Content Improvement Suggestions', 'simple-content-analyzer-for-llms'),
            'description' => __('Get specific suggestions to improve content quality, SEO, and engagement', 'simple-content-analyzer-for-llms'),
            'capability' => 'edit_posts',
            'callback' => array($this, 'execute_content_improvement'),
            'parameters' => array(
                'content' => array(
                    'type' => 'string',
                    'required' => true,
                    'description' => __('Content to improve', 'simple-content-analyzer-for-llms')
                ),
                'focus_area' => array(
                    'type' => 'string',
                    'required' => false,
                    'enum' => array('clarity', 'seo', 'engagement', 'technical', 'cta'),
                    'description' => __('Specific area to focus improvements on', 'simple-content-analyzer-for-llms')
                )
            )
        );

        // Cross-Post Recommendations Ability
        $abilities['scafllm_cross_post_recommendations'] = array(
            'name' => __('Get Cross-Post Recommendations', 'simple-content-analyzer-for-llms'),
            'description' => __('Get platform-specific recommendations for sharing content across social media', 'simple-content-analyzer-for-llms'),
            'capability' => 'edit_posts',
            'callback' => array($this, 'execute_cross_post_recommendations'),
            'parameters' => array(
                'content' => array(
                    'type' => 'string',
                    'required' => true,
                    'description' => __('Original content to adapt', 'simple-content-analyzer-for-llms')
                ),
                'target_platforms' => array(
                    'type' => 'array',
                    'required' => false,
                    'items' => array(
                        'type' => 'string',
                        'enum' => array('twitter', 'linkedin', 'facebook', 'instagram')
                    ),
                    'description' => __('Target platforms for cross-posting', 'simple-content-analyzer-for-llms')
                )
            )
        );

        // Content Chat Ability
        $abilities['scafllm_content_chat'] = array(
            'name' => __('Content Assistant Chat', 'simple-content-analyzer-for-llms'),
            'description' => __('Chat with an AI assistant about content optimization and writing best practices', 'simple-content-analyzer-for-llms'),
            'capability' => 'edit_posts',
            'callback' => array($this, 'execute_content_chat'),
            'parameters' => array(
                'message' => array(
                    'type' => 'string',
                    'required' => true,
                    'description' => __('Message to send to the content assistant', 'simple-content-analyzer-for-llms')
                ),
                'context' => array(
                    'type' => 'object',
                    'required' => false,
                    'description' => __('Additional context for the conversation', 'simple-content-analyzer-for-llms')
                )
            )
        );

        return $abilities;
    }

    /**
     * Register internal abilities
     *
     * QA Test: Verify all abilities are registered correctly
     */
    private function register_abilities() {
        $this->abilities = array(
            'analyze_content' => array(
                'name' => __('Content Analysis', 'simple-content-analyzer-for-llms'),
                'description' => __('Comprehensive content analysis for LLM optimization', 'simple-content-analyzer-for-llms'),
                'callback' => array($this, 'execute_content_analysis'),
                'capability' => 'edit_posts'
            ),
            'improve_content' => array(
                'name' => __('Content Improvement', 'simple-content-analyzer-for-llms'),
                'description' => __('Get actionable improvement suggestions', 'simple-content-analyzer-for-llms'),
                'callback' => array($this, 'execute_content_improvement'),
                'capability' => 'edit_posts'
            ),
            'cross_post' => array(
                'name' => __('Cross-Post Recommendations', 'simple-content-analyzer-for-llms'),
                'description' => __('Platform-specific content adaptations', 'simple-content-analyzer-for-llms'),
                'callback' => array($this, 'execute_cross_post_recommendations'),
                'capability' => 'edit_posts'
            ),
            'content_chat' => array(
                'name' => __('Content Chat', 'simple-content-analyzer-for-llms'),
                'description' => __('Interactive content assistant', 'simple-content-analyzer-for-llms'),
                'callback' => array($this, 'execute_content_chat'),
                'capability' => 'edit_posts'
            )
        );
    }

    /**
     * Execute content analysis ability
     *
     * @param array $params Ability parameters
     * @return array Analysis results
     *
     * Security: Validates all parameters and user capabilities
     */
    public function execute_content_analysis($params) {
        // Validate user capabilities
        if (!current_user_can('edit_posts')) {
            return array(
                'error' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            );
        }

        // Validate parameters
        if (empty($params['content'])) {
            return array(
                'error' => __('Content parameter is required', 'simple-content-analyzer-for-llms')
            );
        }

        $content = sanitize_textarea_field($params['content']);
        $analysis_type = sanitize_text_field($params['analysis_type'] ?? 'readability');

        // Create mock REST request
        $request = new WP_REST_Request('POST', '/scafllm/v1/analyze');
        $request->set_param('content', $content);
        $request->set_param('analysis_type', $analysis_type);

        try {
            $result = $this->api_manager->handle_analysis_request($request);

            if (is_wp_error($result)) {
                return array(
                    'error' => $result->get_error_message(),
                    'code' => $result->get_error_code()
                );
            }

            $data = $result->get_data();
            return array(
                'success' => true,
                'analysis' => $data,
                'analysis_type' => $analysis_type,
                'timestamp' => current_time('mysql')
            );

        } catch (Exception $e) {
            return array(
                'error' => __('Analysis failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            );
        }
    }

    /**
     * Execute content improvement ability
     *
     * @param array $params Ability parameters
     * @return array Improvement suggestions
     */
    public function execute_content_improvement($params) {
        // Validate user capabilities
        if (!current_user_can('edit_posts')) {
            return array(
                'error' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            );
        }

        // Validate parameters
        if (empty($params['content'])) {
            return array(
                'error' => __('Content parameter is required', 'simple-content-analyzer-for-llms')
            );
        }

        $content = sanitize_textarea_field($params['content']);
        $focus_area = sanitize_text_field($params['focus_area'] ?? '');

        try {
            $provider = $this->api_manager->get_provider();
            if (is_wp_error($provider)) {
                return array(
                    'error' => $provider->get_error_message()
                );
            }

            $improvements = $provider->get_improvements($content);

            if (is_array($improvements) && isset($improvements['error'])) {
                return array(
                    'error' => $improvements['error']
                );
            }

            // Filter by focus area if specified
            if (!empty($focus_area) && isset($improvements[$focus_area])) {
                $improvements = array($focus_area => $improvements[$focus_area]);
            }

            return array(
                'success' => true,
                'improvements' => $improvements,
                'focus_area' => $focus_area,
                'timestamp' => current_time('mysql')
            );

        } catch (Exception $e) {
            return array(
                'error' => __('Content improvement failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            );
        }
    }

    /**
     * Execute cross-post recommendations ability
     *
     * @param array $params Ability parameters
     * @return array Cross-post recommendations
     */
    public function execute_cross_post_recommendations($params) {
        // Validate user capabilities
        if (!current_user_can('edit_posts')) {
            return array(
                'error' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            );
        }

        // Validate parameters
        if (empty($params['content'])) {
            return array(
                'error' => __('Content parameter is required', 'simple-content-analyzer-for-llms')
            );
        }

        $content = sanitize_textarea_field($params['content']);
        $target_platforms = $params['target_platforms'] ?? array('twitter', 'linkedin', 'facebook', 'instagram');

        // Sanitize target platforms
        $valid_platforms = array('twitter', 'linkedin', 'facebook', 'instagram');
        $target_platforms = array_intersect($target_platforms, $valid_platforms);

        try {
            $provider = $this->api_manager->get_provider();
            if (is_wp_error($provider)) {
                return array(
                    'error' => $provider->get_error_message()
                );
            }

            $recommendations = $provider->get_cross_post_recommendations($content);

            if (is_array($recommendations) && isset($recommendations['error'])) {
                return array(
                    'error' => $recommendations['error']
                );
            }

            // Filter by target platforms
            if (!empty($target_platforms)) {
                $filtered_recommendations = array();
                foreach ($target_platforms as $platform) {
                    if (isset($recommendations[$platform])) {
                        $filtered_recommendations[$platform] = $recommendations[$platform];
                    }
                }
                $recommendations = $filtered_recommendations;
            }

            return array(
                'success' => true,
                'recommendations' => $recommendations,
                'target_platforms' => $target_platforms,
                'timestamp' => current_time('mysql')
            );

        } catch (Exception $e) {
            return array(
                'error' => __('Cross-post recommendations failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            );
        }
    }

    /**
     * Execute content chat ability
     *
     * @param array $params Ability parameters
     * @return array Chat response
     */
    public function execute_content_chat($params) {
        // Validate user capabilities
        if (!current_user_can('edit_posts')) {
            return array(
                'error' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            );
        }

        // Validate parameters
        if (empty($params['message'])) {
            return array(
                'error' => __('Message parameter is required', 'simple-content-analyzer-for-llms')
            );
        }

        $message = sanitize_text_field($params['message']);
        $context = $params['context'] ?? array();

        // Sanitize context
        $sanitized_context = $this->sanitize_chat_context($context);

        try {
            $result = $this->api_manager->handle_chat_request($message, $sanitized_context);

            if (is_wp_error($result)) {
                return array(
                    'error' => $result->get_error_message(),
                    'code' => $result->get_error_code()
                );
            }

            return array(
                'success' => true,
                'response' => $result['response'],
                'timestamp' => $result['timestamp']
            );

        } catch (Exception $e) {
            return array(
                'error' => __('Chat request failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            );
        }
    }

    /**
     * Handle ability execution via AJAX
     *
     * Security: Validates nonce and capabilities for each ability
     */
    public function handle_ability_execution() {
        // Verify nonce
        if (!check_ajax_referer('scafllm_ajax_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        // Get ability name and parameters
        $ability_name = sanitize_text_field($_POST['ability'] ?? '');
        $params = $_POST['params'] ?? array();

        if (empty($ability_name)) {
            wp_send_json_error(array(
                'message' => __('Ability name is required', 'simple-content-analyzer-for-llms')
            ), 400);
        }

        // Check if ability exists
        if (!isset($this->abilities[$ability_name])) {
            wp_send_json_error(array(
                'message' => __('Unknown ability', 'simple-content-analyzer-for-llms')
            ), 404);
        }

        $ability = $this->abilities[$ability_name];

        // Check user capabilities
        if (!current_user_can($ability['capability'])) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'simple-content-analyzer-for-llms')
            ), 403);
        }

        try {
            // Execute ability
            $result = call_user_func($ability['callback'], $params);

            if (isset($result['error'])) {
                wp_send_json_error($result);
            } else {
                wp_send_json_success($result);
            }

        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Ability execution failed', 'simple-content-analyzer-for-llms'),
                'details' => $e->getMessage()
            ), 500);
        }
    }

    /**
     * Handle chat request from REST API
     *
     * @param WP_REST_Request $request REST request object
     * @return WP_REST_Response Chat response
     */
    public function handle_chat_request($request) {
        // Check if abilities and chat are enabled
        if (!$this->is_abilities_enabled() || !$this->is_chat_enabled()) {
            return new WP_Error(
                'feature_disabled',
                __('Chat feature is disabled', 'simple-content-analyzer-for-llms'),
                array('status' => 403)
            );
        }

        // Get parameters
        $message = $request->get_param('message');
        $context = $request->get_param('context') ?: array();

        // Execute chat ability
        $result = $this->execute_content_chat(array(
            'message' => $message,
            'context' => $context
        ));

        if (isset($result['error'])) {
            return new WP_Error(
                'chat_error',
                $result['error'],
                array('status' => 500)
            );
        }

        return rest_ensure_response($result);
    }

    /**
     * Sanitize chat context
     *
     * @param array $context Raw context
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
            $sanitized['history'] = array_slice($sanitized['history'], -5);
        }

        // Sanitize current content
        if (isset($context['current_content'])) {
            $sanitized['current_content'] = sanitize_textarea_field($context['current_content']);
        }

        return $sanitized;
    }

    /**
     * Check if abilities feature is enabled
     *
     * @return bool Whether abilities are enabled
     */
    private function is_abilities_enabled() {
        return get_option('scafllm_enable_abilities', true);
    }

    /**
     * Check if chat feature is enabled
     *
     * @return bool Whether chat is enabled
     */
    private function is_chat_enabled() {
        return get_option('scafllm_enable_chat', true);
    }

    /**
     * Get available abilities
     *
     * @return array Available abilities
     */
    public function get_available_abilities() {
        return $this->abilities;
    }

    /**
     * Get ability by name
     *
     * @param string $name Ability name
     * @return array|null Ability data or null if not found
     */
    public function get_ability($name) {
        return $this->abilities[$name] ?? null;
    }

    /**
     * Check if specific ability is available
     *
     * @param string $name Ability name
     * @return bool Whether ability is available
     */
    public function is_ability_available($name) {
        return isset($this->abilities[$name]) && current_user_can($this->abilities[$name]['capability']);
    }
}