<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) {
    exit;
}

class Linkix_Shortlinks_Repository {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_shortlinks';
    }

    public static function get_by_object($object_id, $object_type = 'post', $status = 'active') {
        global $wpdb;

        $table = self::table();

        if (null !== $status) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            return $wpdb->get_row(
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->prepare(
                    "SELECT * FROM {$table} WHERE object_id=%d AND object_type=%s AND status=%s ORDER BY id DESC LIMIT 1",
                    (int) $object_id,
                    (string) $object_type,
                    (string) $status
                )
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_row(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE object_id=%d AND object_type=%s ORDER BY id DESC LIMIT 1",
                (int) $object_id,
                (string) $object_type
            )
        );
    }

    public static function get_latest_by_object($object_id, $object_type = 'post') {
        return self::get_by_object($object_id, $object_type, null);
    }

    public static function get_by_slug($slug) {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_row(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT * FROM {$table} WHERE slug=%s LIMIT 1", (string) $slug)
        );
    }

    public static function get($id) {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_row(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1", (int) $id)
        );
    }

    public static function create($data) {
        global $wpdb;

        $now = current_time('mysql');
        // A slug or address the columns cannot hold (too long, invalid characters) is not saved: the
        // caller reports the failure instead of "Short link created.".
        $inserted = $wpdb->insert(
            self::table(),
            [
                'object_id'  => !empty($data['object_id']) ? (int) $data['object_id'] : null,
                'object_type'=> !empty($data['object_type']) ? (string) $data['object_type'] : null,
                'slug'       => (string) $data['slug'],
                'target_url' => (string) ($data['target_url'] ?? ''),
                'status'     => !empty($data['status']) ? (string) $data['status'] : 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        if (false === $inserted || (int) $wpdb->insert_id <= 0) {
            return false;
        }

        $row = self::get((int) $wpdb->insert_id);
        Linkix_Shortlinks_Qr_Engine::maybe_generate_for_shortlink($row);

        return $row;
    }

    public static function increment_click($id) {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->query(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("UPDATE {$table} SET click_count = click_count + 1 WHERE id=%d", (int) $id)
        );
    }

    public static function disable($id) {
        global $wpdb;
        return (bool) $wpdb->update(self::table(), ['status' => 'disabled', 'updated_at' => current_time('mysql')], ['id' => (int) $id], ['%s', '%s'], ['%d']);
    }

    public static function update_target($id, $target_url) {
        global $wpdb;
        return (bool) $wpdb->update(self::table(), ['target_url' => (string) $target_url, 'updated_at' => current_time('mysql')], ['id' => (int) $id], ['%s', '%s'], ['%d']);
    }

    public static function sync_active_target_for_object($object_id, $object_type, $target_url) {
        $row = self::get_by_object($object_id, $object_type);
        if (!$row) {
            return false;
        }

        return self::update_target($row->id, $target_url);
    }

    public static function regenerate_for_object($object_id, $object_type, $target_url) {
        $existing = self::get_by_object($object_id, $object_type);
        if ($existing) {
            self::disable($existing->id);
        }

        $slug = Linkix_Shortlinks_Generator::generate_unique_slug();

        return self::create([
            'object_id'  => $object_id,
            'object_type'=> $object_type,
            'slug'       => $slug,
            'target_url' => $target_url,
            'status'     => 'active',
        ]);
    }

    public static function update_row($id, array $data) {
        global $wpdb;

        $payload = [];
        $format  = [];

        foreach (['slug', 'target_url', 'status', 'object_type'] as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = (string) $data[$key];
                $format[]      = '%s';
            }
        }

        if (array_key_exists('object_id', $data)) {
            $payload['object_id'] = null === $data['object_id'] ? null : (int) $data['object_id'];
            $format[]             = '%d';
        }

        if (empty($payload)) {
            return false;
        }

        $payload['updated_at'] = current_time('mysql');
        $format[]              = '%s';

        return (bool) $wpdb->update(self::table(), $payload, ['id' => (int) $id], $format, ['%d']);
    }

    public static function delete($id) {
        global $wpdb;
        return (bool) $wpdb->delete(self::table(), ['id' => (int) $id], ['%d']);
    }

    public static function delete_by_object($object_id, $object_type) {
        global $wpdb;
        return (bool) $wpdb->delete(self::table(), ['object_id' => (int) $object_id, 'object_type' => (string) $object_type], ['%d', '%s']);
    }

    public static function count_all() {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    /**
     * WHERE clause and values of the Short Links search: the slug or the destination contains the term.
     *
     * @return array{0:string,1:array<int,string>}
     */
    protected static function search_clause($term) {
        global $wpdb;
        $term = trim((string) $term);
        if ($term === '') {
            return ['', []];
        }
        $like = '%' . $wpdb->esc_like($term) . '%';
        $slug_like = '%' . $wpdb->esc_like(sanitize_title($term)) . '%';
        return [' WHERE (slug LIKE %s OR slug LIKE %s OR target_url LIKE %s)', [$like, $slug_like, $like]];
    }

    /**
     * One page of short links, newest first, matching the search term ('' for all). The Short Links
     * screen pages through every link instead of showing only the latest 120.
     */
    public static function search($term, $per_page, $page) {
        global $wpdb;
        $table = self::table();
        list($where, $values) = self::search_clause($term);
        $per_page = max(1, (int) $per_page);
        $values[] = $per_page;
        $values[] = max(0, ((int) $page - 1) * $per_page);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where holds one %s placeholder per search value (search_clause()).
        return $wpdb->get_results($wpdb->prepare("SELECT id, object_id, object_type, slug, target_url, status, expires_at, click_count, created_at, updated_at FROM {$table}{$where} ORDER BY id DESC LIMIT %d OFFSET %d", $values)) ?: [];
    }

    /**
     * Number of short links matching the search term ('' for all).
     */
    public static function count_matching($term) {
        global $wpdb;
        $table = self::table();
        list($where, $values) = self::search_clause($term);
        if (!$values) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where holds one %s placeholder per search value (search_clause()).
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table}{$where}", $values));
    }

    /**
     * Counts of all short links for the Short Links screen, from one query.
     *
     * @return array{total:int,active:int,disabled:int,hits:int}
     */
    public static function summary() {
        global $wpdb;
        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN status = %s THEN 1 ELSE 0 END) AS active, COALESCE(SUM(click_count), 0) AS hits FROM {$table}", 'active'), ARRAY_A);
        $total = (int) ($row['total'] ?? 0);
        $active = (int) ($row['active'] ?? 0);
        return ['total' => $total, 'active' => $active, 'disabled' => $total - $active, 'hits' => (int) ($row['hits'] ?? 0)];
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

    /**
     * Short links with an ID above $after_id, in ID order, $limit at a time: the QR maintenance
     * job (Linkix_Scan_Jobs) walks every short link with it.
     */
    public static function after_id($after_id, $limit = 100) {
        global $wpdb;
        $table = self::table();
        $limit = max(1, min(1000, (int) $limit));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT id, slug FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", (int) $after_id, $limit)
        ) ?: [];
    }

    /**
     * The slugs among $slugs that short links use, compared the way the database compares
     * slugs, or null when the query fails: the QR orphan cleanup must not read a database
     * error as "no short link uses this file".
     */
    public static function existing_slugs(array $slugs) {
        global $wpdb;
        $table = self::table();
        $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs), 'strlen')));
        if (!$slugs) {
            return [];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $found = $wpdb->get_col(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare("SELECT slug FROM {$table} WHERE slug IN (" . implode(',', array_fill(0, count($slugs), '%s')) . ')', $slugs)
        );

        return $wpdb->last_error === '' ? array_map('strval', (array) $found) : null;
    }
}