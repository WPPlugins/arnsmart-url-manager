<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) exit;
class Linkix_Shortlinks_Resolver {
    /** Short links looked up on this request, by slug (null: none), so the request filter and the resolver share one query. */
    private static $rows = [];

    public static function init() {
        add_action('init', [__CLASS__, 'add_rewrite']);
        add_filter('query_vars', function($vars){ $vars[]='linkix_slug'; return $vars; });
        add_filter('request', [__CLASS__, 'yield_to_wordpress']);
        add_action('template_redirect', [__CLASS__, 'maybe_resolve'], 0);
    }

    /**
     * A path under the prefix that is no short link but a real WordPress address (a child page of a
     * page named like the prefix) opens as WordPress would open it without this plugin.
     */
    public static function yield_to_wordpress($query_vars) {
        $slug = self::normalize_slug(Linkix_Security::scalar($query_vars['linkix_slug'] ?? ''));
        if ($slug === '' || self::find($slug)) {
            return $query_vars;
        }
        $wordpress = Linkix_Security::wordpress_query_vars((array) $query_vars);
        return null === $wordpress ? $query_vars : $wordpress;
    }

    /**
     * A slug with non-Latin letters is stored as sanitize_title() writes it (percent-encoded,
     * lowercase), so it matches in raw or encoded form; generated slugs mix upper and lower case
     * and are kept as they are.
     */
    private static function normalize_slug($slug) {
        return preg_match('/[\x80-\xff%]/', (string) $slug) ? sanitize_title((string) $slug) : sanitize_text_field((string) $slug);
    }

    private static function find($slug) {
        if (!array_key_exists($slug, self::$rows)) {
            self::$rows[$slug] = Linkix_Shortlinks_Repository::get_by_slug($slug);
        }
        return self::$rows[$slug];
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
        // A linkix_slug sent as a list (?linkix_slug[]=) is not a short link address.
        $slug = self::normalize_slug(Linkix_Security::scalar(get_query_var('linkix_slug')));
        if ($slug === '') return;
        $row = self::find($slug);
        if (!$row || $row->status !== 'active') {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        if (!empty($row->expires_at) && strtotime($row->expires_at) < time()) {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        $post_target = Linkix_Shortlinks_Service::post_target_for_row($row);
        $target = Linkix_Security::validate_redirect_url($post_target !== '' ? $post_target : (string) $row->target_url);
        // A destination that is this short link's own address would loop: 404, not counted.
        if (empty($target) || Linkix_Security::is_current_address($target)) {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        // Only a link that follows its post stores the address it now resolves to; any other link keeps
        // the destination an administrator saved.
        if ($post_target !== '' && !empty($row->target_url) && $row->target_url !== $target) {
            Linkix_Shortlinks_Repository::update_target($row->id, $target);
        }
        Linkix_Shortlinks_Repository::increment_click($row->id);
        global $wpdb;
        $clicks = $wpdb->prefix . 'linkix_clicks';
        $click_fields = Linkix_Analytics_Collector::click_fields();
        $wpdb->insert($clicks, [
            'link_type' => 'shortlink',
            'link_id' => $row->id,
            'request_uri' => $click_fields['request_uri'],
            'referrer' => $click_fields['referrer'],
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
