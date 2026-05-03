<?php
if (!defined('ABSPATH')) exit;
class Linkix_Schema {
    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $short = $wpdb->prefix . 'linkix_shortlinks';
        $redirects = $wpdb->prefix . 'linkix_redirects';
        $clicks = $wpdb->prefix . 'linkix_clicks';
        $health = $wpdb->prefix . 'linkix_url_health';
        $events = $wpdb->prefix . 'linkix_analytics_events';
        $stats = $wpdb->prefix . 'linkix_analytics_stats';
        $sql = [];
        $sql[] = "CREATE TABLE $short (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            object_id BIGINT UNSIGNED NULL,
            object_type VARCHAR(50) NULL,
            slug VARCHAR(191) NOT NULL,
            target_url TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            expires_at DATETIME NULL,
            click_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            KEY object_lookup (object_id, object_type),
            KEY status (status)
        ) $charset;";
        $sql[] = "CREATE TABLE $redirects (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_path VARCHAR(255) NOT NULL,
            target_url TEXT NOT NULL,
            redirect_code VARCHAR(3) NOT NULL DEFAULT '301',
            origin_type VARCHAR(20) NOT NULL DEFAULT 'manual',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY source_path (source_path),
            KEY status (status),
            KEY origin_type (origin_type)
        ) $charset;";
        $sql[] = "CREATE TABLE $clicks (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            link_type VARCHAR(20) NOT NULL,
            link_id BIGINT UNSIGNED NOT NULL,
            request_uri TEXT NULL,
            referrer TEXT NULL,
            clicked_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY link_lookup (link_type, link_id)
        ) $charset;";
        $sql[] = "CREATE TABLE $health (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            post_type VARCHAR(50) NOT NULL,
            intent VARCHAR(30) NOT NULL DEFAULT '',
            title TEXT NOT NULL,
            url TEXT NOT NULL,
            routing_safety SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            routing_label VARCHAR(32) NOT NULL DEFAULT '',
            readability_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            readability_label VARCHAR(32) NOT NULL DEFAULT '',
            alignment_label VARCHAR(20) NOT NULL DEFAULT '',
            risk VARCHAR(20) NOT NULL DEFAULT 'Low',
            conflict_status VARCHAR(40) NOT NULL DEFAULT 'No hard conflict',
            depth SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            issues TEXT NULL,
            scanned_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY post_id (post_id),
            KEY post_type (post_type),
            KEY routing_safety (routing_safety),
            KEY readability_score (readability_score),
            KEY risk (risk),
            KEY scanned_at (scanned_at)
        ) $charset;";
        $sql[] = "CREATE TABLE $events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(50) NOT NULL,
            object_type VARCHAR(50) NULL,
            object_id BIGINT UNSIGNED NULL,
            group_type VARCHAR(50) NOT NULL,
            group_key VARCHAR(191) NOT NULL,
            path TEXT NULL,
            target_url TEXT NULL,
            request_uri TEXT NULL,
            referrer TEXT NULL,
            referrer_host VARCHAR(191) NULL,
            source_type VARCHAR(30) NULL,
            device_type VARCHAR(30) NULL,
            ip_hash VARCHAR(64) NULL,
            user_agent TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_type (event_type),
            KEY group_lookup (group_type, group_key(191)),
            KEY object_lookup (object_type, object_id),
            KEY created_at (created_at)
        ) $charset;";
        $sql[] = "CREATE TABLE $stats (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_type VARCHAR(50) NOT NULL,
            group_key VARCHAR(191) NOT NULL,
            event_type VARCHAR(50) NOT NULL,
            object_type VARCHAR(50) NULL,
            object_id BIGINT UNSIGNED NULL,
            total_hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            unique_hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            first_seen_at DATETIME NULL,
            last_seen_at DATETIME NULL,
            last_source_type VARCHAR(30) NULL,
            last_device_type VARCHAR(30) NULL,
            last_referrer_host VARCHAR(191) NULL,
            last_path VARCHAR(255) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY stat_unique (group_type, group_key, event_type),
            KEY object_lookup (object_type, object_id),
            KEY total_hits (total_hits),
            KEY last_seen_at (last_seen_at)
        ) $charset;";
        foreach ($sql as $query) {
            dbDelta($query);
        }

        add_option('linkix_settings', ['prefix' => 's']);
        add_option('linkix_analytics_settings', self::safe_defaults('Linkix_Analytics_Module', [
            'enabled' => 1,
            'collect_shortlink_hits' => 1,
            'collect_redirect_hits' => 1,
            'collect_blocked_conflicts' => 1,
            'collect_unresolved_requests' => 1,
            'collect_referrer_data' => 1,
            'collect_device_data' => 1,
            'raw_logging_enabled' => 1,
            'retention_days' => 90,
        ]));
        add_option('linkix_qr_settings', self::safe_defaults('Linkix_Shortlinks_Qr_Engine', [
            'enabled'          => 1,
            'auto_generate'    => 1,
            'default_size'     => 512,
            'foreground_color' => '#111111',
            'background_color' => '#ffffff',
        ]));
        update_option('linkix_db_version', LINKIX_VERSION);
    }

    public static function required_tables(): array {
        global $wpdb;
        $tables = [
            $wpdb->prefix . 'linkix_shortlinks',
            $wpdb->prefix . 'linkix_redirects',
            $wpdb->prefix . 'linkix_clicks',
            $wpdb->prefix . 'linkix_url_health',
            $wpdb->prefix . 'linkix_analytics_events',
            $wpdb->prefix . 'linkix_analytics_stats',
        ];

        if (defined('LINKIX_PATH') && is_readable(LINKIX_PATH . 'app/modules/permalinks/repository.php')) {
            $tables[] = $wpdb->prefix . 'linkix_permalinks';
        }

        if (defined('LINKIX_PATH') && is_readable(LINKIX_PATH . 'app/modules/smart-app-links/repository.php')) {
            $tables[] = $wpdb->prefix . 'linkix_smart_app_links';
        }

        return $tables;
    }

    public static function has_required_tables(): bool {
        global $wpdb;

        foreach (self::required_tables() as $table) {
            $cache_key = 'linkix_table_exists_' . md5((string) $table);
            $found = wp_cache_get($cache_key, 'linkix_schema');

            if (false === $found) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema health check must verify custom tables directly.
                $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
                wp_cache_set($cache_key, $found, 'linkix_schema', MINUTE_IN_SECONDS);
            }

            if ($found !== $table) {
                return false;
            }
        }

        return true;
    }

    public static function maybe_install(): void {
        if (get_option('linkix_db_version') !== LINKIX_VERSION || !self::has_required_tables()) {
            self::install();
        }
    }

    private static function safe_defaults($class_name, array $fallback) {
        if (class_exists($class_name) && is_callable([$class_name, 'defaults'])) {
            $defaults = call_user_func([$class_name, 'defaults']);
            if (is_array($defaults)) {
                return $defaults;
            }
        }

        return $fallback;
    }
}
