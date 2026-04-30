<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Sanitized admin request readers.
 */
class Linkix_Admin_Request {
    public static function require_manage_options(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'arnsmart-url-manager'));
        }
    }

    public static function verify_nonce(string $action, string $field = '_wpnonce'): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This method IS the nonce verification entry point.
        $nonce = isset($_POST[$field]) ? sanitize_text_field(wp_unslash((string)$_POST[$field])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, $action)) {
            wp_die(esc_html__('Security check failed.', 'arnsmart-url-manager'));
        }
    }

    public static function post_id(): int {
        return absint(self::post('post_id', 0));
    }

    public static function post(string $key, $default = '') {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers must verify nonce for write operations before processing.
        $data = class_exists('Linkix_Security') ? Linkix_Security::post_array() : [];
        $value = $data[$key] ?? $default;
        return is_string($value) ? sanitize_text_field($value) : $value;
    }

    public static function text(string $key, string $default = ''): string {
        $value = self::post($key, $default);
        return is_string($value) ? sanitize_text_field($value) : $default;
    }

    public static function key(string $key, string $default = ''): string {
        $value = self::post($key, $default);
        return is_string($value) ? sanitize_key($value) : $default;
    }

    public static function bool(string $key): int {
        return self::post($key, '') === '' ? 0 : 1;
    }

    public static function path(string $key, string $default = ''): string {
        $value = self::post($key, $default);
        if (!is_string($value)) {
            return $default;
        }
        $value = preg_replace('/[^\p{L}\p{N}\-\/_\s]/u', '', $value);
        return is_string($value) ? trim($value) : $default;
    }
}
