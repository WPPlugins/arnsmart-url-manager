<?php
if (!defined('ABSPATH')) exit;

class Linkix_Module_Manager {
    protected static function defaults() {
        return [
            'shortlinks' => 1,
            'redirects' => 1,
            'url_health' => 1,
            'analytics' => 1,
            'qr_studio' => 1,
            'bio_pages' => 1,
        ];
    }

    public static function all() {
        $saved = get_option('linkix_modules', []);
        if (!is_array($saved)) {
            $saved = [];
        }
        return wp_parse_args(array_map('absint', $saved), self::defaults());
    }

    public static function is_enabled($module) {
        $modules = self::all();
        return !empty($modules[$module]);
    }

    public static function labels() {
        return [
            'shortlinks' => __('Shortlinks', 'arnsmart-url-manager'),
            'redirects' => __('Redirects', 'arnsmart-url-manager'),
            'url_health' => __('URL Health', 'arnsmart-url-manager'),
            'analytics' => __('Analytics', 'arnsmart-url-manager'),
            'qr_studio' => __('QR Studio', 'arnsmart-url-manager'),
            'bio_pages' => __('Bio Pages', 'arnsmart-url-manager'),
        ];
    }

    public static function save_from_request($request) {
        // The option is shared with ARN Smart Linkix: its own modules (Permalinks, Canonical, Smart App
        // Links) keep the values set there, so they do not switch back on when the site returns to Linkix.
        $saved = get_option('linkix_modules', []);
        $next = is_array($saved) ? $saved : [];
        foreach (self::defaults() as $key => $default) {
            $next[$key] = !empty($request['modules'][$key]) ? 1 : 0;
        }
        update_option('linkix_modules', $next, false);
        return $next;
    }
}
