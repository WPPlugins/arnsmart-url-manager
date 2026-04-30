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

    public static function delete($id) {
        $rows = array_values(array_filter(self::rows(), static function($row) use ($id) {
            return (int)($row['id'] ?? 0) !== (int)$id;
        }));
        self::save_rows($rows);
        return true;
    }
}
