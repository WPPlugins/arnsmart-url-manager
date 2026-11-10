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
	function arn_free_ai_register( $product, array $args = array() ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin calls this one function.
		$GLOBALS['arn_free_ai_products'][ (string) $product ] = $args; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared registry of the plugins that bundle ARN Free AI; all of them write to it.
	}
}

if ( ! function_exists( 'arn_free_ai_url' ) ) {
	/**
	 * Address of the shared Settings → ARN Free AI screen.
	 *
	 * @return string
	 */
	function arn_free_ai_url() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin calls this one function.
		return admin_url( 'options-general.php?page=arn-free-ai-settings' );
	}
}

$GLOBALS['arn_free_ai_candidates'][ __DIR__ ] = '1.0.5'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared list of the bundled copies; the newest one is elected from it.

if ( empty( $GLOBALS['arn_free_ai_loader_hook'] ) ) {
	$GLOBALS['arn_free_ai_loader_hook'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared flag: only the first bundled copy adds the election hook.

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
