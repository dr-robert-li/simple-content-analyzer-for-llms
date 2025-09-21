/**
 * Classic Editor Integration JavaScript
 *
 * @package SimpleContentAnalyzerForLLMs
 */

(function($) {
    'use strict';

    // Plugin namespace
    window.SCAFLLM = window.SCAFLLM || {};

    /**
     * Classic Editor handler
     */
    SCAFLLM.ClassicEditor = {

        /**
         * Initialize the classic editor integration
         */
        init: function() {
            this.bindEvents();
            this.checkProviderStatus();
            this.updateRateLimitInfo();

            // Update rate limit info every 30 seconds
            setInterval(() => {
                this.updateRateLimitInfo();
            }, 30000);
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            $(document).on('click', '#scafllm-analyze-btn', this.handleAnalyzeClick.bind(this));
            $(document).on('click', '#scafllm-chat-send', this.handleChatSend.bind(this));
            $(document).on('click', '#scafllm-show-chat', this.toggleChat.bind(this));
            $(document).on('click', '#scafllm-show-history', this.showHistory.bind(this));
            $(document).on('click', '.scafllm-clear-results', this.clearResults.bind(this));
            $(document).on('keypress', '#scafllm-chat-input', this.handleChatKeypress.bind(this));
            $(document).on('change', '#scafllm-analysis-type', this.handleAnalysisTypeChange.bind(this));
        },

        /**
         * Handle analyze button click
         */
        handleAnalyzeClick: function(e) {
            e.preventDefault();

            const button = $('#scafllm-analyze-btn');
            const analysisType = $('#scafllm-analysis-type').val();

            // Disable button and show spinner
            button.prop('disabled', true);
            button.find('.scafllm-btn-text').text(scafllmClassicEditor.strings.analyzing);
            button.find('.scafllm-btn-spinner').addClass('is-active');

            // Get content from editor
            let content = '';
            if (typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor) {
                content = tinyMCE.activeEditor.getContent({format: 'text'});
            } else if ($('#content').length) {
                content = $('#content').val();
            }

            if (!content.trim()) {
                this.showError(scafllmClassicEditor.strings.noContent);
                this.resetAnalyzeButton();
                return;
            }

            // Make AJAX request
            $.ajax({
                url: scafllmClassicEditor.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_analyze_content',
                    nonce: scafllmClassicEditor.nonce,
                    content: content,
                    analysis_type: analysisType,
                    post_id: scafllmClassicEditor.postId
                },
                success: this.handleAnalysisSuccess.bind(this),
                error: this.handleAnalysisError.bind(this),
                complete: this.resetAnalyzeButton.bind(this)
            });
        },

        /**
         * Handle successful analysis response
         */
        handleAnalysisSuccess: function(response) {
            if (response.success) {
                this.displayAnalysisResults(response.data);
                this.updateRateLimitDisplay(response.data.rate_limit);
            } else {
                this.showError(response.data.message || scafllmClassicEditor.strings.error);
            }
        },

        /**
         * Handle analysis error
         */
        handleAnalysisError: function(xhr, status, error) {
            let message = scafllmClassicEditor.strings.error;

            if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                message = xhr.responseJSON.data.message;
            }

            this.showError(message);
        },

        /**
         * Display analysis results
         */
        displayAnalysisResults: function(data) {
            const container = $('.scafllm-results-container');
            const content = $('.scafllm-results-content');

            let html = '';

            if (data.analysis) {
                const analysis = data.analysis;

                // Display based on analysis type
                switch (data.analysis_type) {
                    case 'readability':
                        html = this.formatReadabilityResults(analysis);
                        break;
                    case 'indexability':
                        html = this.formatIndexabilityResults(analysis);
                        break;
                    case 'improvements':
                        html = this.formatImprovementResults(analysis);
                        break;
                    case 'cross_post':
                        html = this.formatCrossPostResults(analysis);
                        break;
                    default:
                        html = '<div class="scafllm-result-generic">' + JSON.stringify(analysis, null, 2) + '</div>';
                }
            }

            content.html(html);
            container.show();
        },

        /**
         * Format readability analysis results
         */
        formatReadabilityResults: function(analysis) {
            let html = '<div class="scafllm-readability-results">';

            if (analysis.score) {
                const scoreClass = analysis.score >= 80 ? 'excellent' : analysis.score >= 60 ? 'good' : 'needs-improvement';
                html += `<div class="scafllm-score ${scoreClass}">
                    <span class="scafllm-score-label">Readability Score:</span>
                    <span class="scafllm-score-value">${analysis.score}/100</span>
                </div>`;
            }

            if (analysis.feedback) {
                html += `<div class="scafllm-feedback">
                    <h4>Feedback:</h4>
                    <p>${this.escapeHtml(analysis.feedback)}</p>
                </div>`;
            }

            if (analysis.suggestions && analysis.suggestions.length) {
                html += '<div class="scafllm-suggestions"><h4>Suggestions:</h4><ul>';
                analysis.suggestions.forEach(suggestion => {
                    html += `<li>${this.escapeHtml(suggestion)}</li>`;
                });
                html += '</ul></div>';
            }

            html += '</div>';
            return html;
        },

        /**
         * Format indexability analysis results
         */
        formatIndexabilityResults: function(analysis) {
            let html = '<div class="scafllm-indexability-results">';

            if (analysis.factors) {
                html += '<div class="scafllm-factors"><h4>Indexability Factors:</h4>';
                Object.entries(analysis.factors).forEach(([factor, score]) => {
                    const factorName = factor.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                    const scoreClass = score >= 8 ? 'excellent' : score >= 6 ? 'good' : 'needs-improvement';
                    html += `<div class="scafllm-factor ${scoreClass}">
                        <span class="scafllm-factor-name">${factorName}:</span>
                        <span class="scafllm-factor-score">${score}/10</span>
                    </div>`;
                });
                html += '</div>';
            }

            if (analysis.recommendations && analysis.recommendations.length) {
                html += '<div class="scafllm-recommendations"><h4>Recommendations:</h4><ul>';
                analysis.recommendations.forEach(recommendation => {
                    html += `<li>${this.escapeHtml(recommendation)}</li>`;
                });
                html += '</ul></div>';
            }

            html += '</div>';
            return html;
        },

        /**
         * Format improvement suggestions results
         */
        formatImprovementResults: function(improvements) {
            let html = '<div class="scafllm-improvement-results">';

            Object.entries(improvements).forEach(([category, suggestions]) => {
                if (suggestions && suggestions.length) {
                    const categoryName = category.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                    html += `<div class="scafllm-improvement-category">
                        <h4>${categoryName}:</h4>
                        <ul>`;
                    suggestions.forEach(suggestion => {
                        html += `<li>${this.escapeHtml(suggestion)}</li>`;
                    });
                    html += '</ul></div>';
                }
            });

            html += '</div>';
            return html;
        },

        /**
         * Format cross-post recommendations results
         */
        formatCrossPostResults: function(recommendations) {
            let html = '<div class="scafllm-crosspost-results">';

            Object.entries(recommendations).forEach(([platform, content]) => {
                if (content) {
                    const platformName = platform.charAt(0).toUpperCase() + platform.slice(1);
                    html += `<div class="scafllm-platform-recommendation">
                        <h4>${platformName}:</h4>
                        <div class="scafllm-platform-content">${this.escapeHtml(content)}</div>
                    </div>`;
                }
            });

            html += '</div>';
            return html;
        },

        /**
         * Reset analyze button state
         */
        resetAnalyzeButton: function() {
            const button = $('#scafllm-analyze-btn');
            button.prop('disabled', false);
            button.find('.scafllm-btn-text').text(scafllmClassicEditor.strings.assessButton);
            button.find('.scafllm-btn-spinner').removeClass('is-active');
        },

        /**
         * Handle chat send
         */
        handleChatSend: function(e) {
            e.preventDefault();

            const input = $('#scafllm-chat-input');
            const message = input.val().trim();

            if (!message) {
                return;
            }

            // Add user message to chat
            this.addChatMessage(message, 'user');

            // Clear input
            input.val('');

            // Send AJAX request
            $.ajax({
                url: scafllmClassicEditor.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_chat_request',
                    nonce: scafllmClassicEditor.nonce,
                    message: message,
                    context: this.getChatContext()
                },
                success: (response) => {
                    if (response.success) {
                        this.addChatMessage(response.data.response, 'assistant');
                        this.updateRateLimitDisplay(response.data.rate_limit);
                    } else {
                        this.addChatMessage(response.data.message || 'Error occurred', 'error');
                    }
                },
                error: () => {
                    this.addChatMessage('Failed to send message', 'error');
                }
            });
        },

        /**
         * Handle chat input keypress
         */
        handleChatKeypress: function(e) {
            if (e.which === 13) { // Enter key
                this.handleChatSend(e);
            }
        },

        /**
         * Add message to chat
         */
        addChatMessage: function(message, role) {
            const messagesContainer = $('.scafllm-chat-messages');
            const messageHtml = `<div class="scafllm-chat-message scafllm-message-${role}">
                <div class="scafllm-message-content">${this.escapeHtml(message)}</div>
                <div class="scafllm-message-time">${new Date().toLocaleTimeString()}</div>
            </div>`;

            messagesContainer.append(messageHtml);
            messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
        },

        /**
         * Get chat context
         */
        getChatContext: function() {
            const messages = $('.scafllm-chat-message');
            const history = [];

            messages.slice(-10).each(function() { // Last 10 messages
                const message = $(this);
                const role = message.hasClass('scafllm-message-user') ? 'user' : 'assistant';
                const content = message.find('.scafllm-message-content').text();

                if (role !== 'error') {
                    history.push({ role, content });
                }
            });

            return { history };
        },

        /**
         * Toggle chat visibility
         */
        toggleChat: function(e) {
            e.preventDefault();

            const chatContainer = $('.scafllm-chat-container');
            const button = $('#scafllm-show-chat');

            if (chatContainer.is(':visible')) {
                chatContainer.hide();
                button.text(scafllmClassicEditor.strings.showChat);
            } else {
                chatContainer.show();
                button.text(scafllmClassicEditor.strings.hideChat);
            }
        },

        /**
         * Show analysis history
         */
        showHistory: function(e) {
            e.preventDefault();

            $.ajax({
                url: scafllmClassicEditor.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_get_analysis_history',
                    nonce: scafllmClassicEditor.nonce,
                    limit: 10
                },
                success: (response) => {
                    if (response.success) {
                        this.displayHistory(response.data.history);
                    } else {
                        this.showError(response.data.message || 'Failed to load history');
                    }
                },
                error: () => {
                    this.showError('Failed to load history');
                }
            });
        },

        /**
         * Display analysis history
         */
        displayHistory: function(history) {
            let html = '<div class="scafllm-history-modal"><div class="scafllm-history-content">';
            html += '<h3>Analysis History</h3>';

            if (history.length) {
                html += '<div class="scafllm-history-list">';
                history.forEach(item => {
                    html += `<div class="scafllm-history-item">
                        <div class="scafllm-history-header">
                            <span class="scafllm-history-type">${item.analysis_type}</span>
                            <span class="scafllm-history-date">${item.created_at}</span>
                        </div>
                        <div class="scafllm-history-provider">${item.provider}</div>
                    </div>`;
                });
                html += '</div>';
            } else {
                html += '<p>No analysis history found.</p>';
            }

            html += '<button type="button" class="button scafllm-close-history">Close</button>';
            html += '</div></div>';

            // Show modal
            $('body').append(html);
            $('.scafllm-close-history').on('click', () => {
                $('.scafllm-history-modal').remove();
            });
        },

        /**
         * Clear results
         */
        clearResults: function(e) {
            e.preventDefault();
            $('.scafllm-results-container').hide();
            $('.scafllm-results-content').empty();
        },

        /**
         * Check provider status
         */
        checkProviderStatus: function() {
            $.ajax({
                url: scafllmClassicEditor.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_get_provider_status',
                    nonce: scafllmClassicEditor.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.updateProviderStatus(response.data.provider_status);
                    }
                }
            });
        },

        /**
         * Update provider status display
         */
        updateProviderStatus: function(status) {
            const indicator = $('.scafllm-status-indicator');
            const button = $('#scafllm-analyze-btn');

            if (status.configured) {
                indicator.attr('data-status', 'connected')
                    .text(`${status.current_provider} connected`);
                button.prop('disabled', false);
            } else {
                indicator.attr('data-status', 'error')
                    .text('Not configured');
                button.prop('disabled', true);
            }
        },

        /**
         * Update rate limit info
         */
        updateRateLimitInfo: function() {
            $.ajax({
                url: scafllmClassicEditor.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scafllm_get_provider_status',
                    nonce: scafllmClassicEditor.nonce
                },
                success: (response) => {
                    if (response.success && response.data.rate_limit) {
                        this.updateRateLimitDisplay(response.data.rate_limit);
                    }
                }
            });
        },

        /**
         * Update rate limit display
         */
        updateRateLimitDisplay: function(rateLimitInfo) {
            if (!rateLimitInfo) return;

            const text = $('.scafllm-rate-limit-text');
            const remaining = rateLimitInfo.remaining || 0;
            const limit = rateLimitInfo.limit || 60;

            text.text(`Requests remaining: ${remaining}/${limit}`);

            if (remaining <= 5) {
                text.addClass('scafllm-rate-limit-warning');
            } else {
                text.removeClass('scafllm-rate-limit-warning');
            }
        },

        /**
         * Handle analysis type change
         */
        handleAnalysisTypeChange: function() {
            // Clear previous results when changing analysis type
            this.clearResults();
        },

        /**
         * Show error message
         */
        showError: function(message) {
            const container = $('.scafllm-results-container');
            const content = $('.scafllm-results-content');

            content.html(`<div class="scafllm-error">${this.escapeHtml(message)}</div>`);
            container.show();
        },

        /**
         * Escape HTML to prevent XSS
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        SCAFLLM.ClassicEditor.init();
    });

})(jQuery);