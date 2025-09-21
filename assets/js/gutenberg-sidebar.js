/**
 * Gutenberg Block Editor Sidebar Integration JavaScript
 *
 * @package SimpleContentAnalyzerForLLMs
 */

const { registerPlugin } = wp.plugins;
const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editPost;
const { PanelBody, Button, SelectControl, TextareaControl, Card, CardBody, CardHeader, Spinner } = wp.components;
const { useSelect, useDispatch } = wp.data;
const { useState, useEffect } = wp.element;
const { __ } = wp.i18n;

// Plugin namespace
window.SCAFLLM = window.SCAFLLM || {};

/**
 * Main Sidebar Component
 *
 * QA Test Plan:
 * - Unit Test: Verify component renders correctly
 * - Integration Test: Test with different post types
 * - UI Test: Verify responsive design and accessibility
 * - Security Test: Ensure no XSS vulnerabilities in content display
 */
const SCAfLLMSidebar = () => {
    // State management
    const [analysisType, setAnalysisType] = useState('readability');
    const [isAnalyzing, setIsAnalyzing] = useState(false);
    const [results, setResults] = useState(null);
    const [error, setError] = useState(null);
    const [providerStatus, setProviderStatus] = useState({ configured: false, current_provider: '' });
    const [rateLimitInfo, setRateLimitInfo] = useState({ remaining: 0, limit: 60 });
    const [chatMessages, setChatMessages] = useState([]);
    const [chatInput, setChatInput] = useState('');
    const [isChatVisible, setIsChatVisible] = useState(false);
    const [isSendingChat, setIsSendingChat] = useState(false);

    // WordPress data hooks
    const postContent = useSelect(select => {
        const editor = select('core/editor');
        return editor.getEditedPostContent();
    }, []);

    const postId = useSelect(select => {
        const editor = select('core/editor');
        return editor.getCurrentPostId();
    }, []);

    /**
     * Initialize component and check provider status
     *
     * Security: All API calls use nonce validation
     */
    useEffect(() => {
        checkProviderStatus();
        updateRateLimitInfo();

        // Update rate limit info every 30 seconds
        const interval = setInterval(updateRateLimitInfo, 30000);
        return () => clearInterval(interval);
    }, []);

    /**
     * Check provider configuration status
     *
     * QA Test: Verify proper error handling for API failures
     */
    const checkProviderStatus = async () => {
        try {
            const response = await wp.apiFetch({
                path: '/wp/v2/scafllm/provider-status',
                method: 'GET'
            });

            if (response.success) {
                setProviderStatus(response.data.provider_status);
            }
        } catch (err) {
            console.error('Failed to check provider status:', err);
        }
    };

    /**
     * Update rate limit information
     *
     * QA Test: Verify rate limit display updates correctly
     */
    const updateRateLimitInfo = async () => {
        try {
            const response = await wp.apiFetch({
                path: '/wp/v2/scafllm/provider-status',
                method: 'GET'
            });

            if (response.success && response.data.rate_limit) {
                setRateLimitInfo(response.data.rate_limit);
            }
        } catch (err) {
            console.error('Failed to update rate limit info:', err);
        }
    };

    /**
     * Extract plain text from Gutenberg blocks
     *
     * @param {string} content Block editor content
     * @return {string} Plain text content
     *
     * Security: Strips all HTML to prevent XSS
     */
    const extractPlainText = (content) => {
        // Create temporary div to parse HTML
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = content;
        return tempDiv.textContent || tempDiv.innerText || '';
    };

    /**
     * Handle content analysis request
     *
     * QA Test: Verify analysis works for all content types
     * Security Test: Ensure no sensitive data is logged
     */
    const handleAnalyze = async () => {
        const plainTextContent = extractPlainText(postContent);

        if (!plainTextContent.trim()) {
            setError(__('No content to analyze. Please add some content to your post.', 'simple-content-analyzer-for-llms'));
            return;
        }

        setIsAnalyzing(true);
        setError(null);
        setResults(null);

        try {
            const response = await wp.apiFetch({
                path: '/wp/v2/scafllm/analyze',
                method: 'POST',
                data: {
                    content: plainTextContent,
                    analysis_type: analysisType,
                    post_id: postId
                }
            });

            if (response.success) {
                setResults(response.data);
                if (response.data.rate_limit) {
                    setRateLimitInfo(response.data.rate_limit);
                }
            } else {
                setError(response.data.message || __('Analysis failed. Please try again.', 'simple-content-analyzer-for-llms'));
            }
        } catch (err) {
            setError(__('Network error. Please check your connection and try again.', 'simple-content-analyzer-for-llms'));
        } finally {
            setIsAnalyzing(false);
        }
    };

    /**
     * Handle chat message send
     *
     * Security: Input validation and sanitization on server side
     */
    const handleChatSend = async () => {
        if (!chatInput.trim() || isSendingChat) {
            return;
        }

        const message = chatInput.trim();
        setChatInput('');
        setIsSendingChat(true);

        // Add user message to chat
        const userMessage = {
            role: 'user',
            content: message,
            timestamp: new Date().toLocaleTimeString()
        };
        setChatMessages(prev => [...prev, userMessage]);

        try {
            const response = await wp.apiFetch({
                path: '/wp/v2/scafllm/chat',
                method: 'POST',
                data: {
                    message: message,
                    context: {
                        history: chatMessages.slice(-10) // Last 10 messages
                    }
                }
            });

            if (response.success) {
                const assistantMessage = {
                    role: 'assistant',
                    content: response.data.response,
                    timestamp: new Date().toLocaleTimeString()
                };
                setChatMessages(prev => [...prev, assistantMessage]);

                if (response.data.rate_limit) {
                    setRateLimitInfo(response.data.rate_limit);
                }
            } else {
                const errorMessage = {
                    role: 'error',
                    content: response.data.message || __('Chat request failed', 'simple-content-analyzer-for-llms'),
                    timestamp: new Date().toLocaleTimeString()
                };
                setChatMessages(prev => [...prev, errorMessage]);
            }
        } catch (err) {
            const errorMessage = {
                role: 'error',
                content: __('Failed to send message', 'simple-content-analyzer-for-llms'),
                timestamp: new Date().toLocaleTimeString()
            };
            setChatMessages(prev => [...prev, errorMessage]);
        } finally {
            setIsSendingChat(false);
        }
    };

    /**
     * Render analysis results based on type
     *
     * @param {Object} analysisData Analysis results
     * @return {JSX.Element} Rendered results
     *
     * Security: All content is properly escaped
     */
    const renderAnalysisResults = (analysisData) => {
        if (!analysisData.analysis) {
            return null;
        }

        const analysis = analysisData.analysis;

        switch (analysisData.analysis_type) {
            case 'readability':
                return renderReadabilityResults(analysis);
            case 'indexability':
                return renderIndexabilityResults(analysis);
            case 'improvements':
                return renderImprovementResults(analysis);
            case 'cross_post':
                return renderCrossPostResults(analysis);
            default:
                return <pre>{JSON.stringify(analysis, null, 2)}</pre>;
        }
    };

    /**
     * Render readability analysis results
     */
    const renderReadabilityResults = (analysis) => (
        <div className="scafllm-readability-results">
            {analysis.score && (
                <Card className={`scafllm-score ${getScoreClass(analysis.score)}`}>
                    <CardBody>
                        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                            <span>{__('Readability Score:', 'simple-content-analyzer-for-llms')}</span>
                            <strong>{analysis.score}/100</strong>
                        </div>
                    </CardBody>
                </Card>
            )}

            {analysis.feedback && (
                <Card>
                    <CardHeader><strong>{__('Feedback:', 'simple-content-analyzer-for-llms')}</strong></CardHeader>
                    <CardBody>
                        <p>{analysis.feedback}</p>
                    </CardBody>
                </Card>
            )}

            {analysis.suggestions && analysis.suggestions.length > 0 && (
                <Card>
                    <CardHeader><strong>{__('Suggestions:', 'simple-content-analyzer-for-llms')}</strong></CardHeader>
                    <CardBody>
                        <ul>
                            {analysis.suggestions.map((suggestion, index) => (
                                <li key={index}>{suggestion}</li>
                            ))}
                        </ul>
                    </CardBody>
                </Card>
            )}
        </div>
    );

    /**
     * Render indexability analysis results
     */
    const renderIndexabilityResults = (analysis) => (
        <div className="scafllm-indexability-results">
            {analysis.factors && (
                <Card>
                    <CardHeader><strong>{__('Indexability Factors:', 'simple-content-analyzer-for-llms')}</strong></CardHeader>
                    <CardBody>
                        {Object.entries(analysis.factors).map(([factor, score]) => (
                            <div key={factor} className={`scafllm-factor ${getScoreClass(score * 10)}`} style={{
                                display: 'flex',
                                justifyContent: 'space-between',
                                marginBottom: '8px',
                                padding: '8px',
                                borderRadius: '4px'
                            }}>
                                <span>{factor.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}:</span>
                                <strong>{score}/10</strong>
                            </div>
                        ))}
                    </CardBody>
                </Card>
            )}

            {analysis.recommendations && analysis.recommendations.length > 0 && (
                <Card>
                    <CardHeader><strong>{__('Recommendations:', 'simple-content-analyzer-for-llms')}</strong></CardHeader>
                    <CardBody>
                        <ul>
                            {analysis.recommendations.map((recommendation, index) => (
                                <li key={index}>{recommendation}</li>
                            ))}
                        </ul>
                    </CardBody>
                </Card>
            )}
        </div>
    );

    /**
     * Render improvement suggestions results
     */
    const renderImprovementResults = (improvements) => (
        <div className="scafllm-improvement-results">
            {Object.entries(improvements).map(([category, suggestions]) => {
                if (!suggestions || !suggestions.length) return null;

                return (
                    <Card key={category}>
                        <CardHeader>
                            <strong>{category.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}:</strong>
                        </CardHeader>
                        <CardBody>
                            <ul>
                                {suggestions.map((suggestion, index) => (
                                    <li key={index}>{suggestion}</li>
                                ))}
                            </ul>
                        </CardBody>
                    </Card>
                );
            })}
        </div>
    );

    /**
     * Render cross-post recommendations results
     */
    const renderCrossPostResults = (recommendations) => (
        <div className="scafllm-crosspost-results">
            {Object.entries(recommendations).map(([platform, content]) => {
                if (!content) return null;

                return (
                    <Card key={platform}>
                        <CardHeader>
                            <strong>{platform.charAt(0).toUpperCase() + platform.slice(1)}:</strong>
                        </CardHeader>
                        <CardBody>
                            <p>{content}</p>
                        </CardBody>
                    </Card>
                );
            })}
        </div>
    );

    /**
     * Get CSS class based on score
     */
    const getScoreClass = (score) => {
        if (score >= 80) return 'excellent';
        if (score >= 60) return 'good';
        return 'needs-improvement';
    };

    /**
     * Render chat message
     */
    const renderChatMessage = (message, index) => (
        <div key={index} className={`scafllm-chat-message scafllm-message-${message.role}`}>
            <div className="scafllm-message-content">
                {message.content}
            </div>
            <div className="scafllm-message-time">
                {message.timestamp}
            </div>
        </div>
    );

    return (
        <>
            <PluginSidebarMoreMenuItem
                target="scafllm-sidebar"
                icon="analytics"
            >
                {__('LLM Content Analyzer', 'simple-content-analyzer-for-llms')}
            </PluginSidebarMoreMenuItem>

            <PluginSidebar
                name="scafllm-sidebar"
                title={__('LLM Content Analyzer', 'simple-content-analyzer-for-llms')}
                icon="analytics"
            >
                <PanelBody
                    title={__('Content Analysis', 'simple-content-analyzer-for-llms')}
                    initialOpen={true}
                >
                    {/* Provider Status */}
                    <div className="scafllm-provider-status">
                        <div className={`scafllm-status-indicator ${providerStatus.configured ? 'connected' : 'error'}`}>
                            {providerStatus.configured
                                ? `${providerStatus.current_provider} ${__('connected', 'simple-content-analyzer-for-llms')}`
                                : __('Not configured', 'simple-content-analyzer-for-llms')
                            }
                        </div>
                    </div>

                    {/* Analysis Type Selection */}
                    <SelectControl
                        label={__('Analysis Type:', 'simple-content-analyzer-for-llms')}
                        value={analysisType}
                        options={[
                            { label: __('Readability Analysis', 'simple-content-analyzer-for-llms'), value: 'readability' },
                            { label: __('LLM Indexability', 'simple-content-analyzer-for-llms'), value: 'indexability' },
                            { label: __('Content Improvements', 'simple-content-analyzer-for-llms'), value: 'improvements' },
                            { label: __('Cross-post Recommendations', 'simple-content-analyzer-for-llms'), value: 'cross_post' }
                        ]}
                        onChange={setAnalysisType}
                    />

                    {/* Analyze Button */}
                    <Button
                        isPrimary
                        isBusy={isAnalyzing}
                        disabled={!providerStatus.configured || isAnalyzing}
                        onClick={handleAnalyze}
                        style={{ width: '100%', marginBottom: '10px' }}
                    >
                        {isAnalyzing ? (
                            <>
                                <Spinner />
                                {__('Analyzing...', 'simple-content-analyzer-for-llms')}
                            </>
                        ) : (
                            __('Assess for LLM', 'simple-content-analyzer-for-llms')
                        )}
                    </Button>

                    {/* Rate Limit Info */}
                    <div className="scafllm-rate-limit-info" style={{ textAlign: 'center', marginBottom: '15px' }}>
                        <small className={rateLimitInfo.remaining <= 5 ? 'scafllm-rate-limit-warning' : ''}>
                            {__('Requests remaining:', 'simple-content-analyzer-for-llms')} {rateLimitInfo.remaining}/{rateLimitInfo.limit}
                        </small>
                    </div>

                    {/* Error Display */}
                    {error && (
                        <Card className="scafllm-error">
                            <CardBody>
                                <p style={{ color: '#721c24' }}>{error}</p>
                            </CardBody>
                        </Card>
                    )}

                    {/* Results Display */}
                    {results && (
                        <div className="scafllm-results-container">
                            <Card>
                                <CardHeader style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                                    <strong>{__('Analysis Results', 'simple-content-analyzer-for-llms')}</strong>
                                    <Button
                                        isSmall
                                        isDestructive
                                        onClick={() => setResults(null)}
                                    >
                                        {__('Clear', 'simple-content-analyzer-for-llms')}
                                    </Button>
                                </CardHeader>
                                <CardBody>
                                    {renderAnalysisResults(results)}
                                </CardBody>
                            </Card>
                        </div>
                    )}
                </PanelBody>

                {/* Chat Panel */}
                <PanelBody
                    title={__('AI Assistant Chat', 'simple-content-analyzer-for-llms')}
                    initialOpen={false}
                >
                    <Button
                        isSecondary
                        onClick={() => setIsChatVisible(!isChatVisible)}
                        style={{ width: '100%', marginBottom: '10px' }}
                    >
                        {isChatVisible
                            ? __('Hide Chat', 'simple-content-analyzer-for-llms')
                            : __('Show Chat', 'simple-content-analyzer-for-llms')
                        }
                    </Button>

                    {isChatVisible && (
                        <div className="scafllm-chat-container">
                            {/* Chat Messages */}
                            <div className="scafllm-chat-messages" style={{
                                height: '200px',
                                overflowY: 'auto',
                                padding: '10px',
                                border: '1px solid #ddd',
                                borderRadius: '4px',
                                marginBottom: '10px',
                                backgroundColor: '#f9f9f9'
                            }}>
                                {chatMessages.map(renderChatMessage)}
                            </div>

                            {/* Chat Input */}
                            <div className="scafllm-chat-input-container">
                                <TextareaControl
                                    value={chatInput}
                                    onChange={setChatInput}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter' && !e.shiftKey) {
                                            e.preventDefault();
                                            handleChatSend();
                                        }
                                    }}
                                    placeholder={__('Ask about your content...', 'simple-content-analyzer-for-llms')}
                                    rows={2}
                                />
                                <Button
                                    isPrimary
                                    isBusy={isSendingChat}
                                    disabled={!chatInput.trim() || isSendingChat}
                                    onClick={handleChatSend}
                                    style={{ width: '100%', marginTop: '5px' }}
                                >
                                    {isSendingChat
                                        ? __('Sending...', 'simple-content-analyzer-for-llms')
                                        : __('Send', 'simple-content-analyzer-for-llms')
                                    }
                                </Button>
                            </div>
                        </div>
                    )}
                </PanelBody>
            </PluginSidebar>
        </>
    );
};

/**
 * Register the plugin sidebar
 *
 * QA Test: Verify plugin registers correctly and appears in sidebar
 */
registerPlugin('scafllm-sidebar', {
    render: SCAfLLMSidebar,
    icon: 'analytics'
});