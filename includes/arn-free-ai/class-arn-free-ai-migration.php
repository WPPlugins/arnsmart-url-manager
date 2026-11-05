<?php
/**
 * ARN Free AI migration from a plugin's old AI settings.
 *
 * Runs once per plugin on an administrator's wp-admin screen (not AJAX). Keys are
 * encrypted and read back before anything old is removed; usage is imported in one
 * transaction and its totals are compared with the source. When ARN Free AI already
 * holds a different key for the same provider, nothing old is removed until the
 * administrator confirms it.
 *
 * States per plugin: settings → importing → usage → done (or conflict).
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Migration { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	/**
	 * Runs the pending migrations of every registered plugin.
	 */
	public static function maybe_run() {
		foreach ( ARN_Free_AI::products() as $product => $args ) {
			// Settings are read only for a plugin that still offers old data.
			if ( ! $args['migration'] ) {
				continue;
			}
			$state = ARN_Free_AI::settings()['migrated'][ $product ]['state'] ?? '';
			if ( ! in_array( $state, array( 'done', 'conflict' ), true ) ) {
				self::run( $product, $args['migration'], false );
			}
		}
	}

	/**
	 * Runs or continues one plugin's migration.
	 *
	 * @param string   $product  Product id.
	 * @param callable $callback The plugin's migration callback.
	 * @param bool     $confirm  Remove old settings although a key conflict was found.
	 * @return string|WP_Error The state reached.
	 */
	public static function run( $product, callable $callback, $confirm ) {
		try {
			$legacy = call_user_func( $callback );
		} catch ( Throwable $exception ) {
			return new WP_Error( 'arn_free_ai_migration', __( 'The old AI settings could not be read.', 'arnsmart-url-manager' ) );
		}
		$legacy = is_array( $legacy ) ? $legacy : array();
		$state  = self::state( $product );

		if ( '' === $state ) {
			$saved = ARN_Free_AI::update(
				static function ( $settings ) use ( $product, $legacy ) {
					return self::merge( $settings, $product, $legacy );
				}
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$state = self::state( $product );
		}

		if ( 'settings' === $state || ( 'importing' === $state && self::stale( $product ) ) ) {
			// Claim the import so that two admin screens opened together do not both write it.
			$claimed = self::set_state( $product, $state, 'importing' );
			if ( is_wp_error( $claimed ) ) {
				return $claimed;
			}

			$imported = self::import_usage( $product, (array) ( $legacy['usage'] ?? array() ) );
			if ( is_wp_error( $imported ) ) {
				self::set_state( $product, 'importing', 'settings' );

				return $imported;
			}
			self::set_state( $product, 'importing', 'usage', array( 'usage_requests' => $imported ) );
			$state = 'usage';
		}

		if ( 'usage' === $state || ( 'conflict' === $state && $confirm ) ) {
			$conflicts = (array) ( ARN_Free_AI::settings()['migrated'][ $product ]['conflicts'] ?? array() );
			if ( $conflicts && ! $confirm ) {
				self::set_state( $product, 'usage', 'conflict' );

				return 'conflict';
			}

			$cleaned = self::cleanup( (array) ( $legacy['cleanup'] ?? array() ) );
			if ( is_wp_error( $cleaned ) ) {
				return $cleaned;
			}
			self::set_state( $product, $state, 'done' );
			$state = 'done';
		}

		return $state;
	}

	/**
	 * Closes a conflict of a plugin that no longer offers old data (its old keys are gone).
	 *
	 * @param string $product Product id.
	 * @return array|WP_Error
	 */
	public static function close( $product ) {
		return self::set_state( $product, 'conflict', 'done' );
	}

	/**
	 * Old wp-config constants a plugin declared that are still defined.
	 *
	 * @param string $product Product id.
	 * @return array Old constant name => new constant name.
	 */
	public static function old_constants( $product ) {
		$found = array();
		foreach ( (array) ( ARN_Free_AI::settings()['migrated'][ $product ]['constants'] ?? array() ) as $provider => $name ) {
			if ( is_string( $name ) && defined( $name ) ) {
				$found[ $name ] = ARN_Free_AI_Vault::constant_name( $provider );
			}
		}

		return $found;
	}

	/**
	 * Current state of a plugin's migration.
	 *
	 * @param string $product Product id.
	 * @return string
	 */
	private static function state( $product ) {
		return (string) ( ARN_Free_AI::settings()['migrated'][ $product ]['state'] ?? '' );
	}

	/**
	 * Whether a started import is old enough to be retried.
	 *
	 * @param string $product Product id.
	 * @return bool
	 */
	private static function stale( $product ) {
		$since = (int) ( ARN_Free_AI::settings()['migrated'][ $product ]['since'] ?? 0 );

		return $since < time() - 10 * MINUTE_IN_SECONDS;
	}

	/**
	 * Moves a migration from one state to the next, only if it is still in the first one.
	 *
	 * @param string $product Product id.
	 * @param string $from    Expected state.
	 * @param string $to      New state.
	 * @param array  $extra   Fields to store with it.
	 * @return array|WP_Error
	 */
	private static function set_state( $product, $from, $to, array $extra = array() ) {
		return ARN_Free_AI::update(
			static function ( $settings ) use ( $product, $from, $to, $extra ) {
				$record = (array) ( $settings['migrated'][ $product ] ?? array() );
				if ( ( $record['state'] ?? '' ) !== $from ) {
					return new WP_Error( 'arn_free_ai_migration', __( 'The migration is already running in another window.', 'arnsmart-url-manager' ) );
				}

				$record['state']                  = $to;
				$record['since']                  = time();
				$settings['migrated'][ $product ] = array_merge( $record, $extra );

				return $settings;
			}
		);
	}

	/**
	 * Adds the old settings where ARN Free AI has none yet; never overwrites.
	 *
	 * @param array  $settings Fresh settings.
	 * @param string $product  Product id.
	 * @param array  $legacy   Data returned by the plugin's callback.
	 * @return array|WP_Error
	 */
	private static function merge( array $settings, $product, array $legacy ) {
		if ( isset( $settings['migrated'][ $product ] ) ) {
			return new WP_Error( 'arn_free_ai_migration', __( 'The migration is already running in another window.', 'arnsmart-url-manager' ) );
		}

		$conflicts = array();
		$keys      = 0;

		$legacy_engine = (string) ( $legacy['engine'] ?? '' );
		$legacy_text   = (string) ( $legacy['text_provider'] ?? '' );
		$legacy_keyed  = 'direct' === $legacy_engine
			&& ARN_Free_AI_Providers::get( $legacy_text )
			&& '' !== trim( (string) ( $legacy['providers'][ $legacy_text ]['key'] ?? '' ) );

		$current_text  = (string) $settings['text_provider'];
		$current_keyed = 'direct' === $settings['engine'] && '' !== (string) ( $settings['providers'][ $current_text ]['secret'] ?? '' );

		if ( '' === $settings['engine'] && in_array( $legacy_engine, array( 'direct', 'wordpress' ), true ) ) {
			$settings['engine']        = $legacy_engine;
			$settings['engine_origin'] = 'migration';
		} elseif ( 'migration' === ( $settings['engine_origin'] ?? '' ) && $legacy_keyed && ! $current_keyed ) {
			// A route taken over from another plugin's old default (WordPress AI, or a provider without a key) gives way to a provider the user really set up with a key; an administrator's own choice is never changed.
			$settings['engine']        = 'direct';
			$settings['text_provider'] = $legacy_text;
		}
		if ( '' === $settings['text_provider'] && ARN_Free_AI_Providers::get( $legacy_text ) ) {
			$settings['text_provider'] = $legacy_text;
		}
		if ( 'same' === $settings['image_provider'] && ARN_Free_AI_Providers::get( (string) ( $legacy['image_provider'] ?? '' ) ) ) {
			$settings['image_provider'] = (string) $legacy['image_provider'];
		}

		foreach ( (array) ( $legacy['providers'] ?? array() ) as $provider => $old ) {
			if ( ! ARN_Free_AI_Providers::get( $provider ) || ! is_array( $old ) ) {
				continue;
			}

			$current = (array) ( $settings['providers'][ $provider ] ?? array() );
			foreach ( array( 'model', 'image_model' ) as $field ) {
				if ( '' === (string) ( $current[ $field ] ?? '' ) && '' !== ARN_Free_AI::clean_model( $old[ $field ] ?? '' ) ) {
					$current[ $field ] = ARN_Free_AI::clean_model( $old[ $field ] );
				}
			}
			if ( 'compatible' === $provider && '' === (string) ( $current['endpoint'] ?? '' ) && ! empty( $old['endpoint'] ) ) {
				$current['endpoint'] = esc_url_raw( (string) $old['endpoint'] );
			}
			if ( ! empty( $old['image_supported'] ) && ! isset( $current['image_supported'] ) ) {
				$current['image_supported'] = true;
			}

			$plain = trim( (string) ( $old['key'] ?? '' ) );
			if ( '' !== $plain ) {
				$saved = ARN_Free_AI_Vault::decrypt( $current['secret'] ?? '' );
				if ( '' === (string) ( $current['secret'] ?? '' ) ) {
					$secret = ARN_Free_AI_Vault::encrypt( $plain );
					if ( is_wp_error( $secret ) ) {
						return $secret;
					}
					if ( ARN_Free_AI_Vault::decrypt( $secret ) !== $plain ) {
						return new WP_Error( 'arn_free_ai_vault', __( 'An old API key could not be stored safely, so nothing was changed.', 'arnsmart-url-manager' ) );
					}
					$current['secret'] = $secret;
					$keys++;
				} elseif ( $saved !== $plain ) {
					$conflicts[] = $provider;
				}
			}

			$settings['providers'][ $provider ] = $current;
		}

		foreach ( (array) ( $legacy['prices'] ?? array() ) as $pair => $price ) {
			if ( is_string( $pair ) && false !== strpos( $pair, ':' ) && ! isset( $settings['prices'][ $pair ] ) && is_array( $price ) ) {
				$settings['prices'][ $pair ] = array(
					'input'  => self::price( $price['input'] ?? '' ),
					'output' => self::price( $price['output'] ?? '' ),
				);
			}
		}

		if ( empty( $settings['limits']['tokens'] ) && ! empty( $legacy['limits']['tokens'] ) ) {
			$settings['limits']['tokens'] = min( 1000000000, absint( $legacy['limits']['tokens'] ) );
		}
		if ( empty( $settings['limits']['usd'] ) && ! empty( $legacy['limits']['usd'] ) ) {
			$settings['limits']['usd'] = min( 1000000, max( 0, (float) $legacy['limits']['usd'] ) );
		}

		$constants = array();
		foreach ( (array) ( $legacy['constants'] ?? array() ) as $provider => $name ) {
			if ( ARN_Free_AI_Providers::get( $provider ) && is_string( $name ) ) {
				$constants[ $provider ] = $name;
			}
		}

		$settings['migrated'][ $product ] = array(
			'state'     => 'settings',
			'since'     => time(),
			'at'        => time(),
			'version'   => ARN_Free_AI::VERSION,
			'keys'      => $keys,
			'conflicts' => $conflicts,
			'constants' => $constants,
		);

		return $settings;
	}

	/**
	 * Imports old usage as "imported" rows in one transaction and checks the totals.
	 *
	 * @param string $product Product id.
	 * @param array  $rows    Old usage rows.
	 * @return int|WP_Error Imported request count.
	 */
	private static function import_usage( $product, array $rows ) {
		global $wpdb;

		$clean  = array();
		$source = array(
			'requests' => 0,
			'tokens'   => 0,
		);
		foreach ( $rows as $row ) {
			$day = is_array( $row ) ? (string) ( $row['day'] ?? '' ) : '';
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || empty( $row['requests'] ) ) {
				continue;
			}
			$row['day']         = $day;
			$row['product']     = $product;
			$row['feature']     = 'imported';
			$clean[]            = $row;
			$source['requests'] += absint( $row['requests'] );
			$source['tokens']   += absint( $row['input_tokens'] ?? 0 ) + absint( $row['output_tokens'] ?? 0 );
		}
		if ( ! $clean ) {
			return 0;
		}

		if ( ! ARN_Free_AI_Usage::ready() ) {
			return new WP_Error( 'arn_free_ai_storage', __( 'AI usage storage is not ready yet.', 'arnsmart-url-manager' ) );
		}

		// An import that finished before its state was saved is not written twice.
		if ( 0 === self::imported( $product )['requests'] ) {
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One transaction for the import.
			foreach ( $clean as $row ) {
				if ( ! ARN_Free_AI_Usage::add( $row ) ) {
					$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Undo a partial import.

					return new WP_Error( 'arn_free_ai_storage', __( 'Old AI usage could not be imported.', 'arnsmart-url-manager' ) );
				}
			}
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- End of the import transaction.
		}

		$imported = self::imported( $product );
		if ( $imported['requests'] !== $source['requests'] || $imported['tokens'] !== $source['tokens'] ) {
			return new WP_Error( 'arn_free_ai_migration', __( 'The imported AI usage does not match the old totals, so the old data was kept.', 'arnsmart-url-manager' ) );
		}

		return $source['requests'];
	}

	/**
	 * Requests and tokens already imported for a plugin.
	 *
	 * @param string $product Product id.
	 * @return array
	 */
	private static function imported( $product ) {
		foreach ( ARN_Free_AI_Usage::report( array( 'product' => $product, 'group' => 'feature' ) ) as $row ) {
			if ( 'imported' === $row['label'] ) {
				return array(
					'requests' => $row['requests'],
					'tokens'   => $row['input_tokens'] + $row['output_tokens'],
				);
			}
		}

		return array(
			'requests' => 0,
			'tokens'   => 0,
		);
	}

	/**
	 * Removes the old keys the plugin declared, with every option sanitizer paused so
	 * that a plugin's own sanitizer cannot write them back, and checks the result.
	 *
	 * @param array $cleanup options (option => keys) and delete_options (option names).
	 * @return true|WP_Error
	 */
	private static function cleanup( array $cleanup ) {
		global $wp_filter;

		foreach ( (array) ( $cleanup['options'] ?? array() ) as $option => $keys ) {
			$value = get_option( $option );
			if ( ! is_array( $value ) ) {
				continue;
			}
			foreach ( (array) $keys as $key ) {
				unset( $value[ $key ] );
			}

			$hook  = 'sanitize_option_' . $option;
			$saved = $wp_filter[ $hook ] ?? null;
			unset( $wp_filter[ $hook ] );
			update_option( $option, $value );
			if ( null !== $saved ) {
				$wp_filter[ $hook ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the sanitizer paused above.
			}

			wp_cache_delete( $option, 'options' );
			$check = get_option( $option );
			foreach ( (array) $keys as $key ) {
				if ( is_array( $check ) && array_key_exists( $key, $check ) ) {
					return new WP_Error( 'arn_free_ai_migration', __( 'An old API key could not be removed from the plugin settings.', 'arnsmart-url-manager' ) );
				}
			}
		}

		foreach ( (array) ( $cleanup['delete_options'] ?? array() ) as $option ) {
			delete_option( $option );
			if ( false !== get_option( $option, false ) ) {
				return new WP_Error( 'arn_free_ai_migration', __( 'Old AI usage could not be removed from the plugin settings.', 'arnsmart-url-manager' ) );
			}
		}

		return true;
	}

	/**
	 * A price per million tokens, or an empty string when unknown.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function price( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '';
		}

		return (string) min( 1000000, max( 0, (float) $value ) );
	}
}
