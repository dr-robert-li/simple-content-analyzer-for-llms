/**
 * Admin Settings Page JavaScript
 *
 * @package SimpleContentAnalyzerForLLMs
 */

(function($) {
    'use strict';

    // Plugin namespace
    window.SCAFLLM = window.SCAFLLM || {};

    /**
     * Admin Settings handler
     *
     * QA Test Plan:
     * - Unit Test: Verify all event handlers work correctly
     * - Integration Test: Test API connections and form validation
     * - UI Test: Verify responsive design and accessibility
     * - Security Test: Ensure no sensitive data is logged or exposed
     */
    SCAFLLM.AdminSettings = {

        /**
         * Initialize the admin settings page
         */
        init: function() {
            this.bindEvents();
            this.initProviderToggle();
            this.checkConnectionStatus();
            this.loadUsageStats();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Provider selection change
            $('#scafllm_provider').on('change', this.handleProviderChange.bind(this));

            // API key visibility toggle
            $('.scafllm-toggle-api-key').on('click', this.toggleApiKeyVisibility.bind(this));

            // Test connection
            $('#scafllm-test-connection').on('click', this.testConnection.bind(this));

            // Modal controls
            $('#scafllm-close-modal, .scafllm-modal-close').on('click', this.closeModal.bind(this));

            // Form submission validation
            $('#scafllm-settings-form').on('submit', this.validateForm.bind(this));

            // API key input changes
            $('.scafllm-api-key-input').on('input', this.handleApiKeyChange.bind(this));
        },

        /**
         * Initialize provider-specific UI toggles
         *
         * QA Test: Verify correct API key row visibility
         */
        initProviderToggle: function() {
            const currentProvider = $('#scafllm_provider').val();
            this.toggleApiKeyRows(currentProvider);
        },

        /**
         * Handle provider selection change
         *
         * @param {Event} e Change event
         */
        handleProviderChange: function(e) {
            const selectedProvider = $(e.target).val();
            this.toggleApiKeyRows(selectedProvider);
            this.checkConnectionStatus();
        },

        /**
         * Toggle API key row visibility based on selected provider
         *
         * @param {string} selectedProvider Currently selected provider
         *
         * Security: Only shows relevant API key fields
         */
        toggleApiKeyRows: function(selectedProvider) {
            $('.scafllm-api-key-row').each(function() {
                const provider = $(this).data('provider');
                if (provider === selectedProvider) {
                    $(this).show().find('input').prop('required', true);
                } else {
                    $(this).hide().find('input').prop('required', false);
                }
            });
        },

        /**
         * Toggle API key visibility
         *
         * @param {Event} e Click event
         *
         * Security: Shows actual API key temporarily for verification
         */
        toggleApiKeyVisibility: function(e) {
            e.preventDefault();

            const button = $(e.target);
            const targetId = button.data('target');
            const input = $('#' + targetId);
            const currentType = input.attr('type');

            if (currentType === 'password') {
                // Show the actual API key if it exists
                const provider = targetId.replace('scafllm_', '').replace('_api_key', '');
                this.fetchActualApiKey(provider, input, button);
            } else {
                // Hide the API key
                input.attr('type', 'password');
                input.val(input.val() ? '••••••••••••••••' : '');
                button.text(scafllmAdmin.strings.show);
            }
        },

        /**
         * Fetch actual API key for display
         *
         * @param {string} provider Provider name
         * @param {jQuery} input Input element
         * @param {jQuery} button Toggle button
         *
         * Security: API key is fetched securely and not logged
         */
        fetchActualApiKey: function(provider, input, button) {
            $.ajax({
                url: scafllmAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_get_api_key',
                    nonce: scafllmAdmin.nonce,
                    provider: provider
                },
                success: function(response) {
                    if (response.success && response.data.api_key) {
                        input.attr('type', 'text');
                        input.val(response.data.api_key);
                        button.text(scafllmAdmin.strings.hide);
                    } else {
                        this.showError(scafllmAdmin.strings.errorFetchingKey);
                    }
                }.bind(this),
                error: function() {
                    this.showError(scafllmAdmin.strings.errorFetchingKey);
                }.bind(this)
            });
        },

        /**
         * Handle API key input changes
         *
         * @param {Event} e Input event
         */
        handleApiKeyChange: function(e) {
            const input = $(e.target);
            const value = input.val();

            // If user is typing a new key, switch to text input
            if (value && value !== '••••••••••••••••') {
                input.attr('type', 'text');
                const button = $('.scafllm-toggle-api-key[data-target="' + input.attr('id') + '"]');
                button.text(scafllmAdmin.strings.hide);
            }
        },

        /**
         * Test connection to selected provider
         *
         * QA Test: Verify connection testing for all providers
         * Security Test: Ensure no API keys are logged during testing
         */
        testConnection: function(e) {
            e.preventDefault();

            const button = $(e.target);
            const originalText = button.text();

            button.prop('disabled', true).text(scafllmAdmin.strings.testing);

            const provider = $('#scafllm_provider').val();
            const apiKeyField = $('#scafllm_' + provider + '_api_key');
            const apiKey = apiKeyField.val();

            if (!apiKey || apiKey === '••••••••••••••••') {
                this.showTestResult('error', scafllmAdmin.strings.noApiKey);
                button.prop('disabled', false).text(originalText);
                return;
            }

            $.ajax({
                url: scafllmAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_test_connection',
                    nonce: scafllmAdmin.nonce,
                    provider: provider,
                    api_key: apiKey
                },
                success: function(response) {
                    if (response.success) {
                        this.showTestResult('success', response.data.message);
                        this.updateConnectionStatus('connected', provider);
                    } else {
                        this.showTestResult('error', response.data.message);
                        this.updateConnectionStatus('error', scafllmAdmin.strings.connectionFailed);
                    }
                }.bind(this),
                error: function(xhr) {
                    let message = scafllmAdmin.strings.connectionError;
                    if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                        message = xhr.responseJSON.data.message;
                    }
                    this.showTestResult('error', message);
                    this.updateConnectionStatus('error', scafllmAdmin.strings.connectionFailed);
                }.bind(this),
                complete: function() {
                    button.prop('disabled', false).text(originalText);
                }
            });
        },

        /**
         * Show connection test results in modal
         *
         * @param {string} type Result type (success, error)
         * @param {string} message Result message
         */
        showTestResult: function(type, message) {
            const resultDiv = $('#scafllm-test-results');
            const iconClass = type === 'success' ? 'dashicons-yes-alt' : 'dashicons-warning';
            const statusClass = type === 'success' ? 'scafllm-success' : 'scafllm-error';

            resultDiv.html(`
                <div class="scafllm-test-result ${statusClass}">
                    <span class="dashicons ${iconClass}"></span>
                    <span class="scafllm-test-message">${message}</span>
                </div>
            `);

            this.openModal();
        },

        /**
         * Open test results modal
         */
        openModal: function() {
            $('#scafllm-test-modal').show();
        },

        /**
         * Close test results modal
         */
        closeModal: function(e) {
            e.preventDefault();
            $('#scafllm-test-modal').hide();
        },

        /**
         * Check current connection status
         *
         * QA Test: Verify status updates correctly on page load
         */
        checkConnectionStatus: function() {
            $.ajax({
                url: scafllmAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_get_provider_status',
                    nonce: scafllmAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        const status = response.data.provider_status;
                        if (status.configured) {
                            this.updateConnectionStatus('connected', status.current_provider);
                        } else {
                            this.updateConnectionStatus('error', scafllmAdmin.strings.notConfigured);
                        }
                    }
                }.bind(this)
            });
        },

        /**
         * Update connection status display
         *
         * @param {string} status Status type (connected, error, loading)
         * @param {string} message Status message
         */
        updateConnectionStatus: function(status, message) {
            const indicator = $('#scafllm-connection-status .scafllm-status-indicator');
            indicator.attr('data-status', status).text(message);
        },

        /**
         * Load usage statistics
         *
         * QA Test: Verify statistics display correctly
         */
        loadUsageStats: function() {
            $.ajax({
                url: scafllmAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_get_usage_stats',
                    nonce: scafllmAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        const stats = response.data.stats;
                        $('#scafllm-usage-today').text(stats.today || 0);
                        $('#scafllm-usage-month').text(stats.month || 0);
                        $('#scafllm-usage-total').text(stats.total || 0);
                    }
                }
            });
        },

        /**
         * Validate form before submission
         *
         * @param {Event} e Submit event
         * @return {boolean} Whether form is valid
         *
         * Security: Client-side validation (server-side validation is primary)
         */
        validateForm: function(e) {
            const provider = $('#scafllm_provider').val();
            const apiKeyField = $('#scafllm_' + provider + '_api_key');
            const apiKey = apiKeyField.val();

            // Check if API key is provided for selected provider
            if (!apiKey || apiKey.trim() === '' || apiKey === '••••••••••••••••') {
                e.preventDefault();
                this.highlightField(apiKeyField);
                this.showError(scafllmAdmin.strings.apiKeyRequired);
                return false;
            }

            // Check if at least one analysis type is selected
            if ($('input[name="scafllm_settings[analysis_types][]"]:checked').length === 0) {
                e.preventDefault();
                this.highlightField($('input[name="scafllm_settings[analysis_types][]"]').first());
                this.showError(scafllmAdmin.strings.analysisTypeRequired);
                return false;
            }

            // Validate rate limiting values
            const rateLimitRequests = parseInt($('#scafllm_rate_limit_requests').val());
            const maxContentLength = parseInt($('#scafllm_max_content_length').val());

            if (rateLimitRequests < 1 || rateLimitRequests > 1000) {
                e.preventDefault();
                this.highlightField($('#scafllm_rate_limit_requests'));
                this.showError(scafllmAdmin.strings.invalidRateLimit);
                return false;
            }

            if (maxContentLength < 1000 || maxContentLength > 100000) {
                e.preventDefault();
                this.highlightField($('#scafllm_max_content_length'));
                this.showError(scafllmAdmin.strings.invalidContentLength);
                return false;
            }

            return true;
        },

        /**
         * Highlight field with error
         *
         * @param {jQuery} field Field to highlight
         */
        highlightField: function(field) {
            field.addClass('scafllm-error-field').focus();
            setTimeout(function() {
                field.removeClass('scafllm-error-field');
            }, 3000);
        },

        /**
         * Show error message
         *
         * @param {string} message Error message
         */
        showError: function(message) {
            // Remove existing notices
            $('.scafllm-admin-notice').remove();

            // Add new error notice
            const notice = $(`
                <div class="notice notice-error is-dismissible scafllm-admin-notice">
                    <p>${message}</p>
                    <button type="button" class="notice-dismiss">
                        <span class="screen-reader-text">${scafllmAdmin.strings.dismiss}</span>
                    </button>
                </div>
            `);

            $('.wrap h1').after(notice);

            // Auto-dismiss after 5 seconds
            setTimeout(function() {
                notice.fadeOut(function() {
                    notice.remove();
                });
            }, 5000);

            // Handle dismiss button
            notice.find('.notice-dismiss').on('click', function() {
                notice.remove();
            });
        },

        /**
         * Show success message
         *
         * @param {string} message Success message
         */
        showSuccess: function(message) {
            // Remove existing notices
            $('.scafllm-admin-notice').remove();

            // Add new success notice
            const notice = $(`
                <div class="notice notice-success is-dismissible scafllm-admin-notice">
                    <p>${message}</p>
                    <button type="button" class="notice-dismiss">
                        <span class="screen-reader-text">${scafllmAdmin.strings.dismiss}</span>
                    </button>
                </div>
            `);

            $('.wrap h1').after(notice);

            // Auto-dismiss after 3 seconds
            setTimeout(function() {
                notice.fadeOut(function() {
                    notice.remove();
                });
            }, 3000);

            // Handle dismiss button
            notice.find('.notice-dismiss').on('click', function() {
                notice.remove();
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        if ($('.scafllm-admin-settings').length) {
            SCAFLLM.AdminSettings.init();
        }
    });

})(jQuery);