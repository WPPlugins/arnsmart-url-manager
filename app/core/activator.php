<?php
if (!defined('ABSPATH')) exit;

class Linkix_Activator {

    public static function activate($network_wide = false): void {
        if (is_multisite() && $network_wide) {
			$offset = 0;
			do {
				$site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
				foreach ($site_ids as $site_id) {
					switch_to_blog((int) $site_id);
					self::activate_current_site(false);
					restore_current_blog();
				}
				$offset += count($site_ids);
			} while (100 === count($site_ids));
            return;
        }

        self::activate_current_site(true);
    }

    public static function activate_current_site(bool $flush = true): void {
        Linkix_Schema::install();

        if (class_exists('Linkix_Analytics_Retention')) {
            Linkix_Analytics_Retention::schedule();
        }

        self::register_rewrites();
        update_option('linkix_rewrite_version', LINKIX_VERSION, false);

        if ($flush) {
            flush_rewrite_rules(false);
        }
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
        self::activate_current_site(true);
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
