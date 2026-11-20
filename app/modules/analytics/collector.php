<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Collector {
    // One visitor (IP hash) records at most this many 404s per window, so random paths cannot fill the analytics tables.
    private const UNRESOLVED_LIMIT = 30;
    private const UNRESOLVED_WINDOW = 10 * MINUTE_IN_SECONDS;
    // Random secret of this site for the IP hash, made on first use.
    private const IP_HASH_KEY_OPTION = 'linkix_analytics_ip_key';

    public static function init() {
        add_action('template_redirect', [__CLASS__, 'maybe_log_unresolved'], 99);
    }

    public static function enabled_for($event_type) {
        $settings = Linkix_Analytics_Module::settings();
        if (empty($settings['enabled'])) return false;
        $map = [
            'shortlink_hit' => 'collect_shortlink_hits',
            'redirect_hit' => 'collect_redirect_hits',
            'blocked_conflict' => 'collect_blocked_conflicts',
            'unresolved_request' => 'collect_unresolved_requests',
        ];
        return !empty($settings[$map[$event_type] ?? 'enabled']);
    }

    public static function log_event($event_type, array $args = []) {
        if (!self::enabled_for($event_type)) return;
        $settings = Linkix_Analytics_Module::settings();
        // Kept only as far as the statistics need them: the referrer and the request without their
        // query strings, the user agent only as the device type.
        $referrer = !empty($settings['collect_referrer_data']) ? Linkix_Security::address_without_query((string) ($args['referrer'] ?? (Linkix_Security::safe_referrer()))) : '';
        $user_agent = !empty($settings['collect_device_data']) ? (string) (Linkix_Security::safe_user_agent()) : '';
        $ip = sanitize_text_field((string) Linkix_Security::server_value('REMOTE_ADDR', ''));
        $ip_hash = $ip !== '' ? hash_hmac('sha256', $ip, self::ip_hash_key()) : '';
        $group_type = (string) ($args['group_type'] ?? 'path');
        $group_key = (string) ($args['group_key'] ?? ($args['path'] ?? ($args['request_uri'] ?? '')));
        if ($group_key === '') $group_key = $event_type;
        $created = current_time('mysql');
        $request_uri = Linkix_Security::address_without_query(Linkix_Security::safe_request_uri($args['request_uri'] ?? null));
        $target_url = !empty($args['target_url']) ? Linkix_Security::validate_redirect_url((string) $args['target_url']) : '';
        $event = [
            'event_type' => $event_type,
            'object_type' => !empty($args['object_type']) ? (string) $args['object_type'] : null,
            'object_id' => !empty($args['object_id']) ? (int) $args['object_id'] : null,
            'group_type' => $group_type,
            'group_key' => substr($group_key, 0, 191),
            'path' => substr((string) ($args['path'] ?? ''), 0, 255),
            'target_url' => $target_url,
            'request_uri' => $request_uri,
            'referrer' => $referrer,
            'referrer_host' => $referrer ? strtolower((string) wp_parse_url($referrer, PHP_URL_HOST)) : '',
            'source_type' => Linkix_Analytics_Source_Classifier::classify($referrer),
            'device_type' => Linkix_Analytics_Device_Detector::detect($user_agent),
            'ip_hash' => $ip_hash,
            'created_at' => $created,
            'is_unique' => false,
        ];
        // 404s over the visitor's limit are dropped before any write. The count reads the raw log, the only place the IP hash is kept.
        if (
            $event_type === 'unresolved_request'
            && !empty($settings['raw_logging_enabled'])
            && Linkix_Analytics_Repository::visitor_limit_reached($event, self::UNRESOLVED_WINDOW, self::UNRESOLVED_LIMIT)
        ) {
            return;
        }
        // Unique means the first hit of this visitor for this group and event within a day; it needs the raw log to look back.
        if (!empty($settings['raw_logging_enabled'])) {
            $event['is_unique'] = !Linkix_Analytics_Repository::visitor_seen($event, DAY_IN_SECONDS);
            Linkix_Analytics_Repository::insert_event($event);
        }
        Linkix_Analytics_Repository::update_stat($event);
    }

    /**
     * Secret for the visitor IP hash: made once per site and kept in the plugin's own option, not
     * derived from the WordPress salts. The hash only links a visitor's hits within a day.
     */
    private static function ip_hash_key() {
        $key = (string) get_option(self::IP_HASH_KEY_OPTION, '');
        if ($key === '') {
            $key = bin2hex(random_bytes(32));
            // Another request may have stored its key first; that one is used.
            if (!add_option(self::IP_HASH_KEY_OPTION, $key, '', 'yes')) {
                $key = (string) get_option(self::IP_HASH_KEY_OPTION, $key);
            }
        }
        return $key;
    }

    /**
     * Request and referrer of a row in the click log (short links, redirects): without query
     * strings, and the referrer only while "Store referrer classification" is on.
     */
    public static function click_fields() {
        $settings = Linkix_Analytics_Module::settings();
        return [
            'request_uri' => Linkix_Security::address_without_query(Linkix_Security::safe_request_uri()),
            'referrer' => !empty($settings['collect_referrer_data']) ? Linkix_Security::address_without_query(Linkix_Security::safe_referrer()) : '',
        ];
    }

    public static function maybe_log_unresolved() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        if (!is_404()) return;
        // Crawler 404 probes are not visitor demand and would turn every bot sweep into database writes.
        if (Linkix_Analytics_Device_Detector::detect(Linkix_Security::safe_user_agent()) === 'bot') return;
        self::log_event('unresolved_request', [
            'group_type' => 'path',
            'group_key' => trim((string) wp_parse_url((string) (Linkix_Security::safe_request_uri()), PHP_URL_PATH), '/'),
            'path' => trim((string) wp_parse_url((string) (Linkix_Security::safe_request_uri()), PHP_URL_PATH), '/'),
        ]);
    }
}
