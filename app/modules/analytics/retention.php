<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Retention {
    public static function schedule() {
        if (!wp_next_scheduled('linkix_analytics_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'linkix_analytics_cleanup');
        }
    }

    public static function run() {
        $settings = Linkix_Analytics_Module::settings();
        if (empty($settings['raw_logging_enabled'])) return;
        Linkix_Analytics_Repository::cleanup((int) ($settings['retention_days'] ?? 90));
    }
}
