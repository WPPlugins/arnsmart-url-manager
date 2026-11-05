<?php
/**
 * ARN Free AI clean-up when a plugin that bundles it is deleted.
 *
 * The plugin's own uninstall.php requires this file and calls
 * arn_free_ai_uninstall( __DIR__ ), or arn_free_ai_uninstall( __DIR__, $site_ids )
 * with the sites where its "delete data" setting is on. Shared settings and usage
 * are removed only when no other installed plugin still bundles ARN Free AI.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'arn_free_ai_uninstall' ) ) {
	/**
	 * Removes the shared data when the plugin being deleted is the last one using it.
	 *
	 * @param string     $plugin_dir Folder of the plugin being deleted.
	 * @param array|null $site_ids   Sites to clean (the ones where the plugin's "delete data" setting is on); null cleans every site.
	 * @return bool Whether shared data was removed.
	 */
	function arn_free_ai_uninstall( $plugin_dir, $site_ids = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin's uninstall.php calls this one function.
		global $wpdb;

		// Real paths, so that a plugin folder reached through a symbolic link is still recognised as itself.
		$own = realpath( (string) $plugin_dir );
		$own = trailingslashit( wp_normalize_path( false !== $own ? $own : (string) $plugin_dir ) );
		foreach ( (array) glob( WP_PLUGIN_DIR . '/*/includes/arn-free-ai/loader.php' ) as $loader ) {
			$real = realpath( (string) $loader );
			if ( 0 !== strpos( wp_normalize_path( false !== $real ? $real : (string) $loader ), $own ) ) {
				return false;
			}
		}

		$all = is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( get_current_blog_id() );

		$sites = null === $site_ids ? $all : array_intersect( array_map( 'intval', $all ), array_map( 'intval', (array) $site_ids ) );
		if ( ! $sites ) {
			return false;
		}

		foreach ( $sites as $site_id ) {
			if ( is_multisite() ) {
				switch_to_blog( (int) $site_id );
			}

			delete_option( 'arn_free_ai_settings' );
			delete_option( 'arn_free_ai_schema' );
			$table = $wpdb->prefix . 'arn_free_ai_usage';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Removes the module's own table when its last plugin is deleted.
			$wpdb->query( "DROP TABLE IF EXISTS $table" );

			if ( is_multisite() ) {
				restore_current_blog();
			}
		}

		return true;
	}
}
