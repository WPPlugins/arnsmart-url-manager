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

    /**
     * Whether this visitor already produced the same event for the same group within the window.
     * Uses the visitor_lookup index, so the scan is bounded by one visitor's recent rows.
     */
    public static function visitor_seen(array $event, $window_seconds) {
        global $wpdb;

        if (empty($event['ip_hash'])) {
            return true;
        }

        $table = self::event_table();
        $since = gmdate('Y-m-d H:i:s', strtotime((string) $event['created_at']) - max(1, (int) $window_seconds));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (bool) $wpdb->get_var(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT 1 FROM {$table} WHERE ip_hash=%s AND created_at >= %s AND event_type=%s AND group_type=%s AND group_key=%s LIMIT 1",
                (string) $event['ip_hash'],
                $since,
                (string) $event['event_type'],
                (string) $event['group_type'],
                (string) $event['group_key']
            )
        );
    }

    /**
     * Whether this visitor already produced $limit events of the same type within the window.
     * Uses the visitor_lookup index. The row at offset $limit - 1 exists only when the limit is
     * reached, so the query stops at that row instead of counting every match.
     * Requests without a remote address share the empty hash and therefore one limit.
     */
    public static function visitor_limit_reached(array $event, $window_seconds, $limit) {
        global $wpdb;

        $table = self::event_table();
        $since = gmdate('Y-m-d H:i:s', strtotime((string) $event['created_at']) - max(1, (int) $window_seconds));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Per-visitor 404 limit read from the plugin's own event log; it must see the live rows.
        return (bool) $wpdb->get_var(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Per-visitor 404 limit read from the plugin's own event log; it must see the live rows.
            $wpdb->prepare(
                "SELECT 1 FROM {$table} WHERE ip_hash=%s AND created_at >= %s AND event_type=%s LIMIT %d, 1",
                (string) $event['ip_hash'],
                $since,
                (string) $event['event_type'],
                max(0, (int) $limit - 1)
            )
        );
    }

    public static function update_stat(array $event) {
        global $wpdb;

        $table  = self::stats_table();
        $unique = !empty($event['is_unique']) ? 1 : 0;

        // One atomic statement on the stat_unique key: concurrent hits cannot overwrite each other's increments.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->query(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "INSERT INTO {$table} (group_type, group_key, event_type, object_type, object_id, total_hits, unique_hits, first_seen_at, last_seen_at, last_source_type, last_device_type, last_referrer_host, last_path)
                VALUES (%s, %s, %s, NULLIF(%s, ''), NULLIF(%d, 0), 1, %d, %s, %s, %s, %s, %s, %s)
                ON DUPLICATE KEY UPDATE total_hits = total_hits + 1, unique_hits = unique_hits + VALUES(unique_hits), last_seen_at = VALUES(last_seen_at), last_source_type = VALUES(last_source_type), last_device_type = VALUES(last_device_type), last_referrer_host = VALUES(last_referrer_host), last_path = VALUES(last_path)",
                (string) $event['group_type'],
                (string) $event['group_key'],
                (string) $event['event_type'],
                (string) $event['object_type'],
                (int) $event['object_id'],
                $unique,
                (string) $event['created_at'],
                (string) $event['created_at'],
                (string) $event['source_type'],
                (string) $event['device_type'],
                (string) $event['referrer_host'],
                substr((string) $event['path'], 0, 255)
            )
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
        $since = wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $days));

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
        $since = wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $days));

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

    public static function clicks_table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_clicks';
    }

    /**
     * Deletes expired raw events in bounded batches.
     * Returns the number of deleted rows and whether expired rows may remain after the budget ran out.
     */
    public static function cleanup($days, $batch_size = 1000, $max_batches = 20) {
        global $wpdb;

        $table  = self::event_table();
        $cutoff = self::cutoff($days);

        return self::delete_in_batches(
            static function ($limit) use ($wpdb, $table, $cutoff) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                return (int) $wpdb->query(
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $wpdb->prepare(
                        "DELETE FROM {$table} WHERE created_at < %s ORDER BY created_at ASC LIMIT %d",
                        $cutoff,
                        $limit
                    )
                );
            },
            $batch_size,
            $max_batches
        );
    }

    /**
     * Deletes 404 path stats whose last hit is older than the retention period.
     * Their group keys come from visitor URLs, so they are not kept forever; short link,
     * redirect and bio page stats are bounded by what the admin created and keep their totals.
     */
    public static function cleanup_unresolved_stats($days, $batch_size = 1000, $max_batches = 20) {
        global $wpdb;

        $table  = self::stats_table();
        $cutoff = self::cutoff($days);

        return self::delete_in_batches(
            static function ($limit) use ($wpdb, $table, $cutoff) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                return (int) $wpdb->query(
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $wpdb->prepare(
                        "DELETE FROM {$table} WHERE event_type = %s AND last_seen_at < %s ORDER BY last_seen_at ASC LIMIT %d",
                        'unresolved_request',
                        $cutoff,
                        $limit
                    )
                );
            },
            $batch_size,
            $max_batches
        );
    }

    /**
     * Deletes raw click rows older than the retention period. Rows are appended in time
     * order, so walking the primary key finds the expired rows first without a date index.
     * The per-link totals stay in the short link and redirect tables.
     */
    public static function cleanup_clicks($days, $batch_size = 1000, $max_batches = 20) {
        global $wpdb;

        $table  = self::clicks_table();
        $cutoff = self::cutoff($days);

        return self::delete_in_batches(
            static function ($limit) use ($wpdb, $table, $cutoff) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                return (int) $wpdb->query(
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $wpdb->prepare(
                        "DELETE FROM {$table} WHERE clicked_at < %s ORDER BY id ASC LIMIT %d",
                        $cutoff,
                        $limit
                    )
                );
            },
            $batch_size,
            $max_batches
        );
    }

    // Rows are written in the site's local time (current_time('mysql')), so the limits are local time too.
    private static function cutoff($days) {
        return wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $days));
    }

    /**
     * Calls $delete_batch (one DELETE … LIMIT, returns the deleted row count) until a batch
     * comes back short or the batch budget runs out.
     */
    private static function delete_in_batches(callable $delete_batch, $batch_size, $max_batches) {
        $batch_size = max(1, (int) $batch_size);
        $deleted    = 0;

        for ($batch = 0; $batch < max(1, (int) $max_batches); $batch++) {
            $rows = $delete_batch($batch_size);
            $deleted += $rows;
            if ($rows < $batch_size) {
                return ['deleted' => $deleted, 'more' => false];
            }
        }

        return ['deleted' => $deleted, 'more' => true];
    }
}