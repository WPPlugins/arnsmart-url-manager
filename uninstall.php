<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$linkix_cleanup          = (bool) get_option('linkix_cleanup_on_uninstall', 0);
$linkix_delete_qr_files  = (bool) get_option('linkix_cleanup_delete_qr_files', 0);

wp_clear_scheduled_hook('linkix_analytics_cleanup');

delete_option('linkix_cleanup_on_uninstall');
delete_option('linkix_cleanup_delete_qr_files');

if (!$linkix_cleanup) {
    flush_rewrite_rules(false);
    return;
}

// Drop plugin tables.
$linkix_tables = [
    $wpdb->prefix . 'linkix_shortlinks',
    $wpdb->prefix . 'linkix_redirects',
    $wpdb->prefix . 'linkix_clicks',
    $wpdb->prefix . 'linkix_url_health',
    $wpdb->prefix . 'linkix_analytics_events',
    $wpdb->prefix . 'linkix_analytics_stats',
];
foreach ($linkix_tables as $linkix_table) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Cleanup of plugin-owned tables during uninstall.
    $wpdb->query("DROP TABLE IF EXISTS {$linkix_table}");
}

// Delete options.
$linkix_options = [
    'linkix_db_version',
    'linkix_settings',
    'linkix_modules',
    'linkix_qr_settings',
    'linkix_qr_registry',
    'linkix_analytics_settings',
    'linkix_url_health_last_scan',
    'linkix_bio_settings',
];
foreach ($linkix_options as $linkix_option) {
    delete_option($linkix_option);
}

// Remove uploaded QR files if the user opted in.
if ($linkix_delete_qr_files) {
    $linkix_uploads = wp_upload_dir();
    $linkix_qr_dir  = trailingslashit($linkix_uploads['basedir']) . 'linkix-qr';

    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    global $wp_filesystem;
    WP_Filesystem();

    if (is_object($wp_filesystem) && is_dir($linkix_qr_dir)) {
        $wp_filesystem->rmdir($linkix_qr_dir, true);
    }
}

flush_rewrite_rules(false);
