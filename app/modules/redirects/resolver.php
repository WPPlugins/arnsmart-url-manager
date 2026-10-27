<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) exit;
class Linkix_Redirects_Resolver {
    public static function init() {
        add_action('template_redirect', [__CLASS__, 'maybe_resolve'], 1);
    }

    protected static function current_path() {
        $request_uri = Linkix_Security::safe_request_uri();
        if ($request_uri === '') return '';
        $path = wp_parse_url($request_uri, PHP_URL_PATH);
        $path = trim((string) $path, '/');
        $path = preg_replace('#/+#', '/', $path);
        return strtolower((string) $path);
    }

    public static function maybe_resolve() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        // Paths WordPress answers with 404 (a deleted page's old address) are redirected too.
        if (get_query_var('linkix_slug')) return;
        $method = strtoupper(sanitize_text_field((string) Linkix_Security::server_value('REQUEST_METHOD', 'GET')));
        if (!in_array($method, ['GET','HEAD'], true)) return;
        $path = self::current_path();
        if ($path === '') return;
        $redirect = Linkix_Redirects_Repository::get_by_source_path($path);
        if (!$redirect || empty($redirect->target_url)) return;
        $target = (string) $redirect->target_url;
        $target = Linkix_Security::validate_redirect_url($target);
        $target_path = trim((string) wp_parse_url($target, PHP_URL_PATH), '/');
        $target_path = strtolower((string) preg_replace('#/+#', '/', $target_path));
        if ($target === '' || $target_path === $path) return;
        Linkix_Redirects_Repository::increment_hit($redirect->id);
        global $wpdb;
        $clicks = $wpdb->prefix . 'linkix_clicks';
        $wpdb->insert($clicks, [
            'link_type' => 'redirect',
            'link_id' => $redirect->id,
            'request_uri' => Linkix_Security::safe_request_uri(),
            'referrer' => Linkix_Security::safe_referrer(),
            'clicked_at' => current_time('mysql')
        ]);
        if (class_exists('Linkix_Analytics_Collector')) {
            Linkix_Analytics_Collector::log_event('redirect_hit', [
                'group_type' => 'redirect',
                'group_key' => (string) $redirect->source_path,
                'path' => (string) $redirect->source_path,
                'target_url' => (string) $target,
            ]);
        }
        nocache_headers();
        $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
        $target_host = wp_parse_url($target, PHP_URL_HOST);
        if ($home_host && $target_host && strtolower($home_host) === strtolower($target_host)) {
            wp_safe_redirect($target, 301, 'Linkix');
        } else {
            wp_safe_redirect($target, 301, 'Linkix');
        }
        exit;
    }
}
