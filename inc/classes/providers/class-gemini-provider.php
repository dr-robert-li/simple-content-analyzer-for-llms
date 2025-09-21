<?php
/**
 * Google Gemini Provider Class
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Providers
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google Gemini 2.5 Provider implementation
 *
 * QA Test Plan:
 * - Unit Test: Verify API request formatting for Google AI API
 * - Integration Test: Test actual API calls with valid keys
 * - Security Test: Ensure API key is never logged
 * - Performance Test: Test response time and error handling
 */
class SCAFLLM_Gemini_Provider extends SCAFLLM_Provider_Base {

    /**
     * Initialize Gemini provider settings
     *
     * Security: No sensitive data in initialization
     */
    protected function init_provider() {
        $this->provider_name = 'gemini';
        $this->api_endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-pro:generateContent';
        $this->default_model = 'gemini-2.5-pro';
        $this->timeout = 45; // Gemini can be slower for complex analysis
    }

    /**
     * Analyze content using Google Gemini
     *
     * @param string $content Content to analyze
     * @param string $analysis_type Type of analysis
     * @return array|WP_Error Analysis results or error
     *
     * QA Test: Verify all analysis types return properly formatted results
     * Security: Content is sanitized before sending to API
     */
    public function analyze_content($content, $analysis_type = 'readability') {
        // Validate inputs
        $content_validation = $this->validate_content_length($content);
        if (is_wp_error($content_validation)) {
            return $content_validation;
        }

        // Sanitize content
        $content = $this->sanitize_content($content);

        // Format prompt based on analysis type
        $prompt = $this->format_analysis_prompt($content, $analysis_type);
        $system_prompt = $this->get_system_prompt($analysis_type);

        // Combine system and user prompts for Gemini
        $combined_prompt = $system_prompt . "\n\n" . $prompt;

        // Prepare request data for Gemini API
        $request_data = array(
            'contents' => array(
                array(
                    'parts' => array(
                        array('text' => $combined_prompt)
                    )
                )
            ),
            'generationConfig' => array(
                'temperature' => 0.3,
                'candidateCount' => 1,
                'maxOutputTokens' => 1500,
                'topP' => 1.0,
                'topK' => 40
            ),
            'safetySettings' => array(
                array(
                    'category' => 'HARM_CATEGORY_HARASSMENT',
                    'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                ),
                array(
                    'category' => 'HARM_CATEGORY_HATE_SPEECH',
                    'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                ),
                array(
                    'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                    'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                ),
                array(
                    'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                    'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                )
            )
        );

        // Prepare headers for Gemini API
        $headers = array();

        // Make API request with API key as query parameter
        $endpoint_with_key = $this->api_endpoint . '?key=' . urlencode($this->api_key);
        $response = $this->make_request($endpoint_with_key, $request_data, $headers);

        if (is_wp_error($response)) {
            return $response;
        }

        // Parse and format response
        return $this->parse_analysis_response($response, $analysis_type);
    }

    /**
     * Handle chat request
     *
     * @param string $message User message
     * @param array $context Conversation context
     * @return array|WP_Error Chat response or error
     *
     * Security: Messages are sanitized and context is limited
     */
    public function handle_chat($message, $context = array()) {
        // Sanitize message
        $message = sanitize_text_field($message);

        if (empty($message)) {
            return new WP_Error(
                'empty_message',
                __('Message cannot be empty', 'simple-content-analyzer-for-llms')
            );
        }

        // Build conversation prompt
        $prompt = 'You are a helpful content analysis assistant. Provide concise, actionable advice about content improvement, readability, SEO, and writing best practices. Keep responses under 200 words.' . "\n\n";

        // Add conversation history (limited to last 6 messages for context)
        if (isset($context['history']) && is_array($context['history'])) {
            $history = array_slice($context['history'], -6);
            foreach ($history as $msg) {
                if (isset($msg['role']) && isset($msg['content'])) {
                    $role = $msg['role'] === 'assistant' ? 'Assistant' : 'User';
                    $prompt .= $role . ': ' . sanitize_textarea_field($msg['content']) . "\n";
                }
            }
            $prompt .= "\n";
        }

        $prompt .= 'User: ' . $message;

        // Prepare request for Gemini
        $request_data = array(
            'contents' => array(
                array(
                    'parts' => array(
                        array('text' => $prompt)
                    )
                )
            ),
            'generationConfig' => array(
                'temperature' => 0.7,
                'candidateCount' => 1,
                'maxOutputTokens' => 300,
            )
        );

        $headers = array();

        // Make request with API key as query parameter
        $endpoint_with_key = $this->api_endpoint . '?key=' . urlencode($this->api_key);
        $response = $this->make_request($endpoint_with_key, $request_data, $headers);

        if (is_wp_error($response)) {
            return $response;
        }

        // Extract response from Gemini format
        if (isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            return array(
                'response' => trim($response['candidates'][0]['content']['parts'][0]['text']),
                'usage' => $response['usageMetadata'] ?? array(),
            );
        }

        return new WP_Error(
            'invalid_response',
            __('Invalid response from Google Gemini API', 'simple-content-analyzer-for-llms')
        );
    }

    /**
     * Test API connection
     *
     * @return bool|WP_Error True if connected, error otherwise
     *
     * QA Test: Verify connection test works with valid and invalid keys
     */
    public function test_connection() {
        if (empty($this->api_key)) {
            return new WP_Error(
                'no_api_key',
                __('Google Gemini API key is required', 'simple-content-analyzer-for-llms')
            );
        }

        // Simple test request
        $request_data = array(
            'contents' => array(
                array(
                    'parts' => array(
                        array('text' => 'Hello')
                    )
                )
            ),
            'generationConfig' => array(
                'maxOutputTokens' => 5
            )
        );

        $headers = array();

        $endpoint_with_key = $this->api_endpoint . '?key=' . urlencode($this->api_key);
        $response = $this->make_request($endpoint_with_key, $request_data, $headers);

        if (is_wp_error($response)) {
            return $response;
        }

        if (isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            return true;
        }

        return new WP_Error(
            'connection_failed',
            __('Failed to connect to Google Gemini API', 'simple-content-analyzer-for-llms')
        );
    }

    /**
     * Get system prompt for analysis type
     *
     * @param string $analysis_type Type of analysis
     * @return string System prompt
     */
    private function get_system_prompt($analysis_type) {
        $prompts = array(
            'readability' => 'You are an expert content analyst. Provide readability analysis with specific, actionable feedback. Always return a JSON response with "score" (0-100), "feedback" (string), and "suggestions" (array of strings).',

            'indexability' => 'You are an AI search optimization expert. Analyze content for LLM/AI search indexability. Return JSON with "factors" (object with scores 1-10 for: content_quality, keyword_relevance, structure_clarity, information_density, context_completeness) and "recommendations" (array of strings).',

            'improvements' => 'You are a content improvement specialist. Provide categorized improvement suggestions. Return JSON with categories as keys (content_structure, clarity_flow, engagement, seo_optimization, call_to_action) and arrays of suggestions as values.',

            'cross_post' => 'You are a social media strategist. Provide platform-specific adaptations. Return JSON with platform names as keys (twitter, linkedin, facebook, instagram) and optimized content as values.'
        );

        return $prompts[$analysis_type] ?? $prompts['readability'];
    }

    /**
     * Parse analysis response from Gemini
     *
     * @param array $response API response
     * @param string $analysis_type Type of analysis
     * @return array|WP_Error Parsed results or error
     */
    private function parse_analysis_response($response, $analysis_type) {
        if (!isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            return new WP_Error(
                'invalid_response',
                __('Invalid response from Google Gemini API', 'simple-content-analyzer-for-llms')
            );
        }

        $content = trim($response['candidates'][0]['content']['parts'][0]['text']);

        // Try to parse as JSON first
        $json_data = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $this->format_analysis_results($json_data, $analysis_type);
        }

        // Fallback: parse structured text response
        return $this->parse_text_response($content, $analysis_type);
    }

    /**
     * Format analysis results
     *
     * @param array $data Parsed data
     * @param string $analysis_type Type of analysis
     * @return array Formatted results
     */
    private function format_analysis_results($data, $analysis_type) {
        switch ($analysis_type) {
            case 'readability':
                return array(
                    'score' => isset($data['score']) ? intval($data['score']) : 75,
                    'feedback' => isset($data['feedback']) ? sanitize_text_field($data['feedback']) : '',
                    'suggestions' => isset($data['suggestions']) && is_array($data['suggestions'])
                        ? array_map('sanitize_text_field', $data['suggestions'])
                        : array()
                );

            case 'indexability':
                return array(
                    'factors' => isset($data['factors']) && is_array($data['factors'])
                        ? array_map('intval', $data['factors'])
                        : array(),
                    'recommendations' => isset($data['recommendations']) && is_array($data['recommendations'])
                        ? array_map('sanitize_text_field', $data['recommendations'])
                        : array()
                );

            case 'improvements':
                $formatted = array();
                foreach ($data as $category => $suggestions) {
                    if (is_array($suggestions)) {
                        $formatted[sanitize_key($category)] = array_map('sanitize_text_field', $suggestions);
                    }
                }
                return $formatted;

            case 'cross_post':
                $formatted = array();
                foreach ($data as $platform => $content) {
                    if (is_string($content)) {
                        $formatted[sanitize_key($platform)] = sanitize_textarea_field($content);
                    }
                }
                return $formatted;

            default:
                return $data;
        }
    }

    /**
     * Parse text response as fallback
     *
     * @param string $content Response content
     * @param string $analysis_type Type of analysis
     * @return array Parsed results
     */
    private function parse_text_response($content, $analysis_type) {
        // Basic fallback parsing for when JSON parsing fails
        switch ($analysis_type) {
            case 'readability':
                // Extract score if mentioned
                preg_match('/score[:\s]*(\d+)/i', $content, $matches);
                $score = isset($matches[1]) ? intval($matches[1]) : 75;

                return array(
                    'score' => $score,
                    'feedback' => sanitize_text_field(substr($content, 0, 500)),
                    'suggestions' => array(__('Review the detailed feedback above', 'simple-content-analyzer-for-llms'))
                );

            default:
                return array(
                    'analysis' => sanitize_textarea_field($content)
                );
        }
    }

    /**
     * Parse error response from Google Gemini API
     *
     * @param string $response_body Response body
     * @param int $response_code HTTP response code
     * @return string Error message
     */
    protected function parse_error_response($response_body, $response_code) {
        $parsed = json_decode($response_body, true);

        // Gemini-specific error format
        if (isset($parsed['error']['message'])) {
            return $parsed['error']['message'];
        }

        if (isset($parsed['error']['code'])) {
            switch ($parsed['error']['code']) {
                case 400:
                    return __('Invalid request to Google Gemini API', 'simple-content-analyzer-for-llms');
                case 401:
                    return __('Invalid Google Gemini API key', 'simple-content-analyzer-for-llms');
                case 403:
                    return __('Access forbidden - check your Google Gemini API permissions', 'simple-content-analyzer-for-llms');
                case 429:
                    return __('Google Gemini API rate limit exceeded', 'simple-content-analyzer-for-llms');
                default:
                    return sprintf(__('Google Gemini API error: %s', 'simple-content-analyzer-for-llms'), $parsed['error']['code']);
            }
        }

        // Fall back to parent class error parsing
        return parent::parse_error_response($response_body, $response_code);
    }
}