<?php
/**
 * Admin Settings Page Template
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Templates
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$settings = get_option('scafllm_settings', array());
$current_provider = $settings['provider'] ?? 'openai';
$enable_chat = $settings['enable_chat'] ?? true;
$enable_abilities = $settings['enable_abilities'] ?? true;
$analysis_types = $settings['analysis_types'] ?? array('readability', 'indexability', 'improvements', 'cross_post');
?>

<div class="wrap scafllm-admin-settings">
    <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

    <?php if (isset($_GET['settings-updated']) && $_GET['settings-updated']): ?>
        <div class="notice notice-success is-dismissible">
            <p><?php _e('Settings saved successfully!', 'simple-content-analyzer-for-llms'); ?></p>
        </div>
    <?php endif; ?>

    <div class="scafllm-admin-container">
        <div class="scafllm-admin-main">
            <form method="post" action="options.php" id="scafllm-settings-form">
                <?php
                settings_fields('scafllm_settings_group');
                do_settings_sections('scafllm_settings_group');
                ?>

                <!-- Provider Configuration -->
                <div class="postbox">
                    <div class="postbox-header">
                        <h2 class="hndle"><?php _e('LLM Provider Configuration', 'simple-content-analyzer-for-llms'); ?></h2>
                    </div>
                    <div class="inside">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="scafllm_provider"><?php _e('Active Provider', 'simple-content-analyzer-for-llms'); ?></label>
                                </th>
                                <td>
                                    <select id="scafllm_provider" name="scafllm_settings[provider]" class="regular-text">
                                        <option value="openai" <?php selected($current_provider, 'openai'); ?>>
                                            <?php _e('OpenAI (GPT-5)', 'simple-content-analyzer-for-llms'); ?>
                                        </option>
                                        <option value="anthropic" <?php selected($current_provider, 'anthropic'); ?>>
                                            <?php _e('Anthropic (Claude Sonnet 4)', 'simple-content-analyzer-for-llms'); ?>
                                        </option>
                                        <option value="perplexity" <?php selected($current_provider, 'perplexity'); ?>>
                                            <?php _e('Perplexity AI', 'simple-content-analyzer-for-llms'); ?>
                                        </option>
                                        <option value="gemini" <?php selected($current_provider, 'gemini'); ?>>
                                            <?php _e('Google Gemini 2.5', 'simple-content-analyzer-for-llms'); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php _e('Select your preferred LLM provider for content analysis.', 'simple-content-analyzer-for-llms'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- API Keys Configuration -->
                <div class="postbox">
                    <div class="postbox-header">
                        <h2 class="hndle"><?php _e('API Keys', 'simple-content-analyzer-for-llms'); ?></h2>
                    </div>
                    <div class="inside">
                        <div class="scafllm-api-keys-section">
                            <p class="description">
                                <?php _e('Enter your API keys below. These are encrypted and stored securely.', 'simple-content-analyzer-for-llms'); ?>
                                <strong><?php _e('Never share your API keys or commit them to version control.', 'simple-content-analyzer-for-llms'); ?></strong>
                            </p>

                            <table class="form-table">
                                <tr class="scafllm-api-key-row" data-provider="openai">
                                    <th scope="row">
                                        <label for="scafllm_openai_api_key"><?php _e('OpenAI API Key', 'simple-content-analyzer-for-llms'); ?></label>
                                    </th>
                                    <td>
                                        <input type="password" id="scafllm_openai_api_key"
                                               name="scafllm_settings[openai_api_key]"
                                               value="<?php echo !empty($settings['openai_api_key']) ? '••••••••••••••••' : ''; ?>"
                                               class="regular-text scafllm-api-key-input" />
                                        <button type="button" class="button scafllm-toggle-api-key" data-target="scafllm_openai_api_key">
                                            <?php _e('Show', 'simple-content-analyzer-for-llms'); ?>
                                        </button>
                                        <p class="description">
                                            <?php printf(
                                                __('Get your API key from %s', 'simple-content-analyzer-for-llms'),
                                                '<a href="https://platform.openai.com/api-keys" target="_blank">OpenAI Platform</a>'
                                            ); ?>
                                        </p>
                                    </td>
                                </tr>

                                <tr class="scafllm-api-key-row" data-provider="anthropic">
                                    <th scope="row">
                                        <label for="scafllm_anthropic_api_key"><?php _e('Anthropic API Key', 'simple-content-analyzer-for-llms'); ?></label>
                                    </th>
                                    <td>
                                        <input type="password" id="scafllm_anthropic_api_key"
                                               name="scafllm_settings[anthropic_api_key]"
                                               value="<?php echo !empty($settings['anthropic_api_key']) ? '••••••••••••••••' : ''; ?>"
                                               class="regular-text scafllm-api-key-input" />
                                        <button type="button" class="button scafllm-toggle-api-key" data-target="scafllm_anthropic_api_key">
                                            <?php _e('Show', 'simple-content-analyzer-for-llms'); ?>
                                        </button>
                                        <p class="description">
                                            <?php printf(
                                                __('Get your API key from %s', 'simple-content-analyzer-for-llms'),
                                                '<a href="https://console.anthropic.com/" target="_blank">Anthropic Console</a>'
                                            ); ?>
                                        </p>
                                    </td>
                                </tr>

                                <tr class="scafllm-api-key-row" data-provider="perplexity">
                                    <th scope="row">
                                        <label for="scafllm_perplexity_api_key"><?php _e('Perplexity API Key', 'simple-content-analyzer-for-llms'); ?></label>
                                    </th>
                                    <td>
                                        <input type="password" id="scafllm_perplexity_api_key"
                                               name="scafllm_settings[perplexity_api_key]"
                                               value="<?php echo !empty($settings['perplexity_api_key']) ? '••••••••••••••••' : ''; ?>"
                                               class="regular-text scafllm-api-key-input" />
                                        <button type="button" class="button scafllm-toggle-api-key" data-target="scafllm_perplexity_api_key">
                                            <?php _e('Show', 'simple-content-analyzer-for-llms'); ?>
                                        </button>
                                        <p class="description">
                                            <?php printf(
                                                __('Get your API key from %s', 'simple-content-analyzer-for-llms'),
                                                '<a href="https://www.perplexity.ai/settings/api" target="_blank">Perplexity AI</a>'
                                            ); ?>
                                        </p>
                                    </td>
                                </tr>

                                <tr class="scafllm-api-key-row" data-provider="gemini">
                                    <th scope="row">
                                        <label for="scafllm_gemini_api_key"><?php _e('Google Gemini API Key', 'simple-content-analyzer-for-llms'); ?></label>
                                    </th>
                                    <td>
                                        <input type="password" id="scafllm_gemini_api_key"
                                               name="scafllm_settings[gemini_api_key]"
                                               value="<?php echo !empty($settings['gemini_api_key']) ? '••••••••••••••••' : ''; ?>"
                                               class="regular-text scafllm-api-key-input" />
                                        <button type="button" class="button scafllm-toggle-api-key" data-target="scafllm_gemini_api_key">
                                            <?php _e('Show', 'simple-content-analyzer-for-llms'); ?>
                                        </button>
                                        <p class="description">
                                            <?php printf(
                                                __('Get your API key from %s', 'simple-content-analyzer-for-llms'),
                                                '<a href="https://aistudio.google.com/app/apikey" target="_blank">Google AI Studio</a>'
                                            ); ?>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Feature Configuration -->
                <div class="postbox">
                    <div class="postbox-header">
                        <h2 class="hndle"><?php _e('Feature Configuration', 'simple-content-analyzer-for-llms'); ?></h2>
                    </div>
                    <div class="inside">
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Analysis Types', 'simple-content-analyzer-for-llms'); ?></th>
                                <td>
                                    <fieldset>
                                        <legend class="screen-reader-text">
                                            <span><?php _e('Available Analysis Types', 'simple-content-analyzer-for-llms'); ?></span>
                                        </legend>

                                        <label for="scafllm_analysis_readability">
                                            <input type="checkbox" id="scafllm_analysis_readability"
                                                   name="scafllm_settings[analysis_types][]"
                                                   value="readability"
                                                   <?php checked(in_array('readability', $analysis_types)); ?> />
                                            <?php _e('Readability Analysis', 'simple-content-analyzer-for-llms'); ?>
                                        </label><br>

                                        <label for="scafllm_analysis_indexability">
                                            <input type="checkbox" id="scafllm_analysis_indexability"
                                                   name="scafllm_settings[analysis_types][]"
                                                   value="indexability"
                                                   <?php checked(in_array('indexability', $analysis_types)); ?> />
                                            <?php _e('LLM Indexability (AI Search)', 'simple-content-analyzer-for-llms'); ?>
                                        </label><br>

                                        <label for="scafllm_analysis_improvements">
                                            <input type="checkbox" id="scafllm_analysis_improvements"
                                                   name="scafllm_settings[analysis_types][]"
                                                   value="improvements"
                                                   <?php checked(in_array('improvements', $analysis_types)); ?> />
                                            <?php _e('Content Improvements', 'simple-content-analyzer-for-llms'); ?>
                                        </label><br>

                                        <label for="scafllm_analysis_cross_post">
                                            <input type="checkbox" id="scafllm_analysis_cross_post"
                                                   name="scafllm_settings[analysis_types][]"
                                                   value="cross_post"
                                                   <?php checked(in_array('cross_post', $analysis_types)); ?> />
                                            <?php _e('Cross-post Recommendations', 'simple-content-analyzer-for-llms'); ?>
                                        </label><br>
                                    </fieldset>
                                    <p class="description">
                                        <?php _e('Select which analysis types to make available in the editor.', 'simple-content-analyzer-for-llms'); ?>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row"><?php _e('Chat Feature', 'simple-content-analyzer-for-llms'); ?></th>
                                <td>
                                    <label for="scafllm_enable_chat">
                                        <input type="checkbox" id="scafllm_enable_chat"
                                               name="scafllm_settings[enable_chat]"
                                               value="1"
                                               <?php checked($enable_chat); ?> />
                                        <?php _e('Enable AI Assistant Chat', 'simple-content-analyzer-for-llms'); ?>
                                    </label>
                                    <p class="description">
                                        <?php _e('Allow natural language conversations with the AI assistant in the editor.', 'simple-content-analyzer-for-llms'); ?>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row"><?php _e('Abilities API', 'simple-content-analyzer-for-llms'); ?></th>
                                <td>
                                    <label for="scafllm_enable_abilities">
                                        <input type="checkbox" id="scafllm_enable_abilities"
                                               name="scafllm_settings[enable_abilities]"
                                               value="1"
                                               <?php checked($enable_abilities); ?> />
                                        <?php _e('Enable WordPress Abilities API Integration', 'simple-content-analyzer-for-llms'); ?>
                                    </label>
                                    <p class="description">
                                        <?php _e('Register content analysis abilities with WordPress for enhanced AI workflows.', 'simple-content-analyzer-for-llms'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- Rate Limiting Configuration -->
                <div class="postbox">
                    <div class="postbox-header">
                        <h2 class="hndle"><?php _e('Rate Limiting & Security', 'simple-content-analyzer-for-llms'); ?></h2>
                    </div>
                    <div class="inside">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="scafllm_rate_limit_requests"><?php _e('Requests per Hour', 'simple-content-analyzer-for-llms'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="scafllm_rate_limit_requests"
                                           name="scafllm_settings[rate_limit_requests]"
                                           value="<?php echo esc_attr($settings['rate_limit_requests'] ?? 60); ?>"
                                           min="1" max="1000" class="small-text" />
                                    <p class="description">
                                        <?php _e('Maximum API requests per user per hour. Helps prevent quota exhaustion.', 'simple-content-analyzer-for-llms'); ?>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label for="scafllm_max_content_length"><?php _e('Max Content Length', 'simple-content-analyzer-for-llms'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="scafllm_max_content_length"
                                           name="scafllm_settings[max_content_length]"
                                           value="<?php echo esc_attr($settings['max_content_length'] ?? 50000); ?>"
                                           min="1000" max="100000" class="small-text" />
                                    <span><?php _e('characters', 'simple-content-analyzer-for-llms'); ?></span>
                                    <p class="description">
                                        <?php _e('Maximum content length for analysis. Longer content will be truncated.', 'simple-content-analyzer-for-llms'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <?php submit_button(); ?>
            </form>
        </div>

        <!-- Sidebar -->
        <div class="scafllm-admin-sidebar">
            <!-- Connection Status -->
            <div class="postbox">
                <div class="postbox-header">
                    <h2 class="hndle"><?php _e('Connection Status', 'simple-content-analyzer-for-llms'); ?></h2>
                </div>
                <div class="inside">
                    <div id="scafllm-connection-status">
                        <div class="scafllm-status-indicator" data-status="loading">
                            <?php _e('Checking...', 'simple-content-analyzer-for-llms'); ?>
                        </div>
                    </div>
                    <button type="button" class="button" id="scafllm-test-connection">
                        <?php _e('Test Connection', 'simple-content-analyzer-for-llms'); ?>
                    </button>
                </div>
            </div>

            <!-- Usage Statistics -->
            <div class="postbox">
                <div class="postbox-header">
                    <h2 class="hndle"><?php _e('Usage Statistics', 'simple-content-analyzer-for-llms'); ?></h2>
                </div>
                <div class="inside">
                    <div id="scafllm-usage-stats">
                        <div class="scafllm-stat">
                            <span class="scafllm-stat-label"><?php _e('Today:', 'simple-content-analyzer-for-llms'); ?></span>
                            <span class="scafllm-stat-value" id="scafllm-usage-today">--</span>
                        </div>
                        <div class="scafllm-stat">
                            <span class="scafllm-stat-label"><?php _e('This Month:', 'simple-content-analyzer-for-llms'); ?></span>
                            <span class="scafllm-stat-value" id="scafllm-usage-month">--</span>
                        </div>
                        <div class="scafllm-stat">
                            <span class="scafllm-stat-label"><?php _e('Total:', 'simple-content-analyzer-for-llms'); ?></span>
                            <span class="scafllm-stat-value" id="scafllm-usage-total">--</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Help & Support -->
            <div class="postbox">
                <div class="postbox-header">
                    <h2 class="hndle"><?php _e('Help & Support', 'simple-content-analyzer-for-llms'); ?></h2>
                </div>
                <div class="inside">
                    <p><?php _e('Need help setting up the plugin?', 'simple-content-analyzer-for-llms'); ?></p>
                    <ul>
                        <li><a href="#" target="_blank"><?php _e('Documentation', 'simple-content-analyzer-for-llms'); ?></a></li>
                        <li><a href="#" target="_blank"><?php _e('API Setup Guide', 'simple-content-analyzer-for-llms'); ?></a></li>
                        <li><a href="#" target="_blank"><?php _e('Troubleshooting', 'simple-content-analyzer-for-llms'); ?></a></li>
                        <li><a href="#" target="_blank"><?php _e('Support Forum', 'simple-content-analyzer-for-llms'); ?></a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Test Connection Modal -->
<div id="scafllm-test-modal" class="scafllm-modal" style="display: none;">
    <div class="scafllm-modal-content">
        <div class="scafllm-modal-header">
            <h3><?php _e('Connection Test Results', 'simple-content-analyzer-for-llms'); ?></h3>
            <button type="button" class="scafllm-modal-close">&times;</button>
        </div>
        <div class="scafllm-modal-body">
            <div id="scafllm-test-results"></div>
        </div>
        <div class="scafllm-modal-footer">
            <button type="button" class="button" id="scafllm-close-modal">
                <?php _e('Close', 'simple-content-analyzer-for-llms'); ?>
            </button>
        </div>
    </div>
</div>