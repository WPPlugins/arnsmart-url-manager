<?php
if (!defined('ABSPATH')) exit;
class Linkix_Schema {
    private const HEALTH_CHECK_INTERVAL = 6 * HOUR_IN_SECONDS;
    private const LOCK_OPTION = 'linkix_schema_lock';
    private const LOCK_TTL = MINUTE_IN_SECONDS;
    // The Linkix tables of a site, after its prefix and "linkix_"; ARN Smart Linkix keeps the first two.
    private const SITE_TABLE_NAMES = ['permalinks', 'smart_app_links', 'shortlinks', 'redirects', 'clicks', 'url_health', 'analytics_events', 'analytics_stats', 'bio_stats'];
    private static $checked_blogs = [];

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
        $bio_stats = $wpdb->prefix . 'linkix_bio_stats';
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
            KEY created_at (created_at),
            KEY visitor_lookup (ip_hash, created_at)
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
        $sql[] = "CREATE TABLE $bio_stats (
            bio_id BIGINT UNSIGNED NOT NULL,
            view_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            click_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (bio_id)
        ) $charset;";
        foreach ($sql as $query) {
            dbDelta($query);
        }
        // Bio page counts that earlier versions kept in the pages option move to their table.
        Linkix_Bio_Pages_Repository::migrate_option_counters();
        self::sync_pro_redirect_types();
        self::encode_redirect_paths();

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

    /**
     * Redirect rules saved as 302 by ARN Smart Linkix (Pro) keep their type here: Pro stores the
     * type in its own redirect_type column, this plugin reads redirect_code. Runs once, on the
     * first install that finds Pro's column.
     */
    private static function sync_pro_redirect_types(): void {
        global $wpdb;
        if (get_option('linkix_redirect_types_synced')) {
            return;
        }
        $table = $wpdb->prefix . 'linkix_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Column list of the plugin's own table during install.
        $columns = (array) $wpdb->get_col("SHOW FULL COLUMNS FROM {$table}");
        if (!in_array('redirect_type', $columns, true)) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time data move in the plugin's own table.
        $wpdb->query("UPDATE {$table} SET redirect_code = '302' WHERE redirect_type = 302 AND redirect_code <> '302'");
        update_option('linkix_redirect_types_synced', 1, false);
    }

    /**
     * Source Paths that 1.1.4 and earlier stored with raw UTF-8 ("café") get the percent-encoded form
     * Linkix_Security::redirect_path() stores now, the form a visitor's path is looked up in (by this
     * plugin and by ARN Smart Linkix). Raw, the table's collation made "café" catch the page /cafe/.
     * A path whose new form another rule already has stays as it is.
     */
    private static function encode_redirect_paths(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'linkix_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Data update of the plugin's own table during install.
        $rows = $wpdb->get_results("SELECT id, source_path FROM {$table}");
        foreach ((array) $rows as $row) {
            $path = (string) $row->source_path;
            if (!preg_match('/[\x80-\xff]/', $path)) {
                continue;
            }
            $encoded = Linkix_Security::redirect_path($path);
            if ($encoded === '' || $encoded === $path) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Data update of the plugin's own table during install.
            $taken = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE source_path=%s AND id<>%d LIMIT 1", $encoded, (int) $row->id));
            if (!$taken) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Data update of the plugin's own table during install.
                $wpdb->update($table, ['source_path' => $encoded], ['id' => (int) $row->id], ['%s'], ['%d']);
            }
        }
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
            $wpdb->prefix . 'linkix_bio_stats',
        ];

        if (defined('LINKIX_PATH') && is_readable(LINKIX_PATH . 'app/modules/permalinks/repository.php')) {
            $tables[] = $wpdb->prefix . 'linkix_permalinks';
        }

        if (defined('LINKIX_PATH') && is_readable(LINKIX_PATH . 'app/modules/smart-app-links/repository.php')) {
            $tables[] = $wpdb->prefix . 'linkix_smart_app_links';
        }

        return $tables;
    }

    /**
     * wpmu_drop_tables: a network site that is deleted takes its Linkix tables with it, this plugin's
     * and those ARN Smart Linkix keeps in the same database. Left behind, they kept the site's click log
     * and analytics events, and a new site that got the same ID took over its short links and redirects.
     *
     * @param string[] $tables  Tables WordPress drops with the site.
     * @param int      $site_id ID of the deleted site.
     */
    public static function drop_site_tables($tables, $site_id): array {
        global $wpdb;
        $tables = (array) $tables;
        $prefix = $wpdb->get_blog_prefix((int) $site_id);
        foreach (self::SITE_TABLE_NAMES as $name) {
            if (!in_array($prefix . 'linkix_' . $name, $tables, true)) {
                $tables[] = $prefix . 'linkix_' . $name;
            }
        }
        return $tables;
    }

    /**
     * Linkix tables of network sites that no longer exist, this plugin's and ARN Smart Linkix's. A site
     * is deleted from the network admin or WP-CLI in the main site's context, so where the plugin is
     * active only on single sites it is not loaded then and drop_site_tables() does not run: the
     * six-hourly table check of any site it runs on removes the tables. A table stays while its site ID
     * is still in the network, or while that ID still has an options table (another WordPress with the
     * same database and prefix).
     */
    public static function drop_deleted_sites_tables(): void {
        global $wpdb;
        if (!is_multisite()) {
            return;
        }
        $pattern = '/^' . preg_quote($wpdb->base_prefix, '/') . '([0-9]+)_linkix_(' . implode('|', self::SITE_TABLE_NAMES) . ')$/';
        $like = $wpdb->esc_like($wpdb->base_prefix) . '%' . $wpdb->esc_like('_linkix_') . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The live table list; runs only in the periodic table check.
        $found = (array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        $site_gone = [];
        foreach ($found as $table) {
            if (!preg_match($pattern, (string) $table, $match)) {
                continue;
            }
            $site_id = (int) $match[1];
            if (!isset($site_gone[$site_id])) {
                $site_gone[$site_id] = $site_id > 1 && !get_site($site_id);
                if ($site_gone[$site_id]) {
                    $options_table = $wpdb->get_blog_prefix($site_id) . 'options';
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Whether the site's options table still exists; runs only in the periodic table check.
                    $site_gone[$site_id] = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $options_table)) !== $options_table;
                }
            }
            if ($site_gone[$site_id]) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A Linkix table of a deleted network site; the name matched the pattern above.
                $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
            }
        }
    }

    public static function has_required_tables(): bool {
        global $wpdb;

        foreach (self::required_tables() as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema health check must verify custom tables directly; it runs only when maybe_install() is due.
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));

            if ($found !== $table) {
                return false;
            }
        }

        return true;
    }

    /**
     * Installs or repairs the tables. After a version change this runs once on the next
     * request of any kind, under a short lock, so new code never meets old tables. The
     * six-hourly table check with a matching version runs only on admin screens and cron;
     * visitor, AJAX and REST requests then run no schema query.
     */
    public static function maybe_install(): void {
        $blog_id = get_current_blog_id();
        if (isset(self::$checked_blogs[$blog_id])) {
            return;
        }
        self::$checked_blogs[$blog_id] = true;

        $installed_version = (string) get_option('linkix_db_version', '');
        $version_changed = $installed_version !== LINKIX_VERSION;
        if (!$version_changed && !self::is_maintenance_request()) {
            return;
        }
        $last_check = (int) get_option('linkix_schema_checked_at', 0);
        if (!$version_changed && $last_check > time() - self::HEALTH_CHECK_INTERVAL && $last_check <= time()) {
            return;
        }
        // A failed install (for example index length limits on older MySQL) is retried every ten minutes, not on every request.
        $retry_at = (int) get_option('linkix_schema_retry_at', 0);
        if ($retry_at > time()) {
            return;
        }
        if (!self::acquire_lock()) {
            return;
        }

        $tables_ok = !$version_changed && self::has_required_tables();
        if (!$tables_ok) {
            self::install();
            $tables_ok = self::has_required_tables();
        }

        if ($tables_ok) {
            update_option('linkix_schema_checked_at', time(), true);
            if ($retry_at) {
                delete_option('linkix_schema_retry_at');
            }
        } else {
            // install() has already stored the new version, so an older check time must not skip the retry.
            delete_option('linkix_schema_checked_at');
            update_option('linkix_schema_retry_at', time() + 10 * MINUTE_IN_SECONDS, false);
        }
        if (self::is_maintenance_request()) {
            self::drop_deleted_sites_tables();
        }
        delete_option(self::LOCK_OPTION);
    }

    /**
     * Admin screens (not admin-ajax), cron and WP-CLI may run the periodic table check.
     */
    private static function is_maintenance_request(): bool {
        if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            return true;
        }
        return is_admin() && !wp_doing_ajax();
    }

    /**
     * Best-effort lock so that concurrent requests after an update do not all run dbDelta;
     * a lock left by a request that died expires after a minute.
     */
    private static function acquire_lock(): bool {
        $locked_at = (int) get_option(self::LOCK_OPTION, 0);
        if ($locked_at > time() - self::LOCK_TTL && $locked_at <= time()) {
            return false;
        }
        update_option(self::LOCK_OPTION, time(), false);
        return true;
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
