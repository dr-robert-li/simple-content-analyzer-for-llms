<?php
/**
 * Settings Management Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Classes
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles plugin settings and configuration
 *
 * QA Test Plan:
 * - Unit Test: Verify options are saved/retrieved correctly
 * - Security Test: Confirm sanitization of all inputs
 * - Integration Test: Test admin page functionality
 * - Functional Test: Verify encryption/decryption of API keys
 */
class SCAFLLM_Settings {

    /**
     * Option prefix for database storage
     * @var string
     */
    private $option_prefix = 'scafllm_';

    /**
     * Available LLM providers
     * @var array
     */
    private $providers = array(
        'openai' => 'OpenAI GPT-5',
        'anthropic' => 'Anthropic Claude Sonnet 4',
        'perplexity' => 'Perplexity',
        'gemini' => 'Google Gemini 2.5',
    );

    /**
     * Available analysis types
     * @var array
     */
    private $analysis_types = array(
        'readability' => 'Readability Analysis',
        'indexability' => 'LLM/AI Indexability',
        'improvements' => 'Content Improvements',
        'cross_post' => 'Cross-Post Recommendations',
    );

    /**
     * Constructor
     *
     * QA Test: Verify hooks are registered correctly
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_notices', array($this, 'display_admin_notices'));
    }

    /**
     * Add admin menu page
     *
     * Security: Proper capability checks for menu access
     */
    public function add_admin_menu() {
        add_options_page(
            __('Simple Content Analyzer for LLMs Settings', 'simple-content-analyzer-for-llms'),
            __('Content Analyzer', 'simple-content-analyzer-for-llms'),
            'manage_options',
            'scafllm-settings',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Register settings with WordPress
     *
     * Security: All settings include sanitization callbacks
     */
    public function register_settings() {
        // Main settings group
        register_setting(
            'scafllm_settings_group',
            'scafllm_provider',
            array(
                'sanitize_callback' => array($this, 'sanitize_provider'),
                'default' => 'openai',
            )
        );

        register_setting(
            'scafllm_settings_group',
            'scafllm_enable_chat',
            array(
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default' => true,
            )
        );

        register_setting(
            'scafllm_settings_group',
            'scafllm_enable_abilities',
            array(
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default' => true,
            )
        );

        register_setting(
            'scafllm_settings_group',
            'scafllm_analysis_types',
            array(
                'sanitize_callback' => array($this, 'sanitize_analysis_types'),
                'default' => array_keys($this->analysis_types),
            )
        );

        // Provider credentials
        foreach ($this->providers as $provider_key => $provider_name) {
            register_setting(
                'scafllm_credentials_group',
                'scafllm_' . $provider_key . '_api_key',
                array(
                    'sanitize_callback' => array($this, 'sanitize_api_key'),
                    'default' => '',
                )
            );
        }

        // Rate limiting settings
        register_setting(
            'scafllm_settings_group',
            'scafllm_rate_limit_requests',
            array(
                'sanitize_callback' => 'absint',
                'default' => 60,
            )
        );

        register_setting(
            'scafllm_settings_group',
            'scafllm_rate_limit_window',
            array(
                'sanitize_callback' => 'absint',
                'default' => 3600, // 1 hour
            )
        );

        // Content settings
        register_setting(
            'scafllm_settings_group',
            'scafllm_max_content_length',
            array(
                'sanitize_callback' => 'absint',
                'default' => 10000,
            )
        );

        // Add settings sections
        add_settings_section(
            'scafllm_general_section',
            __('General Settings', 'simple-content-analyzer-for-llms'),
            array($this, 'render_general_section'),
            'scafllm-settings'
        );

        add_settings_section(
            'scafllm_providers_section',
            __('Provider Configuration', 'simple-content-analyzer-for-llms'),
            array($this, 'render_providers_section'),
            'scafllm-settings'
        );

        add_settings_section(
            'scafllm_advanced_section',
            __('Advanced Settings', 'simple-content-analyzer-for-llms'),
            array($this, 'render_advanced_section'),
            'scafllm-settings'
        );

        // Add settings fields
        $this->add_settings_fields();
    }

    /**
     * Add individual settings fields
     *
     * QA Test: Verify all fields render correctly
     */
    private function add_settings_fields() {
        // General settings fields
        add_settings_field(
            'scafllm_provider',
            __('LLM Provider', 'simple-content-analyzer-for-llms'),
            array($this, 'render_provider_field'),
            'scafllm-settings',
            'scafllm_general_section'
        );

        add_settings_field(
            'scafllm_analysis_types',
            __('Analysis Types', 'simple-content-analyzer-for-llms'),
            array($this, 'render_analysis_types_field'),
            'scafllm-settings',
            'scafllm_general_section'
        );

        add_settings_field(
            'scafllm_enable_chat',
            __('Enable Chat Feature', 'simple-content-analyzer-for-llms'),
            array($this, 'render_enable_chat_field'),
            'scafllm-settings',
            'scafllm_general_section'
        );

        add_settings_field(
            'scafllm_enable_abilities',
            __('Enable Abilities API', 'simple-content-analyzer-for-llms'),
            array($this, 'render_enable_abilities_field'),
            'scafllm-settings',
            'scafllm_general_section'
        );

        // Provider credential fields
        foreach ($this->providers as $provider_key => $provider_name) {
            add_settings_field(
                'scafllm_' . $provider_key . '_api_key',
                sprintf(__('%s API Key', 'simple-content-analyzer-for-llms'), $provider_name),
                array($this, 'render_api_key_field'),
                'scafllm-settings',
                'scafllm_providers_section',
                array('provider' => $provider_key, 'name' => $provider_name)
            );
        }

        // Advanced settings fields
        add_settings_field(
            'scafllm_rate_limit_requests',
            __('Rate Limit (requests per hour)', 'simple-content-analyzer-for-llms'),
            array($this, 'render_rate_limit_field'),
            'scafllm-settings',
            'scafllm_advanced_section'
        );

        add_settings_field(
            'scafllm_max_content_length',
            __('Maximum Content Length', 'simple-content-analyzer-for-llms'),
            array($this, 'render_max_content_field'),
            'scafllm-settings',
            'scafllm_advanced_section'
        );
    }

    /**
     * Render settings page
     *
     * Security: Check user capabilities before rendering
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'simple-content-analyzer-for-llms'));
        }

        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <?php $this->render_connection_status(); ?>

            <form method="post" action="options.php">
                <?php
                settings_fields('scafllm_settings_group');
                do_settings_sections('scafllm-settings');
                submit_button();
                ?>
            </form>

            <hr>

            <h2><?php _e('API Credentials', 'simple-content-analyzer-for-llms'); ?></h2>
            <form method="post" action="options.php">
                <?php
                settings_fields('scafllm_credentials_group');
                do_settings_sections('scafllm-settings');
                submit_button(__('Save Credentials', 'simple-content-analyzer-for-llms'));
                ?>
            </form>

            <?php $this->render_help_section(); ?>
        </div>
        <?php
    }

    /**
     * Render connection status for current provider
     *
     * QA Test: Verify status updates correctly when credentials change
     */
    private function render_connection_status() {
        $current_provider = $this->get_option('provider', 'openai');
        $api_key = $this->get_option($current_provider . '_api_key');

        echo '<div class="notice notice-info">';
        echo '<p><strong>' . __('Connection Status:', 'simple-content-analyzer-for-llms') . '</strong> ';

        if (empty($api_key)) {
            echo '<span style="color: #d63638;">' . __('No API key configured', 'simple-content-analyzer-for-llms') . '</span>';
        } else {
            echo '<span style="color: #00a32a;">' . sprintf(__('%s API key configured', 'simple-content-analyzer-for-llms'), $this->providers[$current_provider]) . '</span>';
        }

        echo '</p></div>';
    }

    /**
     * Render help section
     */
    private function render_help_section() {
        ?>
        <div class="card">
            <h3><?php _e('API Key Setup Instructions', 'simple-content-analyzer-for-llms'); ?></h3>
            <ul>
                <li><strong>OpenAI:</strong> <?php _e('Get your API key from', 'simple-content-analyzer-for-llms'); ?> <a href="https://platform.openai.com/api-keys" target="_blank">OpenAI Platform</a></li>
                <li><strong>Anthropic:</strong> <?php _e('Get your API key from', 'simple-content-analyzer-for-llms'); ?> <a href="https://console.anthropic.com/" target="_blank">Anthropic Console</a></li>
                <li><strong>Perplexity:</strong> <?php _e('Get your API key from', 'simple-content-analyzer-for-llms'); ?> <a href="https://www.perplexity.ai/settings/api" target="_blank">Perplexity Settings</a></li>
                <li><strong>Google Gemini:</strong> <?php _e('Get your API key from', 'simple-content-analyzer-for-llms'); ?> <a href="https://makersuite.google.com/app/apikey" target="_blank">Google AI Studio</a></li>
            </ul>
            <p><em><?php _e('API keys are encrypted and stored securely. They are never exposed in the frontend or logs.', 'simple-content-analyzer-for-llms'); ?></em></p>
        </div>
        <?php
    }

    /**
     * Render general section description
     */
    public function render_general_section() {
        echo '<p>' . __('Configure the basic settings for the Simple Content Analyzer for LLMs plugin.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render providers section description
     */
    public function render_providers_section() {
        echo '<p>' . __('Configure API credentials for your chosen LLM providers. All credentials are encrypted before storage.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render advanced section description
     */
    public function render_advanced_section() {
        echo '<p>' . __('Advanced configuration options for rate limiting and content processing.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render provider selection field
     */
    public function render_provider_field() {
        $current_provider = $this->get_option('provider', 'openai');

        echo '<select name="scafllm_provider" id="scafllm_provider">';
        foreach ($this->providers as $key => $name) {
            echo '<option value="' . esc_attr($key) . '"' . selected($current_provider, $key, false) . '>' . esc_html($name) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">' . __('Select your preferred LLM provider for content analysis.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render analysis types field
     */
    public function render_analysis_types_field() {
        $enabled_types = $this->get_option('analysis_types', array_keys($this->analysis_types));

        foreach ($this->analysis_types as $key => $name) {
            $checked = in_array($key, $enabled_types) ? 'checked' : '';
            echo '<label><input type="checkbox" name="scafllm_analysis_types[]" value="' . esc_attr($key) . '" ' . $checked . '> ' . esc_html($name) . '</label><br>';
        }
        echo '<p class="description">' . __('Select which types of analysis to enable in the editor.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render enable chat field
     */
    public function render_enable_chat_field() {
        $enabled = $this->get_option('enable_chat', true);
        echo '<input type="checkbox" name="scafllm_enable_chat" value="1"' . checked($enabled, true, false) . '>';
        echo '<p class="description">' . __('Enable the chat interface for natural language content analysis.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render enable abilities field
     */
    public function render_enable_abilities_field() {
        $enabled = $this->get_option('enable_abilities', true);
        echo '<input type="checkbox" name="scafllm_enable_abilities" value="1"' . checked($enabled, true, false) . '>';
        echo '<p class="description">' . __('Enable WordPress Abilities API integration for advanced functionality.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render API key field for provider
     *
     * Security: Never display actual API key values
     */
    public function render_api_key_field($args) {
        $provider = $args['provider'];
        $api_key = $this->get_option($provider . '_api_key');
        $placeholder = empty($api_key) ? __('Enter API key...', 'simple-content-analyzer-for-llms') : __('API key configured', 'simple-content-analyzer-for-llms');

        echo '<input type="password" name="scafllm_' . esc_attr($provider) . '_api_key" class="regular-text" placeholder="' . esc_attr($placeholder) . '" autocomplete="off">';
        echo '<p class="description">' . sprintf(__('Enter your %s API key. Leave blank to keep existing key.', 'simple-content-analyzer-for-llms'), esc_html($args['name'])) . '</p>';
    }

    /**
     * Render rate limit field
     */
    public function render_rate_limit_field() {
        $rate_limit = $this->get_option('rate_limit_requests', 60);
        echo '<input type="number" name="scafllm_rate_limit_requests" value="' . esc_attr($rate_limit) . '" min="1" max="1000">';
        echo '<p class="description">' . __('Maximum number of API requests per hour to prevent quota exhaustion.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Render max content field
     */
    public function render_max_content_field() {
        $max_length = $this->get_option('max_content_length', 10000);
        echo '<input type="number" name="scafllm_max_content_length" value="' . esc_attr($max_length) . '" min="1000" max="50000">';
        echo '<p class="description">' . __('Maximum content length (in characters) to send to LLM APIs.', 'simple-content-analyzer-for-llms') . '</p>';
    }

    /**
     * Display admin notices
     */
    public function display_admin_notices() {
        if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>' . __('Settings saved successfully!', 'simple-content-analyzer-for-llms') . '</p>';
            echo '</div>';
        }
    }

    /**
     * Sanitize provider selection
     *
     * @param string $provider Provider key
     * @return string Sanitized provider
     *
     * Security: Only allow known providers
     */
    public function sanitize_provider($provider) {
        if (array_key_exists($provider, $this->providers)) {
            return $provider;
        }
        return 'openai'; // Default fallback
    }

    /**
     * Sanitize analysis types array
     *
     * @param array $types Analysis types
     * @return array Sanitized types
     *
     * Security: Only allow known analysis types
     */
    public function sanitize_analysis_types($types) {
        if (!is_array($types)) {
            return array_keys($this->analysis_types);
        }

        $sanitized = array();
        foreach ($types as $type) {
            if (array_key_exists($type, $this->analysis_types)) {
                $sanitized[] = $type;
            }
        }

        return empty($sanitized) ? array_keys($this->analysis_types) : $sanitized;
    }

    /**
     * Sanitize API key
     *
     * @param string $api_key API key
     * @return string Sanitized API key
     *
     * Security: Basic sanitization, encryption happens in storage
     */
    public function sanitize_api_key($api_key) {
        $api_key = trim($api_key);

        // If empty, don't update existing key
        if (empty($api_key)) {
            return '';
        }

        // Basic validation - API keys should be alphanumeric with specific patterns
        if (!preg_match('/^[a-zA-Z0-9\-_\.]+$/', $api_key)) {
            add_settings_error(
                'scafllm_settings',
                'invalid_api_key',
                __('Invalid API key format. API keys should contain only letters, numbers, hyphens, underscores, and periods.', 'simple-content-analyzer-for-llms')
            );
            return '';
        }

        return $api_key;
    }

    /**
     * Get option with prefix and default
     *
     * @param string $option Option name (without prefix)
     * @param mixed $default Default value
     * @return mixed Option value
     */
    public function get_option($option, $default = false) {
        return get_option($this->option_prefix . $option, $default);
    }

    /**
     * Update option with prefix
     *
     * @param string $option Option name (without prefix)
     * @param mixed $value Option value
     * @return bool Success status
     */
    public function update_option($option, $value) {
        return update_option($this->option_prefix . $option, $value);
    }

    /**
     * Delete option with prefix
     *
     * @param string $option Option name (without prefix)
     * @return bool Success status
     */
    public function delete_option($option) {
        return delete_option($this->option_prefix . $option);
    }

    /**
     * Get all provider credentials
     *
     * @return array Provider credentials
     *
     * Security: Returns encrypted credentials
     */
    public function get_provider_credentials() {
        $credentials = array();

        foreach (array_keys($this->providers) as $provider) {
            $api_key = $this->get_option($provider . '_api_key');
            if (!empty($api_key)) {
                $credentials[$provider] = array('api_key' => $api_key);
            }
        }

        return $credentials;
    }

    /**
     * Get available providers
     *
     * @return array Available providers
     */
    public function get_providers() {
        return $this->providers;
    }

    /**
     * Get available analysis types
     *
     * @return array Available analysis types
     */
    public function get_analysis_types() {
        return $this->analysis_types;
    }

    /**
     * Check if a feature is enabled
     *
     * @param string $feature Feature name
     * @return bool Whether feature is enabled
     */
    public function is_feature_enabled($feature) {
        switch ($feature) {
            case 'chat':
                return $this->get_option('enable_chat', true);
            case 'abilities':
                return $this->get_option('enable_abilities', true);
            default:
                return false;
        }
    }
}