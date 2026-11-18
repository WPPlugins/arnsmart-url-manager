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

    /**
     * The destination of a rule. ARN Smart Linkix (Pro) can save a rule with a routing mode, kept in
     * its own columns of the same table: a time window with a fallback address, an address per device,
     * or a list of addresses visitors are rotated through. Such a rule goes where Linkix would send the
     * visitor; the rotation picks one of its addresses at random. Any other rule goes to its destination.
     */
    protected static function resolve_target($redirect) {
        $mode = sanitize_key((string) ($redirect->redirect_mode ?? 'standard'));
        if (in_array($mode, ['scheduled', 'device_scheduled', 'rotation_scheduled'], true) && !self::schedule_is_active($redirect)) {
            return (string) ($redirect->schedule_fallback_url ?? '');
        }
        if ($mode === 'device' || $mode === 'device_scheduled') {
            return self::resolve_device_target($redirect);
        }
        if ($mode === 'rotation' || $mode === 'rotation_scheduled') {
            return self::resolve_rotation_target($redirect);
        }
        return (string) ($redirect->target_url ?? '');
    }

    /**
     * Whether now is inside the rule's time window. Linkix stores the window in the site's local time
     * as Y-m-d H:i:s; an empty or unreadable end leaves that side open.
     */
    protected static function schedule_is_active($redirect) {
        $now = time();
        $start = self::schedule_timestamp($redirect->schedule_start ?? '');
        $end = self::schedule_timestamp($redirect->schedule_end ?? '');
        if ($start && $now < $start) {
            return false;
        }
        if ($end && $now > $end) {
            return false;
        }
        return true;
    }

    protected static function schedule_timestamp($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, wp_timezone());
        return $date ? $date->getTimestamp() : null;
    }

    /**
     * The device address for the visitor's user agent, in Linkix's order: iOS or Android, then mobile,
     * then desktop, then the rule's destination.
     */
    protected static function resolve_device_target($redirect) {
        $ua = strtolower((string) Linkix_Security::safe_user_agent());
        if (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false || strpos($ua, 'ipod') !== false) {
            $type = 'ios';
        } elseif (strpos($ua, 'android') !== false) {
            $type = 'android';
        } elseif ($ua !== '' && wp_is_mobile()) {
            $type = 'mobile';
        } else {
            $type = 'desktop';
        }
        $map = [
            'ios' => (string) ($redirect->device_ios_url ?? ''),
            'android' => (string) ($redirect->device_android_url ?? ''),
            'mobile' => (string) ($redirect->device_mobile_url ?? ''),
            'desktop' => (string) ($redirect->device_desktop_url ?? ''),
        ];
        $target = $map[$type];
        if ($target === '' && in_array($type, ['ios', 'android'], true)) {
            $target = $map['mobile'] ?: $map['desktop'];
        }
        if ($target === '' && $type === 'mobile') {
            $target = $map['desktop'];
        }
        return $target !== '' ? $target : (string) ($redirect->target_url ?? '');
    }

    protected static function resolve_rotation_target($redirect) {
        $urls = [];
        $decoded = json_decode((string) ($redirect->rotation_urls ?? ''), true);
        foreach ((array) $decoded as $url) {
            $url = is_string($url) ? Linkix_Security::validate_redirect_url($url) : '';
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        $urls = array_values(array_unique($urls));
        return $urls ? (string) $urls[array_rand($urls)] : (string) ($redirect->target_url ?? '');
    }

    /**
     * The custom permalinks table of ARN Smart Linkix on this site, or '' when there is none. Looked up
     * once per site and request, and only when a rule matched.
     */
    protected static function permalinks_table() {
        global $wpdb;
        static $tables = [];
        $table = $wpdb->prefix . 'linkix_permalinks';
        if (!array_key_exists($table, $tables)) {
            $tables[$table] = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table ? $table : '';
        }
        return $tables[$table];
    }

    /**
     * Whether this request is the WordPress address of a post that has an active custom permalink of
     * ARN Smart Linkix. The rule Linkix wrote from that address leads to the custom path, which answers
     * 404 here, so the post is shown at this address instead.
     */
    protected static function is_custom_permalink_post_address() {
        global $wpdb;
        if (!is_singular()) {
            return false;
        }
        $post = get_queried_object();
        $table = self::permalinks_table();
        if (!($post instanceof WP_Post) || $table === '') {
            return false;
        }
        $custom = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE object_id=%d AND object_type=%s AND is_active=1 LIMIT 1", (int) $post->ID, (string) $post->post_type));
        return $custom && Linkix_Security::is_current_address((string) get_permalink($post));
    }

    /**
     * A $target that is this site's address of an active custom permalink of ARN Smart Linkix becomes
     * the owner's WordPress address, its query string and fragment kept; '' when the owner is not
     * published. Any other $target is returned as it is.
     */
    protected static function custom_permalink_target_address($target) {
        global $wpdb;
        $parts = wp_parse_url((string) $target);
        $home_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        if (!is_array($parts) || empty($parts['host']) || strtolower((string) $parts['host']) !== strtolower($home_host)) {
            return $target;
        }
        $table = self::permalinks_table();
        $path = self::site_relative_path(Linkix_Security::redirect_path((string) ($parts['path'] ?? '')));
        $path = Linkix_Security::linkix_redirect_path(rawurldecode($path));
        if ($table === '' || $path === '') {
            return $target;
        }
        $owner = $wpdb->get_var($wpdb->prepare("SELECT object_id FROM {$table} WHERE normalized_permalink=%s AND is_active=1 ORDER BY id DESC LIMIT 1", $path));
        if (!$owner) {
            return $target;
        }
        $post = get_post((int) $owner);
        $address = ($post && $post->post_status === 'publish') ? (string) get_permalink($post) : '';
        if ($address === '') {
            return '';
        }
        if (!empty($parts['query'])) {
            $address .= (strpos($address, '?') === false ? '?' : '&') . $parts['query'];
        }
        if (isset($parts['fragment']) && $parts['fragment'] !== '') {
            $address .= '#' . $parts['fragment'];
        }
        return $address;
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
        // Rules saved with the full path ("blog/summer-sale") keep working, and so do rules ARN Smart
        // Linkix saved in its own form ("about.html" stored as "about-html") before the site returned here.
        $redirect = Linkix_Redirects_Repository::get_by_source_paths([
            $site_path,
            $path,
            Linkix_Security::linkix_redirect_path($site_path),
            Linkix_Security::linkix_redirect_path($path),
        ]);
        if (!$redirect || empty($redirect->target_url)) return;
        $target = Linkix_Security::validate_redirect_url(self::resolve_target($redirect));
        if ($target === '') return;
        // The destination is this very address (same scheme, host, port and path): following it would loop.
        // Another site with the same path is redirected.
        if (Linkix_Security::is_current_address($target)) return;
        // Custom permalinks of ARN Smart Linkix: this plugin does not serve them, so a post answers at its
        // WordPress address again. The rule Linkix wrote from that address to the custom path is skipped,
        // and a rule to a custom path goes to the post's WordPress address.
        if (self::is_custom_permalink_post_address()) return;
        $target = self::custom_permalink_target_address($target);
        if ($target === '' || Linkix_Security::is_current_address($target)) return;
        $target_host = wp_parse_url($target, PHP_URL_HOST);
        Linkix_Redirects_Repository::increment_hit($redirect->id);
        global $wpdb;
        $clicks = $wpdb->prefix . 'linkix_clicks';
        $click_fields = Linkix_Analytics_Collector::click_fields();
        $wpdb->insert($clicks, [
            'link_type' => 'redirect',
            'link_id' => $redirect->id,
            'request_uri' => $click_fields['request_uri'],
            'referrer' => $click_fields['referrer'],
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
