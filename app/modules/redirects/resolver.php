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
        return Linkix_Security::redirect_path((string) wp_parse_url($request_uri, PHP_URL_PATH));
    }

    /**
     * The request path relative to the site's home address. On a site in a subdirectory
     * (example.com/blog, a subdirectory network site) a Source Path is entered relative to the
     * site: "summer-sale" is /blog/summer-sale. Returns '' for the home page itself.
     */
    protected static function site_relative_path($path) {
        $home_path = Linkix_Security::redirect_path((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
        if ($home_path === '') {
            return $path;
        }
        if ($path === $home_path) {
            return '';
        }
        if (strpos($path, $home_path . '/') === 0) {
            return substr($path, strlen($home_path) + 1);
        }
        return $path;
    }

    public static function maybe_resolve() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        // Paths WordPress answers with 404 (a deleted page's old address) are redirected too.
        if (get_query_var('linkix_slug')) return;
        // WordPress answers /favicon.ico and /robots.txt itself; they need no redirect lookup.
        if (is_favicon() || is_robots()) return;
        $method = strtoupper(sanitize_text_field((string) Linkix_Security::server_value('REQUEST_METHOD', 'GET')));
        if (!in_array($method, ['GET','HEAD'], true)) return;
        $path = self::current_path();
        if ($path === '') return;
        $site_path = self::site_relative_path($path);
        if ($site_path === '') return;
        $redirect = Linkix_Redirects_Repository::get_by_source_path($site_path);
        if (!$redirect && $site_path !== $path) {
            // Rules saved with the full path ("blog/summer-sale") keep working.
            $redirect = Linkix_Redirects_Repository::get_by_source_path($path);
        }
        if (!$redirect || empty($redirect->target_url)) return;
        $target = (string) $redirect->target_url;
        $target = Linkix_Security::validate_redirect_url($target);
        if ($target === '') return;
        $target_path = Linkix_Security::redirect_path((string) wp_parse_url($target, PHP_URL_PATH));
        $request_scheme = is_ssl() ? 'https' : 'http';
        $request_origin = $request_scheme . '://' . Linkix_Security::server_value('HTTP_HOST');
        $target_host = wp_parse_url($target, PHP_URL_HOST);
        $target_scheme = strtolower((string) wp_parse_url($target, PHP_URL_SCHEME));
        $request_port = wp_parse_url($request_origin, PHP_URL_PORT) ?: ('https' === $request_scheme ? 443 : 80);
        $target_port = wp_parse_url($target, PHP_URL_PORT) ?: ('https' === $target_scheme ? 443 : 80);
        if (
            $target_path === $path
            && $target_scheme === $request_scheme
            && $target_port === $request_port
            && strtolower((string) $target_host) === strtolower((string) wp_parse_url($request_origin, PHP_URL_HOST))
        ) {
            return;
        }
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
        // The status code the rule was saved with on the Redirects screen (301 or 302).
        $status_code = ((int) ($redirect->redirect_code ?? 301) === 302) ? 302 : 301;
        // A rule may point to another site: allow only this target's host. The target comes
        // from the saved rule, never from the request, and passed validate_redirect_url() above.
        if ($target_host) {
            add_filter('allowed_redirect_hosts', static function ($hosts) use ($target_host) {
                $hosts[] = strtolower((string) $target_host);
                return array_values(array_unique(array_filter($hosts)));
            });
        }
        wp_safe_redirect($target, $status_code, 'Linkix');
        exit;
    }
}
