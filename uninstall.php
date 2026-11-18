<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$linkix_start_blog_id = get_current_blog_id();

/**
 * Removes Linkix data from the current site according to that site's own cleanup choice.
 * A site where ARN Smart Linkix (Pro) is active keeps everything: Pro uses the same
 * tables, options and scheduled events.
 *
 * Returns whether the site chose to delete its data.
 */
$linkix_uninstall_site = static function () use ($linkix_start_blog_id) {
    global $wpdb;

    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    if (is_plugin_active('arn-linkix/arn-linkix.php')) {
        return false;
    }

    $linkix_cleanup         = (bool) get_option('linkix_cleanup_on_uninstall', 0);
    $linkix_delete_qr_files = (bool) get_option('linkix_cleanup_delete_qr_files', 0);
    $linkix_had_rewrites    = false !== get_option('linkix_rewrite_version', false);

    wp_clear_scheduled_hook('linkix_analytics_cleanup');
    wp_unschedule_hook('linkix_scan_job_step');
    delete_option('linkix_scan_job_url_health');
    delete_option('linkix_scan_job_qr_maintenance');

    delete_option('linkix_cleanup_on_uninstall');
    delete_option('linkix_cleanup_delete_qr_files');

    if ($linkix_cleanup) {
        // Drop plugin tables. The list also holds the tables of ARN Smart Linkix: a site that moved
        // between the two plugins shares one set of Linkix data, so "delete data" removes all of it.
        $linkix_tables = [
            $wpdb->prefix . 'linkix_permalinks',
            $wpdb->prefix . 'linkix_smart_app_links',
            $wpdb->prefix . 'linkix_shortlinks',
            $wpdb->prefix . 'linkix_redirects',
            $wpdb->prefix . 'linkix_clicks',
            $wpdb->prefix . 'linkix_url_health',
            $wpdb->prefix . 'linkix_analytics_events',
            $wpdb->prefix . 'linkix_analytics_stats',
            $wpdb->prefix . 'linkix_bio_stats',
        ];
        foreach ($linkix_tables as $linkix_table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Cleanup of plugin-owned tables during uninstall.
            $wpdb->query("DROP TABLE IF EXISTS {$linkix_table}");
        }

        // Delete options.
        $linkix_options = [
            'linkix_db_version',
            'linkix_schema_checked_at',
            'linkix_schema_retry_at',
            'linkix_schema_lock',
            'linkix_redirect_types_synced',
            'linkix_rewrite_version',
            'linkix_settings',
            'linkix_modules',
            'linkix_qr_settings',
            'linkix_qr_registry',
            'linkix_custom_qr_items',
            'linkix_analytics_settings',
            'linkix_url_health_last_scan',
            'linkix_bio_settings',
            'linkix_bio_pages',
            // Options ARN Smart Linkix kept in the same database.
            'linkix_redirect_codes_synced',
            'linkix_rewrite_state',
            'linkix_permalink_index',
            'linkix_qr_template_layouts',
            'linkix_qr_template_styles',
            'linkix_canonical_settings',
            'linkix_broken_link_last_scan',
            'linkix_broken_link_scan_results',
            'linkix_scan_job_broken_links',
        ];
        foreach ($linkix_options as $linkix_option) {
            delete_option($linkix_option);
        }

        // Remove uploaded QR files if the user opted in: short link QR images (linkix-qr)
        // and the bio page and custom QR images (linkix/qr).
        if ($linkix_delete_qr_files) {
            $linkix_uploads = wp_upload_dir();

            if (!function_exists('WP_Filesystem')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            global $wp_filesystem;
            WP_Filesystem();

            if (is_object($wp_filesystem)) {
                // linkix/fonts holds the Bio page fonts ARN Smart Linkix stored.
                foreach (['linkix-qr', 'linkix/qr', 'linkix/fonts'] as $linkix_upload_subdir) {
                    $linkix_qr_dir = trailingslashit($linkix_uploads['basedir']) . $linkix_upload_subdir;
                    if (is_dir($linkix_qr_dir)) {
                        $wp_filesystem->rmdir($linkix_qr_dir, true);
                    }
                }
                // The parent of linkix/qr goes too once it is empty; anything else in it stays.
                $linkix_parent_dir = trailingslashit($linkix_uploads['basedir']) . 'linkix';
                if (is_dir($linkix_parent_dir) && array() === (array) $wp_filesystem->dirlist($linkix_parent_dir)) {
                    $wp_filesystem->rmdir($linkix_parent_dir);
                }
            }
        }
    }

    // Rewrite rules can only be rebuilt for the site this request runs on; other sites
    // that had Linkix rules rebuild them on their next request.
    if (get_current_blog_id() === $linkix_start_blog_id) {
        flush_rewrite_rules(false);
    } elseif ($linkix_had_rewrites) {
        delete_option('rewrite_rules');
    }

    return $linkix_cleanup;
};

// Sites that chose to delete their data, and every site of the network.
$linkix_cleaned_site_ids = [];
$linkix_all_site_ids = [];

if (is_multisite()) {
    // Every site of the network, in batches, each by its own cleanup choice.
    $linkix_offset = 0;
    do {
        $linkix_site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $linkix_offset]);
        foreach ($linkix_site_ids as $linkix_site_id) {
            $linkix_all_site_ids[] = (int) $linkix_site_id;
            switch_to_blog((int) $linkix_site_id);
            if ($linkix_uninstall_site()) {
                $linkix_cleaned_site_ids[] = (int) $linkix_site_id;
            }
            restore_current_blog();
        }
        $linkix_offset += count($linkix_site_ids);
    } while (100 === count($linkix_site_ids));
} elseif ($linkix_uninstall_site()) {
    $linkix_cleaned_site_ids[] = get_current_blog_id();
}

// Tables of network sites deleted before this plugin added the Linkix tables to the ones WordPress
// drops with a site (Linkix_Schema::drop_site_tables()), or while it was not loaded (active only on
// single sites). They belong to no site, so they go whatever the sites chose, also when the deleted
// site was the only one with the plugin. An ID that still has an options table is not a deleted site
// (another WordPress with the same database and prefix) and keeps its tables. The tables of existing
// sites follow each site's own choice above. The same check as Linkix_Schema::drop_deleted_sites_tables(),
// written out: a Linkix_Schema loaded here may be the one of ARN Smart Linkix.
if (is_multisite()) {
    global $wpdb;
    $linkix_leftover = '/^' . preg_quote($wpdb->base_prefix, '/') . '([0-9]+)_linkix_(permalinks|shortlinks|redirects|clicks|url_health|analytics_events|analytics_stats|smart_app_links|bio_stats)$/';
    $linkix_like = $wpdb->esc_like($wpdb->base_prefix) . '%' . $wpdb->esc_like('_linkix_') . '%';
    $linkix_site_gone = [];
    foreach ((array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $linkix_like)) as $linkix_table) {
        if (!preg_match($linkix_leftover, (string) $linkix_table, $linkix_match)) {
            continue;
        }
        $linkix_gone_id = (int) $linkix_match[1];
        if (!isset($linkix_site_gone[$linkix_gone_id])) {
            $linkix_options_table = $wpdb->get_blog_prefix($linkix_gone_id) . 'options';
            $linkix_site_gone[$linkix_gone_id] = $linkix_gone_id > 1
                && !in_array($linkix_gone_id, $linkix_all_site_ids, true)
                && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $linkix_options_table)) !== $linkix_options_table;
        }
        if ($linkix_site_gone[$linkix_gone_id]) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Leftover tables of deleted network sites, during uninstall.
            $wpdb->query("DROP TABLE IF EXISTS `{$linkix_table}`");
        }
    }
}

// Shared ARN Free AI settings and usage of those sites. arn_free_ai_uninstall() visits the sites
// itself, so it runs once, and removes nothing while another installed plugin bundles ARN Free AI.
if ($linkix_cleaned_site_ids) {
    require_once __DIR__ . '/includes/arn-free-ai/uninstall.php';
    arn_free_ai_uninstall(__DIR__, $linkix_cleaned_site_ids);
}
