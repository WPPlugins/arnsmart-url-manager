<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Reporter {
    public static function dashboard_data() {
        return [
            'summary' => Linkix_Analytics_Repository::dashboard_summary(),
            'top_shortlinks' => Linkix_Analytics_Repository::top_groups('shortlink_hit', 10),
            'top_redirects' => Linkix_Analytics_Repository::top_groups('redirect_hit', 10),
            'recent_activity' => Linkix_Analytics_Repository::recent_activity(20),
            'source_breakdown' => Linkix_Analytics_Repository::breakdown('source_type', 30),
            'device_breakdown' => Linkix_Analytics_Repository::breakdown('device_type', 30),
            'activity_trend' => Linkix_Analytics_Repository::daily_activity(14),
        ];
    }
}
