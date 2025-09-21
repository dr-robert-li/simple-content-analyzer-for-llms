<?php
/**
 * Simple Content Analyzer for LLMs
 *
 * @package     SimpleContentAnalyzerForLLMs
 * @author      Your Name
 * @copyright   2025
 * @license     GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name: Simple Content Analyzer for LLMs
 * Plugin URI:  https://example.com/simple-content-analyzer-for-llms
 * Description: Analyze post/page content with LLMs for readability, indexability (LLM/AI search only), actionable improvements, and cross-post strategies.
 * Version:     1.0.0
 * Author:      Your Name
 * Author URI:  https://example.com
 * Text Domain: simple-content-analyzer-for-llms
 * Domain Path: /languages
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SCAFLLM_VERSION', '1.0.0');
define('SCAFLLM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SCAFLLM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SCAFLLM_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 *
 * QA Test Plan:
 * - Unit Test: Verify singleton pattern returns same instance
 * - Integration Test: Confirm hooks are registered on init
 * - Security Test: Verify direct access is prevented
 * - Functional Test: Check all autoloaded classes are accessible
 */
class Simple_Content_Analyzer_For_LLMs {

    /**
     * Single instance of the class
     * @var Simple_Content_Analyzer_For_LLMs
     */
    private static $instance = null;

    /**
     * Plugin settings handler
     * @var SCAFLLM_Settings
     */
    private $settings;

    /**
     * API Manager for LLM providers
     * @var SCAFLLM_API_Manager
     */
    private $api_manager;

    /**
     * Editor integration handler
     * @var SCAFLLM_Editor_Integration
     */
    private $editor_integration;

    /**
     * Abilities API handler
     * @var SCAFLLM_Abilities_Handler
     */
    private $abilities_handler;

    /**
     * Get singleton instance
     *
     * @return Simple_Content_Analyzer_For_LLMs
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor - Initialize plugin components
     *
     * Security Review:
     * - Private constructor prevents direct instantiation
     * - All hooks use proper WordPress APIs
     * - No user input processed in constructor
     */
    private function __construct() {
        // Load dependencies
        $this->load_dependencies();

        // Initialize components
        $this->init_components();

        // Register hooks
        $this->register_hooks();

        // Load text domain for translations
        add_action('init', array($this, 'load_textdomain'));
    }

    /**
     * Load required files and classes
     *
     * QA Test: Verify all required files exist and load without errors
     * Security: No user input in file paths, all paths hardcoded
     */
    private function load_dependencies() {
        // Load interfaces
        require_once SCAFLLM_PLUGIN_DIR . 'inc/interfaces/interface-llm-provider.php';

        // Load core classes
        require_once SCAFLLM_PLUGIN_DIR . 'inc/classes/class-settings.php';
        require_once SCAFLLM_PLUGIN_DIR . 'inc/classes/class-api-manager.php';
        require_once SCAFLLM_PLUGIN_DIR . 'inc/classes/class-editor-integration.php';
        require_once SCAFLLM_PLUGIN_DIR . 'inc/classes/class-abilities-handler.php';
        require_once SCAFLLM_PLUGIN_DIR . 'inc/classes/class-ajax-handler.php';
        require_once SCAFLLM_PLUGIN_DIR . 'inc/classes/class-security.php';

        // Load LLM provider classes
        $provider_files = array(
            'class-provider-base.php',
            'class-openai-provider.php',
            'class-anthropic-provider.php',
            'class-perplexity-provider.php',
            'class-gemini-provider.php',
        );

        foreach ($provider_files as $file) {
            $file_path = SCAFLLM_PLUGIN_DIR . 'inc/classes/providers/' . $file;
            if (file_exists($file_path)) {
                require_once $file_path;
            }
        }
    }

    /**
     * Initialize plugin components
     *
     * QA Test: Verify each component initializes without errors
     * Security: Components use proper capability checks
     */
    private function init_components() {
        // Initialize security component first
        SCAFLLM_Security::init();

        // Initialize settings handler
        $this->settings = new SCAFLLM_Settings();

        // Initialize API manager with settings
        $this->api_manager = new SCAFLLM_API_Manager($this->settings);

        // Initialize editor integration
        $this->editor_integration = new SCAFLLM_Editor_Integration($this->api_manager);

        // Initialize Abilities API handler
        $this->abilities_handler = new SCAFLLM_Abilities_Handler($this->api_manager);

        // Initialize AJAX handler
        new SCAFLLM_Ajax_Handler($this->api_manager);
    }

    /**
     * Register WordPress hooks and filters
     *
     * QA Test: Verify all hooks fire at correct times
     * Security: All admin hooks check capabilities
     */
    private function register_hooks() {
        // Activation/Deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Admin scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        // Editor scripts and styles (Gutenberg)
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));

        // REST API endpoints
        add_action('rest_api_init', array($this, 'register_rest_routes'));
    }

    /**
     * Load plugin text domain for translations
     *
     * QA Test: Verify translations load from correct directory
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'simple-content-analyzer-for-llms',
            false,
            dirname(SCAFLLM_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Enqueue admin scripts and styles
     *
     * @param string $hook Current admin page hook
     *
     * QA Test: Verify assets only load on appropriate admin pages
     * Security: All scripts use proper nonces
     */
    public function enqueue_admin_assets($hook) {
        // Only load on post editor and settings pages
        if (!in_array($hook, array('post.php', 'post-new.php', 'settings_page_scafllm-settings'), true)) {
            return;
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Enqueue styles based on page
        if ($hook === 'settings_page_scafllm-settings') {
            wp_enqueue_style(
                'scafllm-admin-settings',
                SCAFLLM_PLUGIN_URL . 'assets/css/admin-settings.css',
                array(),
                SCAFLLM_VERSION
            );
        } else {
            wp_enqueue_style(
                'scafllm-classic-editor',
                SCAFLLM_PLUGIN_URL . 'assets/css/classic-editor.css',
                array(),
                SCAFLLM_VERSION
            );
        }

        // Enqueue admin settings script
        if ($hook === 'settings_page_scafllm-settings') {
            wp_enqueue_script(
                'scafllm-admin-settings',
                SCAFLLM_PLUGIN_URL . 'assets/js/admin-settings.js',
                array('jquery'),
                SCAFLLM_VERSION,
                true
            );

            // Localize script with admin data
            wp_localize_script('scafllm-admin-settings', 'scafllmAdmin', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('scafllm_admin_nonce'),
                'strings' => array(
                    'testing' => __('Testing...', 'simple-content-analyzer-for-llms'),
                    'show' => __('Show', 'simple-content-analyzer-for-llms'),
                    'hide' => __('Hide', 'simple-content-analyzer-for-llms'),
                    'noApiKey' => __('Please enter an API key first.', 'simple-content-analyzer-for-llms'),
                    'connectionFailed' => __('Connection failed.', 'simple-content-analyzer-for-llms'),
                    'connectionError' => __('Connection error. Please try again.', 'simple-content-analyzer-for-llms'),
                    'notConfigured' => __('Not configured', 'simple-content-analyzer-for-llms'),
                    'errorFetchingKey' => __('Error fetching API key.', 'simple-content-analyzer-for-llms'),
                    'apiKeyRequired' => __('API key is required for the selected provider.', 'simple-content-analyzer-for-llms'),
                    'analysisTypeRequired' => __('At least one analysis type must be selected.', 'simple-content-analyzer-for-llms'),
                    'invalidRateLimit' => __('Rate limit must be between 1 and 1000 requests per hour.', 'simple-content-analyzer-for-llms'),
                    'invalidContentLength' => __('Content length must be between 1000 and 100000 characters.', 'simple-content-analyzer-for-llms'),
                    'dismiss' => __('Dismiss this notice.', 'simple-content-analyzer-for-llms'),
                )
            ));
        }

        // Enqueue scripts for Classic Editor
        if (!$this->is_block_editor() && in_array($hook, array('post.php', 'post-new.php'), true)) {
            wp_enqueue_script(
                'scafllm-classic-editor',
                SCAFLLM_PLUGIN_URL . 'assets/js/classic-editor.js',
                array('jquery'),
                SCAFLLM_VERSION,
                true
            );

            // Localize script with security nonce
            wp_localize_script('scafllm-classic-editor', 'scafllmClassicEditor', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('scafllm_ajax_nonce'),
                'postId' => get_the_ID(),
                'strings' => array(
                    'analyzing' => __('Analyzing content...', 'simple-content-analyzer-for-llms'),
                    'assessButton' => __('Assess for LLM', 'simple-content-analyzer-for-llms'),
                    'error' => __('An error occurred. Please try again.', 'simple-content-analyzer-for-llms'),
                    'noContent' => __('No content to analyze. Please add some content to your post.', 'simple-content-analyzer-for-llms'),
                    'showChat' => __('Show Chat', 'simple-content-analyzer-for-llms'),
                    'hideChat' => __('Hide Chat', 'simple-content-analyzer-for-llms'),
                )
            ));
        }
    }

    /**
     * Enqueue Gutenberg block editor assets
     *
     * QA Test: Verify blocks register correctly in Gutenberg
     * Security: Scripts use wp_localize_script for data passing
     */
    public function enqueue_block_editor_assets() {
        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Register block editor script
        wp_enqueue_script(
            'scafllm-gutenberg-sidebar',
            SCAFLLM_PLUGIN_URL . 'assets/js/gutenberg-sidebar.js',
            array('wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n'),
            SCAFLLM_VERSION,
            true
        );

        // Register block editor styles
        wp_enqueue_style(
            'scafllm-gutenberg-sidebar',
            SCAFLLM_PLUGIN_URL . 'assets/css/gutenberg-sidebar.css',
            array('wp-edit-blocks'),
            SCAFLLM_VERSION
        );

        // Localize script with REST API settings and nonce
        wp_localize_script('scafllm-gutenberg-sidebar', 'scafllm_block_editor', array(
            'api_url' => home_url('/wp-json/scafllm/v1/'),
            'nonce' => wp_create_nonce('wp_rest'),
            'current_provider' => $this->settings->get_option('provider', 'openai'),
            'strings' => array(
                'panel_title' => __('Simple Content Analyzer for LLMs', 'simple-content-analyzer-for-llms'),
                'assess_button' => __('Assess for LLM', 'simple-content-analyzer-for-llms'),
                'chat_placeholder' => __('Ask about your content...', 'simple-content-analyzer-for-llms'),
            )
        ));
    }

    /**
     * Register REST API routes
     *
     * QA Test: Verify all endpoints respond correctly
     * Security: All endpoints require authentication and nonce
     */
    public function register_rest_routes() {
        register_rest_route('scafllm/v1', '/analyze', array(
            'methods' => 'POST',
            'callback' => array($this->api_manager, 'handle_analysis_request'),
            'permission_callback' => array($this, 'rest_permission_check'),
            'args' => array(
                'content' => array(
                    'required' => true,
                    'sanitize_callback' => 'wp_kses_post',
                ),
                'analysis_type' => array(
                    'required' => false,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ));

        register_rest_route('scafllm/v1', '/chat', array(
            'methods' => 'POST',
            'callback' => array($this->abilities_handler, 'handle_chat_request'),
            'permission_callback' => array($this, 'rest_permission_check'),
            'args' => array(
                'message' => array(
                    'required' => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'context' => array(
                    'required' => false,
                    'sanitize_callback' => 'wp_kses_post',
                ),
            ),
        ));
    }

    /**
     * Check REST API permissions
     *
     * @return bool Whether user has permission
     *
     * Security: Validates nonce and user capabilities
     */
    public function rest_permission_check() {
        // Verify nonce
        $nonce = isset($_SERVER['HTTP_X_WP_NONCE']) ? $_SERVER['HTTP_X_WP_NONCE'] : '';
        if (!wp_verify_nonce($nonce, 'wp_rest')) {
            return false;
        }

        // Check user capability
        return current_user_can('edit_posts');
    }

    /**
     * Check if block editor is active
     *
     * @return bool Whether block editor is active
     */
    private function is_block_editor() {
        if (function_exists('wp_is_block_editor')) {
            return wp_is_block_editor();
        }

        if (function_exists('is_gutenberg_page')) {
            return is_gutenberg_page();
        }

        return false;
    }

    /**
     * Plugin activation handler
     *
     * QA Test: Verify database tables and options are created
     * Security: No user input processed during activation
     */
    public function activate() {
        // Set default options
        $default_options = array(
            'provider' => 'openai',
            'enable_chat' => true,
            'enable_abilities' => true,
            'analysis_types' => array('readability', 'indexability', 'improvements', 'cross_post'),
        );

        foreach ($default_options as $key => $value) {
            if (get_option('scafllm_' . $key) === false) {
                add_option('scafllm_' . $key, $value);
            }
        }

        // Create database tables if needed
        $this->create_database_tables();

        // Flush rewrite rules for REST API
        flush_rewrite_rules();
    }

    /**
     * Create database tables for storing analysis history
     *
     * QA Test: Verify tables are created with correct schema
     * Security: Uses WordPress database API with proper prefixing
     */
    private function create_database_tables() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'scafllm_analysis_history';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            post_id bigint(20) NOT NULL,
            user_id bigint(20) NOT NULL,
            provider varchar(50) NOT NULL,
            analysis_type varchar(50) NOT NULL,
            request text NOT NULL,
            response text NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY user_id (user_id),
            KEY provider (provider),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Plugin deactivation handler
     *
     * QA Test: Verify cleanup operations complete successfully
     */
    public function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Get plugin settings instance
     *
     * @return SCAFLLM_Settings
     */
    public function get_settings() {
        return $this->settings;
    }

    /**
     * Get API manager instance
     *
     * @return SCAFLLM_API_Manager
     */
    public function get_api_manager() {
        return $this->api_manager;
    }
}

// Initialize plugin
Simple_Content_Analyzer_For_LLMs::get_instance();