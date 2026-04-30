<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) {
    exit;
}

class Linkix_Analytics_Repository {
    public static function event_table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_analytics_events';
    }

    public static function stats_table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_analytics_stats';
    }

    public static function insert_event(array $event) {
        global $wpdb;

        if (isset($event['is_unique'])) {
            unset($event['is_unique']);
        }

        $wpdb->insert(self::event_table(), $event);

        return (int) $wpdb->insert_id;
    }

    public static function update_stat(array $event) {
        global $wpdb;

        $table    = self::stats_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $existing = $wpdb->get_row(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE group_type=%s AND group_key=%s AND event_type=%s LIMIT 1",
                (string) $event['group_type'],
                (string) $event['group_key'],
                (string) $event['event_type']
            )
        );

        if ($existing) {
            $wpdb->update(
                $table,
                [
                    'total_hits'         => (int) $existing->total_hits + 1,
                    'unique_hits'        => (int) $existing->unique_hits + (!empty($event['is_unique']) ? 1 : 0),
                    'last_seen_at'       => $event['created_at'],
                    'last_source_type'   => $event['source_type'],
                    'last_device_type'   => $event['device_type'],
                    'last_referrer_host' => $event['referrer_host'],
                    'last_path'          => substr((string) $event['path'], 0, 255),
                ],
                ['id' => (int) $existing->id],
                ['%d', '%d', '%s', '%s', '%s', '%s', '%s'],
                ['%d']
            );
            return;
        }

        $wpdb->insert(
            $table,
            [
                'group_type'         => (string) $event['group_type'],
                'group_key'          => (string) $event['group_key'],
                'event_type'         => (string) $event['event_type'],
                'object_type'        => $event['object_type'],
                'object_id'          => $event['object_id'],
                'total_hits'         => 1,
                'unique_hits'        => !empty($event['is_unique']) ? 1 : 0,
                'first_seen_at'      => $event['created_at'],
                'last_seen_at'       => $event['created_at'],
                'last_source_type'   => $event['source_type'],
                'last_device_type'   => $event['device_type'],
                'last_referrer_host' => $event['referrer_host'],
                'last_path'          => substr((string) $event['path'], 0, 255),
            ]
        );
    }

    public static function dashboard_summary() {
        global $wpdb;

        $stats  = self::stats_table();
        $events = self::event_table();

        return [
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            'total_events'         => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$events}"),
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            'total_clicks'         => (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total_hits),0) FROM {$stats} WHERE event_type IN (%s,%s)", 'shortlink_hit', 'redirect_hit')),
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            'unique_clicks'        => (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(unique_hits),0) FROM {$stats} WHERE event_type IN (%s,%s)", 'shortlink_hit', 'redirect_hit')),
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            'real_conflicts'       => (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total_hits),0) FROM {$stats} WHERE event_type=%s", 'blocked_conflict')),
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            'unresolved_requests'  => (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total_hits),0) FROM {$stats} WHERE event_type=%s", 'unresolved_request')),
        ];
    }

    public static function top_groups($event_type, $limit = 10) {
        global $wpdb;

        $table = self::stats_table();
        $limit = max(1, (int) $limit);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT group_key, object_type, object_id, total_hits, unique_hits, last_seen_at, last_source_type, last_device_type FROM {$table} WHERE event_type=%s ORDER BY total_hits DESC, last_seen_at DESC LIMIT %d",
                $event_type,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    public static function recent_activity($limit = 20) {
        global $wpdb;

        $table = self::event_table();
        $limit = max(1, (int) $limit);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT event_type, group_type, group_key, path, source_type, device_type, created_at FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    public static function breakdown($field, $days = 30) {
        global $wpdb;

        $table = self::event_table();
        $field = in_array($field, ['source_type', 'device_type', 'event_type'], true) ? $field : 'source_type';
        $since = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $days));

        if ('device_type' === $field) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            return $wpdb->get_results(
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->prepare(
                    "SELECT device_type AS label, COUNT(*) AS total FROM {$table} WHERE created_at >= %s GROUP BY device_type ORDER BY total DESC",
                    $since
                ),
                ARRAY_A
            ) ?: [];
        }

        if ('event_type' === $field) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            return $wpdb->get_results(
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->prepare(
                    "SELECT event_type AS label, COUNT(*) AS total FROM {$table} WHERE created_at >= %s GROUP BY event_type ORDER BY total DESC",
                    $since
                ),
                ARRAY_A
            ) ?: [];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT source_type AS label, COUNT(*) AS total FROM {$table} WHERE created_at >= %s GROUP BY source_type ORDER BY total DESC",
                $since
            ),
            ARRAY_A
        ) ?: [];
    }

    public static function daily_activity($days = 14) {
        global $wpdb;

        $table = self::event_table();
        $since = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $days));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT DATE(created_at) AS day, COUNT(*) AS total FROM {$table} WHERE created_at >= %s GROUP BY DATE(created_at) ORDER BY day ASC",
                $since
            ),
            ARRAY_A
        ) ?: [];
    }

    public static function cleanup($days) {
        global $wpdb;

        $table  = self::event_table();
        $cutoff = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $days));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->query(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE created_at < %s",
                $cutoff
            )
        );
    }
}