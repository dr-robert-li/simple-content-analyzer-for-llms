<?php
/**
 * LLM Provider Interface
 *
 * @package SimpleContentAnalyzerForLLMs
 * @subpackage Interfaces
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Interface for LLM provider implementations
 *
 * QA Test Plan:
 * - Unit Test: Verify all provider classes implement this interface
 * - Integration Test: Confirm method signatures match across providers
 * - Security Test: Validate API key handling in implementations
 */
interface SCAFLLM_LLM_Provider_Interface {

    /**
     * Analyze content using LLM
     *
     * @param string $content Content to analyze
     * @param string $analysis_type Type of analysis (readability, indexability, improvements, cross_post)
     * @return array|WP_Error Analysis results or error
     *
     * Security: Content is sanitized before sending to API
     */
    public function analyze_content($content, $analysis_type = 'readability');

    /**
     * Handle chat request
     *
     * @param string $message User message
     * @param array $context Conversation context
     * @return array|WP_Error Chat response or error
     *
     * Security: Messages are sanitized and context is limited
     */
    public function handle_chat($message, $context = array());

    /**
     * Test API connection
     *
     * @return bool|WP_Error True if connected, error otherwise
     */
    public function test_connection();

    /**
     * Get provider name
     *
     * @return string Provider name
     */
    public function get_provider_name();

    /**
     * Get default model
     *
     * @return string Default model name
     */
    public function get_default_model();

    /**
     * Check if provider is configured
     *
     * @return bool Whether provider has valid configuration
     */
    public function is_configured();

    /**
     * Get current rate limit status
     *
     * @return array Rate limit information
     */
    public function get_rate_limit_status();
}