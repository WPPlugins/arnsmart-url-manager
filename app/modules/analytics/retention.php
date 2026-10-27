<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Retention {
    public static function schedule() {
        if (!wp_next_scheduled('linkix_analytics_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'linkix_analytics_cleanup');
        }
    }

    /**
     * Applies the retention period to every table that visitor requests fill: raw events,
     * 404 path stats and raw clicks. It runs whatever the logging switches are, because
     * rows written earlier (or by the short link and redirect resolvers) still have to expire.
     */
    public static function run() {
        $settings = Linkix_Analytics_Module::settings();
        $days = (int) ($settings['retention_days'] ?? 90);

        $results = [
            Linkix_Analytics_Repository::cleanup($days),
            Linkix_Analytics_Repository::cleanup_unresolved_stats($days),
            Linkix_Analytics_Repository::cleanup_clicks($days),
        ];

        // A large backlog continues in a follow-up run instead of one long delete.
        foreach ($results as $result) {
            if (!empty($result['more'])) {
                wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, 'linkix_analytics_cleanup');
                break;
            }
        }
    }
}
