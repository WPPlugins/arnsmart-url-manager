<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) {
    exit;
}

class Linkix_Redirects_Repository {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_redirects';
    }


    public static function get($id) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1", (int) $id));
    }

    public static function save(array $data) {
        global $wpdb;
        $table = self::table();
        $payload = [
            'source_path' => (string) ($data['source_path'] ?? ''),
            'target_url' => (string) ($data['target_url'] ?? ''),
            'redirect_code' => in_array((string) ($data['redirect_code'] ?? '301'), ['301', '302'], true) ? (string) $data['redirect_code'] : '301',
            'status' => (string) ($data['status'] ?? 'active'),
            'origin_type' => (string) ($data['origin_type'] ?? 'manual'),
            'updated_at' => current_time('mysql'),
        ];
        $formats = ['%s','%s','%s','%s','%s','%s'];
        // ARN Smart Linkix (Pro) reads the type from its own redirect_type column: keep it in step when
        // that column exists, so the rule keeps its type if Linkix Pro takes the site over.
        if (self::has_pro_type_column()) {
            $payload['redirect_type'] = (int) $payload['redirect_code'];
            $formats[] = '%d';
        }
        $id = isset($data['id']) ? (int) $data['id'] : 0;
        if ($id > 0) {
            $existing = self::get($id);
            if (!$existing) {
                return new WP_Error('linkix_redirect_missing', __('Redirect record not found.', 'arnsmart-url-manager'));
            }
            $duplicate = self::get_by_source_path($payload['source_path']);
            if ($duplicate && (int) $duplicate->id !== $id) {
                return new WP_Error('linkix_redirect_duplicate', __('A redirect with the same source path already exists.', 'arnsmart-url-manager'));
            }
            $wpdb->update($table, $payload, ['id' => $id], $formats, ['%d']);
            return $id;
        }
        $payload['hits'] = 0;
        $payload['created_at'] = current_time('mysql');
        $duplicate = self::get_by_source_path($payload['source_path']);
        if ($duplicate) {
            return new WP_Error('linkix_redirect_duplicate', __('A redirect with the same source path already exists.', 'arnsmart-url-manager'));
        }
        $wpdb->insert($table, $payload, array_merge($formats, ['%d','%s']));
        return (int) $wpdb->insert_id;
    }

    /**
     * Whether the table has Linkix Pro's redirect_type column; asked once per request, when a rule is saved.
     */
    private static function has_pro_type_column() {
        static $has = null;
        if (null === $has) {
            global $wpdb;
            $table = self::table();
            $has = in_array('redirect_type', (array) $wpdb->get_col("SHOW FULL COLUMNS FROM {$table}"), true);
        }
        return $has;
    }

    public static function delete($id) {
        global $wpdb;
        $table = self::table();
        return (bool) $wpdb->delete($table, ['id' => (int) $id], ['%d']);
    }

    public static function summary() {
        global $wpdb;
        $table = self::table();

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN origin_type = %s THEN 1 ELSE 0 END) AS manual_total,
                    SUM(CASE WHEN origin_type = %s THEN 1 ELSE 0 END) AS auto_total,
                    COALESCE(SUM(hits), 0) AS total_hits
                FROM {$table}",
                'manual',
                'auto'
            ),
            ARRAY_A
        );
        return [
            'total' => isset($row['total']) ? (int) $row['total'] : 0,
            'manual' => isset($row['manual_total']) ? (int) $row['manual_total'] : 0,
            'auto' => isset($row['auto_total']) ? (int) $row['auto_total'] : 0,
            'hits' => isset($row['total_hits']) ? (int) $row['total_hits'] : 0,
        ];
    }

    public static function get_by_source_path($path) {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_row(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT * FROM {$table} WHERE source_path=%s AND status='active' LIMIT 1", (string) $path)
        );
    }

    public static function increment_hit($id) {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->query(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "UPDATE {$table} SET hits = hits + 1, updated_at=%s WHERE id=%d",
                current_time('mysql'),
                (int) $id
            )
        );
    }

    public static function all_active() {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT * FROM {$table} WHERE status=%s ORDER BY id DESC", 'active')
        ) ?: [];
    }

    public static function recent($limit = 50) {
        global $wpdb;
        $table = self::table();
        $limit = max(1, min(200, (int) $limit));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit)
        ) ?: [];
    }
}