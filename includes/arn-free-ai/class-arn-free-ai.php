<?php
/**
 * ARN Free AI: settings, routing and the request ABI used by ARN Free plugins.
 *
 * No license, no ARN server, no automatic fallback between engines, providers or models.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const VERSION      = '1.0.6';
	const OPTION       = 'arn_free_ai_settings';
	const TEST_PRODUCT = 'settings';
	const MAX_MESSAGES = 50;

	/**
	 * Settings read once per request.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'engine'         => '',
			'engine_origin'  => '',
			'text_provider'  => '',
			'image_provider' => 'same',
			'providers'      => array(),
			'prices'         => array(),
			'limits'         => array(
				'tokens' => 0,
				'usd'    => 0,
			),
			'products'       => array(),
			'revision'       => '',
			'migrated'       => array(),
		);
	}

	/**
	 * Current settings.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$stored         = get_option( self::OPTION, array() );
			self::$settings = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}

		return self::$settings;
	}

	/**
	 * Forgets the settings read in this request (after a save).
	 */
	public static function forget() {
		self::$settings = null;
	}

	/**
	 * Changes the settings under a database lock and gives them a new revision.
	 *
	 * @param callable $change Receives the fresh settings and returns the changed ones or a WP_Error.
	 * @return array|WP_Error The saved settings.
	 */
	public static function update( callable $change ) {
		$lock = 'arn_free_ai_settings_' . get_current_blog_id();
		if ( ! self::lock( $lock ) ) {
			return new WP_Error( 'arn_free_ai_busy', __( 'The settings are being saved elsewhere. Try again in a moment.', 'arnsmart-url-manager' ) );
		}

		try {
			wp_cache_delete( self::OPTION, 'options' );
			self::forget();
			$changed = call_user_func( $change, self::settings() );
			if ( is_wp_error( $changed ) ) {
				return $changed;
			}

			$changed['revision'] = wp_generate_uuid4();
			update_option( self::OPTION, $changed, false );
			self::forget();

			return self::settings();
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Takes a named database lock. MySQL answers 1 (taken), 0 (timeout) or NULL (error);
	 * SQLite (WordPress Playground) has no named locks and answers another true value,
	 * which counts as taken because SQLite already serializes writes.
	 *
	 * @param string $name    Lock name.
	 * @param int    $timeout Seconds to wait.
	 * @return bool
	 */
	public static function lock( $name, $timeout = 5 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock cannot be cached.
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name( $name ), $timeout ) );

		return null !== $result && '0' !== (string) $result && '' !== (string) $result;
	}

	/**
	 * Releases a named database lock.
	 *
	 * @param string $name Lock name.
	 */
	public static function unlock( $name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock cannot be cached.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $name ) ) );
	}

	/**
	 * The lock's name on the database server (1.0.6). MySQL lock names are shared by every database on the server,
	 * so the name carries a hash of this site's database name and table prefix: other WordPress installations on the
	 * same server do not wait for this one. At most 64 characters, MySQL's limit.
	 *
	 * @param string $name Lock name.
	 * @return string
	 */
	private static function lock_name( $name ) {
		global $wpdb;

		$database = defined( 'DB_NAME' ) ? (string) DB_NAME : '';

		return substr( (string) $name, 0, 47 ) . '_' . substr( md5( $database . '|' . $wpdb->base_prefix ), 0, 16 );
	}

	/**
	 * Registered ARN Free plugins.
	 *
	 * @return array
	 */
	public static function products() {
		$products = array();
		foreach ( (array) ( $GLOBALS['arn_free_ai_products'] ?? array() ) as $id => $args ) {
			$id = sanitize_key( $id );
			if ( '' === $id || self::TEST_PRODUCT === $id ) {
				continue;
			}
			$args            = is_array( $args ) ? $args : array();
			$products[ $id ] = array(
				'label'        => sanitize_text_field( (string) ( $args['label'] ?? $id ) ),
				'version'      => sanitize_text_field( (string) ( $args['version'] ?? '' ) ),
				'features'     => (array) ( $args['features'] ?? array() ),
				'capabilities' => array_values( array_intersect( (array) ( $args['capabilities'] ?? array( 'text' ) ), array( 'text', 'image' ) ) ),
				'migration'    => isset( $args['migration'] ) && is_callable( $args['migration'] ) ? $args['migration'] : null,
			);
		}

		return $products;
	}

	/**
	 * Whether the AI is set up for text or image work (no request is sent). With a
	 * product id it is also false while that product is turned off under "AI allowed".
	 *
	 * @param string $capability text or image.
	 * @param string $product    Optional product id.
	 * @return bool
	 */
	public static function ready( $capability = 'text', $product = '' ) {
		$settings = self::settings();
		$policy   = (array) ( $settings['products'][ sanitize_key( $product ) ] ?? array() );
		if ( '' !== $product && isset( $policy['allowed'] ) && ! $policy['allowed'] ) {
			return false;
		}

		$route = self::route( $settings, $capability );
		if ( is_wp_error( $route ) ) {
			return false;
		}
		if ( 'wordpress' === $route['engine'] ) {
			return ARN_Free_AI_WordPress::available();
		}

		return '' !== ARN_Free_AI_Vault::provider_key( $route['provider'], $settings );
	}

	/**
	 * Sends one AI request for a registered product.
	 *
	 * @param string $product  Product id given to arn_free_ai_register().
	 * @param string $feature  Feature id, for usage reports.
	 * @param array  $messages role (system, user, assistant) and content; user content may be text and one image part with attachment_id.
	 * @param array  $options  json, max_tokens, timeout, temperature, reasoning (off), capability (text, image), retries (0–2).
	 * @return array|WP_Error content, input_tokens, output_tokens, estimated, finish_reason, provider, model, engine, cost.
	 */
	public static function request( $product, $feature, array $messages, array $options = array() ) {
		$product = sanitize_key( $product );
		$feature = sanitize_key( $feature );

		if ( ! isset( self::products()[ $product ] ) ) {
			return new WP_Error( 'arn_free_ai_product', __( 'This plugin is not registered with ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		$settings = self::settings();
		$policy   = (array) ( $settings['products'][ $product ] ?? array() );
		if ( isset( $policy['allowed'] ) && ! $policy['allowed'] ) {
			return new WP_Error( 'arn_free_ai_disabled', __( 'AI is turned off for this plugin under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		return self::execute( $product, '' !== $feature ? $feature : 'other', $messages, $options, $settings, '' );
	}

	/**
	 * Administrator test with the values typed on the settings screen. Nothing is saved.
	 *
	 * @param array $draft engine, provider, model, endpoint, key (empty uses the saved key).
	 * @return array|WP_Error
	 */
	public static function test( array $draft ) {
		$settings           = self::settings();
		$settings['engine'] = 'wordpress' === ( $draft['engine'] ?? '' ) ? 'wordpress' : 'direct';

		if ( 'direct' === $settings['engine'] ) {
			$provider = sanitize_key( $draft['provider'] ?? '' );
			if ( ! ARN_Free_AI_Providers::get( $provider ) ) {
				return new WP_Error( 'arn_free_ai_setup', __( 'Choose a provider first.', 'arnsmart-url-manager' ) );
			}
			$settings['text_provider']                   = $provider;
			$settings['providers'][ $provider ]['model'] = self::clean_model( $draft['model'] ?? '' );
			if ( 'compatible' === $provider ) {
				$saved_endpoint = (string) ( $settings['providers'][ $provider ]['endpoint'] ?? '' );
				$endpoint       = esc_url_raw( (string) ( $draft['endpoint'] ?? '' ) );
				// A saved key is only sent to the endpoint it was saved with.
				if ( '' === trim( (string) ( $draft['key'] ?? '' ) ) && $endpoint !== $saved_endpoint ) {
					return new WP_Error( 'arn_free_ai_secret', __( 'Enter the API key again to use it with a new endpoint.', 'arnsmart-url-manager' ) );
				}
				$settings['providers'][ $provider ]['endpoint'] = $endpoint;
			}
		}

		$messages = array(
			array(
				'role'    => 'user',
				'content' => 'Return JSON only: {"ok": true}',
			),
		);

		// Reasoning models spend part of the budget before they answer, so the test allows 2048 output tokens.
		$options = array(
			'json'       => true,
			'max_tokens' => 2048,
			'timeout'    => 60,
		);

		return self::execute( self::TEST_PRODUCT, 'test', $messages, $options, $settings, trim( (string) ( $draft['key'] ?? '' ) ) );
	}

	/**
	 * Usage rows for a product's own reports.
	 *
	 * @param array $args product, from, to (Y-m-d), group: all, day, month, feature, provider.
	 * @return array
	 */
	public static function usage( array $args ) {
		return ARN_Free_AI_Usage::report( $args );
	}

	/**
	 * Model ID allowed in settings.
	 *
	 * @param string $model Raw value.
	 * @return string
	 */
	public static function clean_model( $model ) {
		return substr( preg_replace( '/[^A-Za-z0-9._:\/@\-]/', '', (string) $model ), 0, 120 );
	}

	/**
	 * Engine, provider, model and endpoint for text or image work.
	 *
	 * @param array  $settings   ARN Free AI settings.
	 * @param string $capability text or image.
	 * @return array|WP_Error
	 */
	public static function route( array $settings, $capability ) {
		$engine = (string) $settings['engine'];
		if ( 'wordpress' === $engine ) {
			return array(
				'engine'   => 'wordpress',
				'provider' => 'wordpress',
				'model'    => '',
				'endpoint' => '',
			);
		}
		if ( 'direct' !== $engine ) {
			return new WP_Error( 'arn_free_ai_setup', __( 'AI is not set up yet. Choose an engine under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		$provider = (string) $settings['text_provider'];
		if ( 'image' === $capability && 'same' !== $settings['image_provider'] && '' !== (string) $settings['image_provider'] ) {
			$provider = (string) $settings['image_provider'];
		}

		$info = ARN_Free_AI_Providers::get( $provider );
		if ( ! $info ) {
			return new WP_Error( 'arn_free_ai_setup', __( 'AI is not set up yet. Choose a provider under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		$config = (array) ( $settings['providers'][ $provider ] ?? array() );
		$model  = (string) ( $config['model'] ?? '' );
		if ( 'image' === $capability ) {
			$image_ok = 'yes' === $info['image'] || ( 'model' === $info['image'] && ! empty( $config['image_supported'] ) );
			if ( ! $image_ok ) {
				return new WP_Error( 'arn_free_ai_image_unsupported', __( 'The AI provider chosen for images cannot read images. No image was sent. Choose an image provider under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
			}
			if ( '' !== (string) ( $config['image_model'] ?? '' ) ) {
				$model = (string) $config['image_model'];
			}
		}
		if ( '' === $model ) {
			return new WP_Error( 'arn_free_ai_setup', __( 'Enter the model ID for the chosen provider under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		return array(
			'engine'   => 'direct',
			'provider' => $provider,
			'model'    => $model,
			'endpoint' => (string) ( $config['endpoint'] ?? '' ),
		);
	}

	/**
	 * Validates the request, sends it once through the chosen route and records it.
	 *
	 * @param string $product   Product id.
	 * @param string $feature   Feature id.
	 * @param array  $messages  Messages.
	 * @param array  $options   Options.
	 * @param array  $settings  Settings to use.
	 * @param string $draft_key Key typed for a test, or empty.
	 * @return array|WP_Error
	 */
	private static function execute( $product, $feature, array $messages, array $options, array $settings, $draft_key ) {
		$normalized = self::normalize( $messages );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		$capability = $normalized['images'] ? 'image' : ( 'image' === ( $options['capability'] ?? '' ) ? 'image' : 'text' );
		$route      = self::route( $settings, $capability );
		if ( is_wp_error( $route ) ) {
			return $route;
		}

		$key = '';
		if ( 'direct' === $route['engine'] ) {
			$key = '' !== $draft_key ? $draft_key : ARN_Free_AI_Vault::provider_key( $route['provider'], $settings );
			if ( '' === $key ) {
				return new WP_Error( 'arn_free_ai_secret', __( 'The chosen provider has no usable API key. Enter it again under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
			}
		}

		if ( ! ARN_Free_AI_Usage::ready() ) {
			return new WP_Error( 'arn_free_ai_storage', __( 'AI usage storage is not ready, so no request was sent. Open Settings → ARN Free AI once to finish the setup.', 'arnsmart-url-manager' ) );
		}

		if ( 'test' !== $feature ) {
			$limit = ARN_Free_AI_Usage::limit_error( $settings );
			if ( $limit ) {
				return $limit;
			}
		}

		$messages = self::load_images( $normalized['messages'] );
		if ( is_wp_error( $messages ) ) {
			return $messages;
		}

		$result = 'wordpress' === $route['engine']
			? ARN_Free_AI_WordPress::send( $messages, $options )
			: ARN_Free_AI_Providers::send( $route, $key, $messages, $options );

		$cost = ARN_Free_AI_Usage::record( $product, $feature, $route['engine'], $route, $result, $settings );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['engine']    = $route['engine'];
		$result['estimated'] = ! empty( $result['estimated'] );
		$result['cost']      = $cost;

		return $result;
	}

	/**
	 * Checks the message shape; images are only attachment IDs at this point.
	 *
	 * @param array $messages Messages.
	 * @return array|WP_Error messages and image count.
	 */
	private static function normalize( array $messages ) {
		$invalid = new WP_Error( 'arn_free_ai_request', __( 'The plugin sent an AI request in an unsupported format.', 'arnsmart-url-manager' ) );
		if ( ! $messages || count( $messages ) > self::MAX_MESSAGES ) {
			return $invalid;
		}

		$out    = array();
		$images = 0;
		foreach ( array_values( $messages ) as $message ) {
			$role = is_array( $message ) ? ( $message['role'] ?? '' ) : '';
			if ( ! in_array( $role, array( 'system', 'user', 'assistant' ), true ) || ! array_key_exists( 'content', $message ) ) {
				return $invalid;
			}

			if ( is_string( $message['content'] ) ) {
				$out[] = array(
					'role'    => $role,
					'content' => $message['content'],
				);
				continue;
			}

			if ( 'user' !== $role || ! is_array( $message['content'] ) || ! $message['content'] ) {
				return $invalid;
			}

			$parts = array();
			foreach ( $message['content'] as $part ) {
				$type = is_array( $part ) ? ( $part['type'] ?? '' ) : '';
				if ( 'text' === $type && 2 === count( $part ) && is_string( $part['text'] ?? null ) ) {
					$parts[] = $part;
				} elseif ( 'image' === $type && 2 === count( $part ) && absint( $part['attachment_id'] ?? 0 ) > 0 ) {
					$images++;
					$parts[] = array(
						'type'          => 'image',
						'attachment_id' => absint( $part['attachment_id'] ),
					);
				} else {
					return $invalid;
				}
			}

			$out[] = array(
				'role'    => 'user',
				'content' => $parts,
			);
		}

		if ( $images > 1 ) {
			return new WP_Error( 'arn_free_ai_image', __( 'Only one image can be sent in one AI request.', 'arnsmart-url-manager' ) );
		}

		return array(
			'messages' => $out,
			'images'   => $images,
		);
	}

	/**
	 * Replaces image parts with the prepared bytes.
	 *
	 * @param array $messages Normalized messages.
	 * @return array|WP_Error
	 */
	private static function load_images( array $messages ) {
		foreach ( $messages as $index => $message ) {
			if ( ! is_array( $message['content'] ) ) {
				continue;
			}
			foreach ( $message['content'] as $part_index => $part ) {
				if ( 'image' !== $part['type'] ) {
					continue;
				}
				$image = ARN_Free_AI_Media::prepare( $part['attachment_id'] );
				if ( is_wp_error( $image ) ) {
					return $image;
				}
				$messages[ $index ]['content'][ $part_index ] = array(
					'type' => 'image',
					'mime' => $image['mime'],
					'data' => $image['data'],
				);
			}
		}

		return $messages;
	}
}
