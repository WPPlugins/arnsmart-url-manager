<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Module {
    public static function defaults() {
        return [
            'enabled' => 1,
            'collect_shortlink_hits' => 1,
            'collect_redirect_hits' => 1,
            'collect_blocked_conflicts' => 1,
            'collect_unresolved_requests' => 1,
            'collect_referrer_data' => 1,
            'collect_device_data' => 1,
            'raw_logging_enabled' => 1,
            'retention_days' => 90,
        ];
    }

    public static function settings() {
        return wp_parse_args((array) get_option('linkix_analytics_settings', []), self::defaults());
    }

    public static function update_settings($settings) {
        $merged = array_merge(self::settings(), (array) $settings);
        $merged['retention_days'] = max(7, (int) ($merged['retention_days'] ?? 90));
        update_option('linkix_analytics_settings', $merged, false);
        return $merged;
    }

    public static function init() {
        Linkix_Analytics_Collector::init();
        Linkix_Analytics_Retention::schedule();
    }
}
