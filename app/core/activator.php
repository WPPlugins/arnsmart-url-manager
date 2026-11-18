<?php
if (!defined('ABSPATH')) exit;

class Linkix_Activator {

    public static function activate($network_wide = false): void {
        if (is_multisite() && $network_wide) {
            self::for_each_other_site([__CLASS__, 'activate_current_site']);
            // The site the network activation runs on is set up in its own context, its rules included.
            self::activate_current_site(true);
            return;
        }

        self::activate_current_site(true);
    }

    /**
     * Deactivation on this site, or on every site of the network.
     */
    public static function deactivate($network_wide = false): void {
        if (is_multisite() && $network_wide) {
            self::for_each_other_site([__CLASS__, 'deactivate_current_site']);
            self::deactivate_current_site(true);
            return;
        }

        self::deactivate_current_site(true);
    }

    /**
     * Runs $callback(false) inside switch_to_blog() for every site of the network except the current one.
     */
    private static function for_each_other_site(callable $callback): void {
        $current_site_id = get_current_blog_id();
		$offset = 0;
		do {
			$site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
			foreach ($site_ids as $site_id) {
				if ((int) $site_id === $current_site_id) {
					continue;
				}
				switch_to_blog((int) $site_id);
				call_user_func($callback, false);
				restore_current_blog();
			}
			$offset += count($site_ids);
		} while (100 === count($site_ids));
    }

    /**
     * The rules marker (linkix_rewrite_version) goes with the rules: the plugin can come back without
     * its activation hook running (activated while ARN Smart Linkix is installed, which then defines the
     * Linkix constants on that request), and its next admin request then writes the rules again.
     *
     * @param bool $flush False for another site of the network, inside switch_to_blog() (see
     *                    activate_current_site()): its stored rules are cleared and rebuilt without
     *                    Linkix on its next request.
     */
    public static function deactivate_current_site(bool $flush = true): void {
        if (wp_next_scheduled('linkix_analytics_cleanup')) {
            wp_clear_scheduled_hook('linkix_analytics_cleanup');
        }
        Linkix_Scan_Jobs::clear();
        delete_option('linkix_rewrite_version');
        if (!$flush) {
            delete_option('rewrite_rules');
            return;
        }
        // Linkix's rules must not outlive the plugin: kept, the short link and Bio addresses (and real
        // pages under those prefixes) answered wrongly without Linkix.
        self::remove_rewrites();
        flush_rewrite_rules();
    }

    /**
     * Takes Linkix's rules out of this request's rewrite object, so that the flush that follows
     * stores the site's rules without them.
     */
    public static function remove_rewrites(): void {
        global $wp_rewrite;

        if (!is_object($wp_rewrite)) {
            return;
        }

        foreach (['extra_rules_top', 'extra_rules'] as $property) {
            foreach ((array) $wp_rewrite->{$property} as $regex => $query) {
                if (is_string($query) && 0 === strpos($query, 'index.php?linkix_')) {
                    unset($wp_rewrite->{$property}[$regex]);
                }
            }
        }
    }

    /**
     * @param bool $flush False for a site set up inside switch_to_blog() (network activation, a new
     *                    network site): the rewrite object still holds the current site's permalink
     *                    structure and Linkix rules there, so flushing would store them for this site.
     *                    Its stored rules are cleared instead and WordPress rebuilds them, Linkix's
     *                    included, on the site's next request in its own context; linkix_rewrite_version
     *                    stays unset so that the site's next admin request refreshes them once more.
     */
    public static function activate_current_site(bool $flush = true): void {
        Linkix_Schema::install();

        if (class_exists('Linkix_Analytics_Retention')) {
            Linkix_Analytics_Retention::schedule();
        }

        if (!$flush) {
            delete_option('linkix_rewrite_version');
            delete_option('rewrite_rules');
            return;
        }

        self::register_rewrites();
        update_option('linkix_rewrite_version', LINKIX_VERSION, false);
        flush_rewrite_rules(false);
    }

    /**
     * Installs Linkix on a site created in a network where the plugin is network-active.
     *
     * @param WP_Site $new_site The site passed by the wp_initialize_site hook.
     */
    public static function install_for_new_site($new_site): void {
        if (!$new_site instanceof WP_Site) {
            return;
        }

        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if (!is_plugin_active_for_network(plugin_basename(LINKIX_FILE))) {
            return;
        }

        switch_to_blog((int) $new_site->blog_id);
        self::activate_current_site(false);
        restore_current_blog();
    }

    public static function register_rewrites(): void {
        global $wp_rewrite;

        if (!is_object($wp_rewrite)) {
            add_action('init', [__CLASS__, 'register_rewrites'], 20);
            return;
        }

        if (class_exists('Linkix_Shortlinks_Resolver')) {
            Linkix_Shortlinks_Resolver::add_rewrite();
        }
        if (class_exists('Linkix_Bio_Pages_Resolver')) {
            Linkix_Bio_Pages_Resolver::add_rewrite();
        }
    }
}
