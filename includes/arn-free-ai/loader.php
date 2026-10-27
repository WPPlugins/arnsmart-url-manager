<?php
/**
 * ARN Free AI: a module bundled inside ARN Free plugins, not a separate plugin.
 *
 * Every bundled copy registers itself here; the highest version boots once on
 * plugins_loaded. The functions below are defined by whichever copy loads first,
 * so they only record data and keep the same behaviour for the whole contract 1.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'arn_free_ai_register' ) ) {
	/**
	 * Registers a plugin that uses ARN Free AI.
	 *
	 * @param string $product Short product id, for example "vendix".
	 * @param array  $args    label, version, features (id => label), capabilities (text, image) and an optional migration callback.
	 */
	function arn_free_ai_register( $product, array $args = array() ) {
		$GLOBALS['arn_free_ai_products'][ (string) $product ] = $args;
	}
}

if ( ! function_exists( 'arn_free_ai_url' ) ) {
	/**
	 * Address of the shared Settings → ARN Free AI screen.
	 *
	 * @return string
	 */
	function arn_free_ai_url() {
		return admin_url( 'options-general.php?page=arn-free-ai-settings' );
	}
}

$GLOBALS['arn_free_ai_candidates'][ __DIR__ ] = '1.0.0';

if ( empty( $GLOBALS['arn_free_ai_loader_hook'] ) ) {
	$GLOBALS['arn_free_ai_loader_hook'] = true;

	add_action(
		'plugins_loaded',
		static function () {
			$candidates = $GLOBALS['arn_free_ai_candidates'];

			uksort(
				$candidates,
				static function ( $left, $right ) use ( $candidates ) {
					$order = version_compare( $candidates[ $right ], $candidates[ $left ] );

					return 0 !== $order ? $order : strcmp( $left, $right );
				}
			);

			// The elected copy decides what loads; see boot.php in that copy.
			require_once key( $candidates ) . '/boot.php';
		},
		1
	);
}
