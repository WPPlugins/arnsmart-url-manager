<?php
if (!defined('ABSPATH')) exit;
class Linkix_Shortlinks_Service {
    public static function settings() {
        $settings = get_option('linkix_settings', []);
        return wp_parse_args($settings, ['prefix'=>'s']);
    }

    public static function sanitize_slug($slug) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '') {
            // An empty slug (the Short Links form leaves it optional) gets a random 5-character slug from
            // the generator of the editor's Create Short Link, which skips used and reserved slugs.
            $slug = Linkix_Shortlinks_Generator::generate_unique_slug();
        }
        return $slug;
    }

    public static function unique_slug($slug, $exclude_id = 0) {
        $slug = self::sanitize_slug($slug);
        $base = $slug;
        $i = 2;
        while (true) {
            $existing = Linkix_Shortlinks_Repository::get_by_slug($slug);
            if (!$existing || (int) ($existing->id ?? 0) === (int) $exclude_id) {
                return $slug;
            }
            $slug = $base . '-' . $i;
            $i++;
        }
    }

    public static function create_manual($slug, $target_url, $status = 'active', $object_type = 'manual', $object_id = null) {
        $slug = trim((string) $slug);
        $target_url = esc_url_raw((string) $target_url);
        if ($target_url === '') {
            return new WP_Error('invalid_target', __('Please enter a valid target URL.', 'arnsmart-url-manager'));
        }
        $status = $status === 'disabled' ? 'disabled' : 'active';
        return Linkix_Shortlinks_Repository::create([
            'slug' => self::unique_slug($slug),
            'target_url' => $target_url,
            'status' => $status,
            'object_type' => (string) $object_type,
            'object_id' => $object_id ? (int) $object_id : null,
        ]);
    }

    public static function update_manual($id, $slug, $target_url, $status = 'active') {
        $row = Linkix_Shortlinks_Repository::get((int) $id);
        if (!$row) {
            return new WP_Error('not_found', __('Short link not found.', 'arnsmart-url-manager'));
        }
        $target_url = esc_url_raw((string) $target_url);
        if ($target_url === '') {
            return new WP_Error('invalid_target', __('Please enter a valid target URL.', 'arnsmart-url-manager'));
        }
        $ok = Linkix_Shortlinks_Repository::update_row((int) $id, [
            'slug' => self::unique_slug($slug, (int) $id),
            'target_url' => $target_url,
            'status' => $status === 'disabled' ? 'disabled' : 'active',
        ]);
        if (!$ok) {
            return new WP_Error('update_failed', __('Could not update short link.', 'arnsmart-url-manager'));
        }
        $updated = Linkix_Shortlinks_Repository::get((int) $id);
        // A new slug needs its own QR image; the QR encodes the short URL.
        Linkix_Shortlinks_Qr_Engine::maybe_generate_for_shortlink($updated);
        return $updated;
    }

    public static function delete_manual($id) {
        return Linkix_Shortlinks_Repository::delete((int) $id);
    }

    public static function short_url($slug) {
        // With the "Plain" permalink structure there are no rewrite rules (and Apache has no
        // WordPress .htaccess block), so the address carries the slug as a query variable.
        if ('' === (string) get_option('permalink_structure')) {
            return add_query_arg('linkix_slug', rawurlencode((string) $slug), home_url('/'));
        }
        $prefix = trim(self::settings()['prefix'], '/');
        return home_url('/' . $prefix . '/' . $slug . '/');
    }

    public static function effective_target_for_post($post_id) {
        return get_permalink($post_id);
    }

    public static function resolve_target_for_row($row) {
        if (!$row) return '';
        if (!empty($row->object_id) && !empty($row->object_type)) {
            $post = get_post((int) $row->object_id);
            if ($post && $post->post_status === 'publish') {
                return self::effective_target_for_post((int) $row->object_id);
            }
        }
        return (string) ($row->target_url ?? '');
    }

    public static function get_or_create_for_post($post_id) {
        $post = get_post($post_id);
        if (!$post) return new WP_Error('not_found', 'Post not found');
        $existing = Linkix_Shortlinks_Repository::get_by_object($post_id, $post->post_type);
        if ($existing) {
            $target = self::effective_target_for_post($post_id);
            if (!empty($target) && $existing->target_url !== $target) {
                Linkix_Shortlinks_Repository::update_target($existing->id, $target);
                $existing = Linkix_Shortlinks_Repository::get($existing->id);
            }
            return $existing;
        }
        $slug = Linkix_Shortlinks_Generator::generate_unique_slug();
        return Linkix_Shortlinks_Repository::create([
            'object_id' => $post_id,
            'object_type' => $post->post_type,
            'slug' => $slug,
            'target_url' => self::effective_target_for_post($post_id),
        ]);
    }

    public static function regenerate_for_post($post_id) {
        $post = get_post($post_id);
        if (!$post) return new WP_Error('not_found', 'Post not found');
        $target = self::effective_target_for_post($post_id);
        return Linkix_Shortlinks_Repository::regenerate_for_object($post_id, $post->post_type, $target);
    }

    public static function sync_targets_for_post($post_id) {
        $post = get_post($post_id);
        if (!$post) return false;
        $target = self::effective_target_for_post($post_id);
        return Linkix_Shortlinks_Repository::sync_active_target_for_object($post_id, $post->post_type, $target);
    }

    public static function panel_data($post_id) {
        $post = get_post($post_id);
        if (!$post) return new WP_Error('not_found', 'Post not found');
        $row = Linkix_Shortlinks_Repository::get_by_object($post_id, $post->post_type);
        $main_url = self::effective_target_for_post($post_id);
        return [
            'post_id' => (int) $post_id,
            'main_url' => $main_url,
            'row' => $row,
        ];
    }
}
