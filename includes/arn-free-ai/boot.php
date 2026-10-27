<?php
/**
 * ARN Free AI boot for the elected copy.
 *
 * wp-admin (admin-ajax and admin-post included), cron and WP-CLI register the
 * admin hooks at once; visitor and REST requests load classes on first use.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		static $files = array(
			'ARN_Free_AI'           => 'class-arn-free-ai.php',
			'ARN_Free_AI_Admin'     => 'class-arn-free-ai-admin.php',
			'ARN_Free_AI_Media'     => 'class-arn-free-ai-media.php',
			'ARN_Free_AI_Migration' => 'class-arn-free-ai-migration.php',
			'ARN_Free_AI_Providers' => 'class-arn-free-ai-providers.php',
			'ARN_Free_AI_Usage'     => 'class-arn-free-ai-usage.php',
			'ARN_Free_AI_Vault'     => 'class-arn-free-ai-vault.php',
			'ARN_Free_AI_WordPress' => 'class-arn-free-ai-wordpress.php',
		);

		if ( isset( $files[ $class ] ) ) {
			require_once __DIR__ . '/' . $files[ $class ];
		}
	}
);

if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	ARN_Free_AI_Admin::boot();
}
