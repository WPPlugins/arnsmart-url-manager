<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bio_Pages_Repository {
    const OPTION_KEY = 'linkix_bio_pages';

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

    public static function all() {
        $rows = self::rows();
        usort($rows, static function($a, $b){ return ((int)($b['id'] ?? 0)) <=> ((int)($a['id'] ?? 0)); });
        return $rows;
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
     * Adds one to a page's view or click counter. Visitor requests call this, so the stored
     * pages are re-read right before the write and only the counter changes: a visitor hit
     * never writes page settings read earlier in the request back over an admin's newer save.
     */
    public static function increment_counter($id, $field) {
        if (!in_array($field, ['view_count', 'click_count'], true)) {
            return;
        }
        wp_cache_delete(self::OPTION_KEY, 'options');
        $rows = self::rows();
        foreach ($rows as $idx => $row) {
            if ((int)($row['id'] ?? 0) === (int)$id) {
                $rows[$idx][$field] = (int)($row[$field] ?? 0) + 1;
                $rows[$idx]['updated_at'] = current_time('mysql');
                self::save_rows($rows);
                return;
            }
        }
    }

    public static function delete($id) {
        $rows = array_values(array_filter(self::rows(), static function($row) use ($id) {
            return (int)($row['id'] ?? 0) !== (int)$id;
        }));
        self::save_rows($rows);
        return true;
    }
}
