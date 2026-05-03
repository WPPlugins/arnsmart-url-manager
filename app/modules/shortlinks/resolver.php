<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) exit;
class Linkix_Shortlinks_Resolver {
    public static function init() {
        add_action('init', [__CLASS__, 'add_rewrite']);
        add_filter('query_vars', function($vars){ $vars[]='linkix_slug'; return $vars; });
        add_action('template_redirect', [__CLASS__, 'maybe_resolve'], 0);
    }
    public static function add_rewrite() {
        global $wp_rewrite;

        if (!is_object($wp_rewrite)) {
            return;
        }

        $settings = get_option('linkix_settings', ['prefix'=>'s']);
        $prefix = preg_quote(trim($settings['prefix'] ?? 's', '/'), '#');
        add_rewrite_rule('^' . $prefix . '/([^/]+)/?$', 'index.php?linkix_slug=$matches[1]', 'top');
    }
    public static function maybe_resolve() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        $method = strtoupper(sanitize_text_field((string) Linkix_Security::server_value('REQUEST_METHOD', 'GET')));
        if (!in_array($method, ['GET','HEAD'], true)) return;
        $slug = get_query_var('linkix_slug');
        if (!$slug) return;
        $slug = sanitize_text_field($slug);
        $row = Linkix_Shortlinks_Repository::get_by_slug($slug);
        if (!$row || $row->status !== 'active') {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        if (!empty($row->expires_at) && strtotime($row->expires_at) < time()) {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        $target = Linkix_Shortlinks_Service::resolve_target_for_row($row);
        $target = Linkix_Security::validate_redirect_url($target);
        if (empty($target)) {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        if (!empty($row->target_url) && $row->target_url !== $target) {
            Linkix_Shortlinks_Repository::update_target($row->id, $target);
        }
        Linkix_Shortlinks_Repository::increment_click($row->id);
        global $wpdb;
        $clicks = $wpdb->prefix . 'linkix_clicks';
        $wpdb->insert($clicks, [
            'link_type' => 'shortlink',
            'link_id' => $row->id,
            'request_uri' => Linkix_Security::safe_request_uri(),
            'referrer' => Linkix_Security::safe_referrer(),
            'clicked_at' => current_time('mysql')
        ]);
        if (class_exists('Linkix_Analytics_Collector')) {
            Linkix_Analytics_Collector::log_event('shortlink_hit', [
                'group_type' => 'shortlink',
                'group_key' => (string) $row->slug,
                'object_type' => (string) $row->object_type,
                'object_id' => (int) $row->object_id,
                'path' => '/' . trim((string) $slug, '/') . '/',
                'target_url' => (string) $target,
            ]);
        }
        nocache_headers();
        $target_host = wp_parse_url($target, PHP_URL_HOST);
        $added_host_filter = false;

        if ($target_host) {
            $added_host_filter = true;
            add_filter('allowed_redirect_hosts', static function ($hosts) use ($target_host) {
                $hosts[] = strtolower((string) $target_host);
                return array_values(array_unique(array_filter($hosts)));
            });
        }

        wp_safe_redirect($target, 302, 'Linkix');
        exit;
    }
}
