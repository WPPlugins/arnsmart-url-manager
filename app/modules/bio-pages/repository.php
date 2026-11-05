<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bio_Pages_Repository {
    const OPTION_KEY = 'linkix_bio_pages';
    const COUNTER_FIELDS = ['view_count', 'click_count'];

    /**
     * View and click counts live in their own table, one row per page, so a visitor hit is one
     * atomic statement and never rewrites the pages option. Linkix Pro uses the same table.
     */
    public static function counter_table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_bio_stats';
    }

    protected static function rows() {
        $rows = get_option(self::OPTION_KEY, []);
        return is_array($rows) ? $rows : [];
    }

    protected static function save_rows(array $rows) {
        update_option(self::OPTION_KEY, array_values($rows), false);
        return array_values($rows);
    }

    public static function count_all() {
        return count(self::rows());
    }

    /**
     * Every page with its view and click counts from the counter table (0 before the first hit).
     */
    public static function all() {
        $rows = self::rows();
        $counters = $rows ? self::counters() : [];
        foreach ($rows as $idx => $row) {
            $id = (int)($row['id'] ?? 0);
            foreach (self::COUNTER_FIELDS as $field) {
                $rows[$idx][$field] = (int)($counters[$id][$field] ?? 0);
            }
        }
        usort($rows, static function($a, $b){ return ((int)($b['id'] ?? 0)) <=> ((int)($a['id'] ?? 0)); });
        return $rows;
    }

    /**
     * Counts of every page, keyed by page ID.
     */
    protected static function counters() {
        global $wpdb;

        $table = self::counter_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads the plugin's own counter table; the counts change on every hit, so a cached answer would be stale.
        $results = $wpdb->get_results("SELECT bio_id, view_count, click_count FROM {$table}", ARRAY_A);

        $counters = [];
        foreach ((array) $results as $result) {
            $counters[(int) $result['bio_id']] = [
                'view_count' => (int) $result['view_count'],
                'click_count' => (int) $result['click_count'],
            ];
        }
        return $counters;
    }

    public static function next_id() {
        $max = 0;
        foreach (self::rows() as $row) {
            $max = max($max, (int)($row['id'] ?? 0));
        }
        return $max + 1;
    }

    public static function get($id) {
        foreach (self::rows() as $row) {
            if ((int)($row['id'] ?? 0) === (int)$id) {
                return $row;
            }
        }
        return null;
    }

    public static function get_by_slug($slug) {
        $slug = sanitize_title((string)$slug);
        foreach (self::rows() as $row) {
            if (sanitize_title((string)($row['slug'] ?? '')) === $slug) {
                return $row;
            }
        }
        return null;
    }

    public static function slug_exists($slug, $exclude_id = 0) {
        $slug = sanitize_title((string)$slug);
        foreach (self::rows() as $row) {
            if ((int)($row['id'] ?? 0) === (int)$exclude_id) continue;
            if (sanitize_title((string)($row['slug'] ?? '')) === $slug) return true;
        }
        return false;
    }

    public static function create(array $row) {
        $rows = self::rows();
        $row['id'] = self::next_id();
        $rows[] = $row;
        self::save_rows($rows);
        return $row;
    }

    public static function update($id, array $next) {
        $rows = self::rows();
        foreach ($rows as $idx => $row) {
            if ((int)($row['id'] ?? 0) === (int)$id) {
                $next['id'] = (int)$id;
                $rows[$idx] = $next;
                self::save_rows($rows);
                return $next;
            }
        }
        return null;
    }

    /**
     * Adds one to a page's view or click counter with one atomic statement. Visitor requests
     * call this; the pages option is neither read nor written.
     */
    public static function increment_counter($id, $field) {
        global $wpdb;

        if (!in_array($field, self::COUNTER_FIELDS, true) || (int)$id <= 0) {
            return;
        }
        $table = self::counter_table();
        // $field is one of the two counter columns checked above.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic counter on the plugin's own table; $field is one of two fixed column names.
        $wpdb->query(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic counter on the plugin's own table; $field is one of two fixed column names.
                "INSERT INTO {$table} (bio_id, {$field}) VALUES (%d, 1) ON DUPLICATE KEY UPDATE {$field} = {$field} + 1",
                (int)$id
            )
        );
    }

    /**
     * Moves the counts that earlier versions kept inside the pages option into the counter
     * table, then removes them from the option. Linkix_Schema::install() calls this once the
     * tables exist. Repeating it is harmless: a moved count can only raise the stored count
     * (GREATEST), never add to it, and the option is changed only after every count is stored.
     */
    public static function migrate_option_counters() {
        global $wpdb;

        $rows = self::rows();
        $table = self::counter_table();
        $found = false;
        foreach ($rows as $idx => $row) {
            $id = (int)($row['id'] ?? 0);
            foreach (self::COUNTER_FIELDS as $field) {
                if (!array_key_exists($field, $row)) {
                    continue;
                }
                $found = true;
                $count = (int)$row[$field];
                unset($rows[$idx][$field]);
                if ($id <= 0 || $count <= 0) {
                    continue;
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time move of stored counts into the plugin's own table during install; $field is a fixed column name.
                $stored = $wpdb->query(
                    $wpdb->prepare(
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time move of stored counts into the plugin's own table during install; $field is a fixed column name.
                        "INSERT INTO {$table} (bio_id, {$field}) VALUES (%d, %d) ON DUPLICATE KEY UPDATE {$field} = GREATEST({$field}, VALUES({$field}))",
                        $id,
                        $count
                    )
                );
                if ($stored === false) {
                    // The counts stay in the option; the next install() moves them.
                    return;
                }
            }
        }
        if ($found) {
            self::save_rows($rows);
        }
    }

    public static function delete($id) {
        global $wpdb;

        $rows = array_values(array_filter(self::rows(), static function($row) use ($id) {
            return (int)($row['id'] ?? 0) !== (int)$id;
        }));
        self::save_rows($rows);
        // A new page may get the same ID again (next_id()), so the counts go with the page.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes the deleted page's row from the plugin's own counter table.
        $wpdb->delete(self::counter_table(), ['bio_id' => (int)$id], ['%d']);
        return true;
    }
}
