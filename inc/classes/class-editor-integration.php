<?php
/**
 * Editor Integration Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Classes
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles integration with WordPress editor (Gutenberg and Classic)
 *
 * QA Test Plan:
 * - Unit Test: Verify metabox registration and sidebar integration
 * - Integration Test: Test with both Gutenberg and Classic editors
 * - Security Test: Confirm all scripts include proper nonces
 * - Functional Test: Test sidebar panel functionality end-to-end
 */
class SCAFLLM_Editor_Integration {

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
        $this->init_hooks();
    }

    /**
     * Initialize WordPress hooks
     *
     * QA Test: Verify all hooks fire at correct times
     */
    private function init_hooks() {
        // Gutenberg editor integration
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));
        add_action('init', array($this, 'register_block_editor_sidebar'));

        // Classic editor integration
        add_action('add_meta_boxes', array($this, 'add_classic_editor_metabox'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_classic_editor_assets'));

        // Common editor functionality
        add_action('save_post', array($this, 'save_post_analysis_data'));
        add_action('wp_ajax_scafllm_get_post_content', array($this, 'handle_get_post_content'));
    }

    /**
     * Register Gutenberg sidebar panel
     *
     * QA Test: Verify sidebar appears in Gutenberg editor
     */
    public function register_block_editor_sidebar() {
        // Register the sidebar with proper WordPress blocks API
        wp_register_script(
            'scafllm-sidebar',
            SCAFLLM_PLUGIN_URL . 'build/sidebar.js',
            array(
                'wp-plugins',
                'wp-edit-post',
                'wp-element',
                'wp-components',
                'wp-data',
                'wp-api-fetch',
                'wp-i18n'
            ),
            SCAFLLM_VERSION,
            true
        );

        wp_register_style(
            'scafllm-sidebar',
            SCAFLLM_PLUGIN_URL . 'build/sidebar.css',
            array('wp-components'),
            SCAFLLM_VERSION
        );
    }

    /**
     * Enqueue Gutenberg block editor assets
     *
     * Security: Only load for users with edit capabilities
     */
    public function enqueue_block_editor_assets() {
        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Only load on post edit screens
        global $pagenow;
        if (!in_array($pagenow, array('post.php', 'post-new.php'))) {
            return;
        }

        // Enqueue sidebar script and style
        wp_enqueue_script('scafllm-sidebar');
        wp_enqueue_style('scafllm-sidebar');

        // Localize script with data
        wp_localize_script('scafllm-sidebar', 'scafllmBlockEditor', array(
            'apiUrl' => home_url('/wp-json/scafllm/v1/'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('scafllm_ajax_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'postId' => get_the_ID(),
            'strings' => $this->get_localized_strings(),
            'config' => $this->get_editor_config(),
            'providerStatus' => $this->api_manager->get_provider_status(),
            'availableTypes' => $this->api_manager->get_available_analysis_types(),
            'rateLimitInfo' => $this->api_manager->get_user_rate_limit_info()
        ));
    }

    /**
     * Add metabox for Classic Editor
     *
     * QA Test: Verify metabox appears in Classic Editor
     */
    public function add_classic_editor_metabox() {
        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            return;
        }

        $post_types = get_post_types(array('public' => true));

        foreach ($post_types as $post_type) {
            add_meta_box(
                'scafllm-analysis',
                __('Simple Content Analyzer for LLMs', 'simple-content-analyzer-for-llms'),
                array($this, 'render_classic_editor_metabox'),
                $post_type,
                'side',
                'default'
            );
        }
    }

    /**
     * Render Classic Editor metabox
     *
     * @param WP_Post $post Current post object
     *
     * Security: All output escaped, nonces included
     */
    public function render_classic_editor_metabox($post) {
        // Add nonce field
        wp_nonce_field('scafllm_metabox_nonce', 'scafllm_metabox_nonce');

        ?>
        <div id="scafllm-classic-analysis-panel" class="scafllm-analysis-panel">
            <div class="scafllm-panel-header">
                <h4><?php _e('Content Analysis', 'simple-content-analyzer-for-llms'); ?></h4>
                <div class="scafllm-provider-status">
                    <span class="scafllm-status-indicator" data-status="loading">
                        <?php _e('Checking connection...', 'simple-content-analyzer-for-llms'); ?>
                    </span>
                </div>
            </div>

            <div class="scafllm-analysis-controls">
                <div class="scafllm-analysis-types">
                    <label><?php _e('Analysis Type:', 'simple-content-analyzer-for-llms'); ?></label>
                    <select id="scafllm-analysis-type" class="scafllm-select">
                        <?php foreach ($this->api_manager->get_available_analysis_types() as $type => $label): ?>
                            <option value="<?php echo esc_attr($type); ?>">
                                <?php echo esc_html($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="scafllm-action-buttons">
                    <button type="button" id="scafllm-analyze-btn" class="button button-primary" disabled>
                        <span class="scafllm-btn-text"><?php _e('Assess for LLM', 'simple-content-analyzer-for-llms'); ?></span>
                        <span class="scafllm-btn-spinner spinner"></span>
                    </button>
                </div>

                <div class="scafllm-rate-limit-info">
                    <small class="scafllm-rate-limit-text">
                        <?php _e('Loading rate limit info...', 'simple-content-analyzer-for-llms'); ?>
                    </small>
                </div>
            </div>

            <div class="scafllm-results-container" style="display: none;">
                <div class="scafllm-results-header">
                    <h5><?php _e('Analysis Results', 'simple-content-analyzer-for-llms'); ?></h5>
                    <button type="button" class="scafllm-clear-results button-link">
                        <?php _e('Clear', 'simple-content-analyzer-for-llms'); ?>
                    </button>
                </div>
                <div class="scafllm-results-content"></div>
            </div>

            <div class="scafllm-chat-container" style="display: none;">
                <div class="scafllm-chat-header">
                    <h5><?php _e('Content Assistant', 'simple-content-analyzer-for-llms'); ?></h5>
                    <button type="button" class="scafllm-toggle-chat button-link">
                        <?php _e('Hide Chat', 'simple-content-analyzer-for-llms'); ?>
                    </button>
                </div>
                <div class="scafllm-chat-messages"></div>
                <div class="scafllm-chat-input-container">
                    <input type="text" id="scafllm-chat-input" placeholder="<?php esc_attr_e('Ask about your content...', 'simple-content-analyzer-for-llms'); ?>" />
                    <button type="button" id="scafllm-chat-send" class="button">
                        <?php _e('Send', 'simple-content-analyzer-for-llms'); ?>
                    </button>
                </div>
            </div>

            <div class="scafllm-panel-footer">
                <button type="button" id="scafllm-show-chat" class="button button-secondary">
                    <?php _e('Chat Assistant', 'simple-content-analyzer-for-llms'); ?>
                </button>
                <button type="button" id="scafllm-show-history" class="button button-secondary">
                    <?php _e('History', 'simple-content-analyzer-for-llms'); ?>
                </button>
            </div>
        </div>
        <?php
    }

    /**
     * Enqueue Classic Editor assets
     *
     * @param string $hook Current admin page hook
     *
     * Security: Only load on appropriate pages with capability checks
     */
    public function enqueue_classic_editor_assets($hook) {
        // Only load on post editor pages
        if (!in_array($hook, array('post.php', 'post-new.php'))) {
            return;
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Don't load if Gutenberg is active
        if ($this->is_gutenberg_active()) {
            return;
        }

        // Enqueue styles
        wp_enqueue_style(
            'scafllm-classic-editor',
            SCAFLLM_PLUGIN_URL . 'assets/css/classic-editor.css',
            array(),
            SCAFLLM_VERSION
        );

        // Enqueue scripts
        wp_enqueue_script(
            'scafllm-classic-editor',
            SCAFLLM_PLUGIN_URL . 'assets/js/classic-editor.js',
            array('jquery', 'wp-api'),
            SCAFLLM_VERSION,
            true
        );

        // Localize script
        wp_localize_script('scafllm-classic-editor', 'scafllmClassicEditor', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('scafllm_ajax_nonce'),
            'postId' => get_the_ID(),
            'strings' => $this->get_localized_strings(),
            'config' => $this->get_editor_config(),
            'providerStatus' => $this->api_manager->get_provider_status(),
            'availableTypes' => $this->api_manager->get_available_analysis_types(),
            'rateLimitInfo' => $this->api_manager->get_user_rate_limit_info()
        ));
    }

    /**
     * Handle get post content AJAX request
     *
     * Security: Validates nonce and capabilities
     */
    public function handle_get_post_content() {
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

        $post_id = absint($_POST['post_id'] ?? 0);

        if (!$post_id) {
            wp_send_json_error(array(
                'message' => __('Invalid post ID', 'simple-content-analyzer-for-llms')
            ), 400);
        }

        $post = get_post($post_id);

        if (!$post || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array(
                'message' => __('Post not found or access denied', 'simple-content-analyzer-for-llms')
            ), 404);
        }

        // Get post content
        $content = $this->extract_post_content($post);

        wp_send_json_success(array(
            'content' => $content,
            'title' => $post->post_title,
            'excerpt' => $post->post_excerpt,
            'word_count' => str_word_count(strip_tags($content))
        ));
    }

    /**
     * Save post analysis data
     *
     * @param int $post_id Post ID
     *
     * QA Test: Verify metadata is saved correctly
     * Security: Validates nonce and capabilities
     */
    public function save_post_analysis_data($post_id) {
        // Check if this is an autosave
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }

        // Verify nonce
        if (!isset($_POST['scafllm_metabox_nonce']) ||
            !wp_verify_nonce($_POST['scafllm_metabox_nonce'], 'scafllm_metabox_nonce')) {
            return;
        }

        // Check user capabilities
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Save last analysis timestamp if analysis data is present
        if (isset($_POST['scafllm_analysis_data'])) {
            $analysis_data = json_decode(stripslashes($_POST['scafllm_analysis_data']), true);
            if (is_array($analysis_data)) {
                update_post_meta($post_id, '_scafllm_last_analysis', current_time('mysql'));
                update_post_meta($post_id, '_scafllm_analysis_summary', wp_json_encode($analysis_data));
            }
        }
    }

    /**
     * Extract content from post for analysis
     *
     * @param WP_Post $post Post object
     * @return string Extracted content
     *
     * QA Test: Verify content extraction from different post types
     */
    private function extract_post_content($post) {
        $content = $post->post_content;

        // Process shortcodes but remove them from analysis
        $content = strip_shortcodes($content);

        // Remove HTML tags
        $content = wp_strip_all_tags($content);

        // Add title and excerpt if available
        if (!empty($post->post_title)) {
            $content = $post->post_title . "\n\n" . $content;
        }

        if (!empty($post->post_excerpt)) {
            $content = $content . "\n\n" . $post->post_excerpt;
        }

        // Clean up whitespace
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);

        return $content;
    }

    /**
     * Check if Gutenberg is active for current screen
     *
     * @return bool Whether Gutenberg is active
     */
    private function is_gutenberg_active() {
        global $current_screen;

        if (!$current_screen) {
            return false;
        }

        // Check if block editor is being used
        if (function_exists('use_block_editor_for_post_type')) {
            return use_block_editor_for_post_type($current_screen->post_type);
        }

        // Fallback for older WordPress versions
        if (function_exists('gutenberg_can_edit_post_type')) {
            return gutenberg_can_edit_post_type($current_screen->post_type);
        }

        return false;
    }

    /**
     * Get localized strings for JavaScript
     *
     * @return array Localized strings
     */
    private function get_localized_strings() {
        return array(
            'panelTitle' => __('Simple Content Analyzer for LLMs', 'simple-content-analyzer-for-llms'),
            'assessButton' => __('Assess for LLM', 'simple-content-analyzer-for-llms'),
            'analyzing' => __('Analyzing...', 'simple-content-analyzer-for-llms'),
            'analysisComplete' => __('Analysis complete', 'simple-content-analyzer-for-llms'),
            'error' => __('An error occurred', 'simple-content-analyzer-for-llms'),
            'noContent' => __('No content to analyze', 'simple-content-analyzer-for-llms'),
            'chatPlaceholder' => __('Ask about your content...', 'simple-content-analyzer-for-llms'),
            'chatSend' => __('Send', 'simple-content-analyzer-for-llms'),
            'chatAssistant' => __('Chat Assistant', 'simple-content-analyzer-for-llms'),
            'showChat' => __('Show Chat', 'simple-content-analyzer-for-llms'),
            'hideChat' => __('Hide Chat', 'simple-content-analyzer-for-llms'),
            'history' => __('History', 'simple-content-analyzer-for-llms'),
            'clear' => __('Clear', 'simple-content-analyzer-for-llms'),
            'retry' => __('Retry', 'simple-content-analyzer-for-llms'),
            'connectionError' => __('Connection error. Please check your API settings.', 'simple-content-analyzer-for-llms'),
            'rateLimitExceeded' => __('Rate limit exceeded. Please try again later.', 'simple-content-analyzer-for-llms'),
            'providerNotConfigured' => __('LLM provider not configured. Please check settings.', 'simple-content-analyzer-for-llms'),
            'analysisTypes' => array(
                'readability' => __('Readability Analysis', 'simple-content-analyzer-for-llms'),
                'indexability' => __('LLM Indexability', 'simple-content-analyzer-for-llms'),
                'improvements' => __('Content Improvements', 'simple-content-analyzer-for-llms'),
                'cross_post' => __('Cross-Post Recommendations', 'simple-content-analyzer-for-llms')
            )
        );
    }

    /**
     * Get editor configuration
     *
     * @return array Configuration settings
     */
    private function get_editor_config() {
        return array(
            'autoAnalyze' => false,
            'showAdvancedOptions' => current_user_can('manage_options'),
            'maxContentLength' => 10000,
            'chatEnabled' => true,
            'historyEnabled' => true,
            'refreshInterval' => 30000, // 30 seconds
            'retryDelay' => 2000, // 2 seconds
            'maxRetries' => 3
        );
    }

    /**
     * Get post analysis metadata
     *
     * @param int $post_id Post ID
     * @return array Analysis metadata
     */
    public function get_post_analysis_metadata($post_id) {
        return array(
            'last_analysis' => get_post_meta($post_id, '_scafllm_last_analysis', true),
            'analysis_summary' => get_post_meta($post_id, '_scafllm_analysis_summary', true),
            'analysis_count' => get_post_meta($post_id, '_scafllm_analysis_count', true) ?: 0
        );
    }

    /**
     * Update post analysis metadata
     *
     * @param int $post_id Post ID
     * @param array $analysis_data Analysis data
     */
    public function update_post_analysis_metadata($post_id, $analysis_data) {
        update_post_meta($post_id, '_scafllm_last_analysis', current_time('mysql'));
        update_post_meta($post_id, '_scafllm_analysis_summary', wp_json_encode($analysis_data));

        $current_count = get_post_meta($post_id, '_scafllm_analysis_count', true) ?: 0;
        update_post_meta($post_id, '_scafllm_analysis_count', $current_count + 1);
    }
}