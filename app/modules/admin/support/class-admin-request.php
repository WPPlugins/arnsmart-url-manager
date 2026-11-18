<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Sanitized admin request readers.
 */
class Linkix_Admin_Request {
    /** Fields of the plugin's forms that are lists: modules[...] and the selected short links. */
    const LIST_FIELDS = ['modules', 'shortlink_ids'];

    /**
     * Runs on admin_init, before any of the plugin's screens, admin-post or AJAX handlers: a request
     * with a field sent as an unexpected list is answered with 400, so nothing is written (a list
     * prefix crashed the Settings save on PHP 8 and was saved as "array" elsewhere).
     */
    public static function reject_malformed(): void {
        $page = Linkix_Security::safe_get('page', '');
        $action = Linkix_Security::safe_request('action', '');
        $is_linkix_page = is_string($page) && strpos($page, 'linkix') === 0;
        $is_linkix_action = is_string($action) && strpos($action, 'linkix_') === 0;
        if (!$is_linkix_page && !$is_linkix_action) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the shape of the request is checked (no value is used); the handlers verify their nonces.
        Linkix_Security::reject_malformed_request(isset($_GET) && is_array($_GET) ? $_GET : [], self::LIST_FIELDS);
        Linkix_Security::reject_malformed_request(isset($_POST) && is_array($_POST) ? $_POST : [], self::LIST_FIELDS);
        // phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    }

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

    /**
     * Keeps a notice for the current user's next screen of this plugin. Notice texts no longer travel
     * in the address: a crafted link showed any text there as a success or error notice.
     */
    public static function flash_notice(string $message, string $type = 'success'): void {
        set_transient('linkix_notice_' . get_current_user_id(), ['message' => $message, 'type' => $type === 'error' ? 'error' : 'success'], 5 * MINUTE_IN_SECONDS);
    }

    /**
     * The notice kept by flash_notice(), once, as ['message' => …, 'type' => 'success'|'error'], or null.
     */
    public static function take_notice() {
        $key = 'linkix_notice_' . get_current_user_id();
        $notice = get_transient($key);
        if (!is_array($notice) || !isset($notice['message'])) {
            return null;
        }
        delete_transient($key);
        return ['message' => (string) $notice['message'], 'type' => (string) ($notice['type'] ?? 'success')];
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
