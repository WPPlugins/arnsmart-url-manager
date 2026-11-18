<?php
/**
 * ARN Free AI settings screen (Settings → ARN Free AI), its form handlers and AJAX.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Admin { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const PAGE = 'arn-free-ai-settings';

	/**
	 * A pasted API key: printable ASCII without spaces, at most 1024 characters, with
	 * surrounding white space allowed. The key is validated, never rewritten.
	 */
	const KEY_PATTERN = '/^\s*[\x21-\x7E]{0,1024}\s*$/D';

	/**
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Registers the admin hooks.
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'upgrade' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_arn_free_ai_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_arn_free_ai_cleanup', array( __CLASS__, 'confirm_cleanup' ) );
		add_action( 'admin_post_arn_free_ai_delete_all', array( __CLASS__, 'delete_all' ) );
		add_action( 'wp_ajax_arn_free_ai_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_arn_free_ai_models', array( __CLASS__, 'ajax_models' ) );
		add_action( 'wp_ajax_arn_free_ai_remove_key', array( __CLASS__, 'ajax_remove_key' ) );
		add_action( 'wp_ajax_arn_free_ai_clear_usage', array( __CLASS__, 'ajax_clear_usage' ) );
		add_filter( 'wpmu_drop_tables', array( 'ARN_Free_AI_Usage', 'drop_tables' ), 10, 2 );
	}

	/**
	 * Settings → ARN Free AI, only while at least one ARN Free plugin is registered
	 * (a plugin that steps aside for its Pro version does not register).
	 */
	public static function menu() {
		if ( ! ARN_Free_AI::products() ) {
			return;
		}

		self::$hook = (string) add_options_page(
			'ARN Free AI',
			'ARN Free AI',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);

		if ( '' !== self::$hook ) {
			add_action( 'load-' . self::$hook, array( 'ARN_Free_AI_Usage', 'cleanup' ) );
		}
	}

	/**
	 * Creates the ledger table and runs pending migrations on an administrator's
	 * wp-admin screen (never during AJAX).
	 */
	public static function upgrade() {
		if ( wp_doing_ajax() || ! ARN_Free_AI::products() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		ARN_Free_AI_Usage::ready();
		ARN_Free_AI_Migration::maybe_run();
	}

	/**
	 * Loads the screen's own CSS and JavaScript on the settings page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}

		wp_enqueue_style( 'arn-free-ai-admin', plugins_url( 'admin.css', __FILE__ ), array(), ARN_Free_AI::VERSION );
		wp_enqueue_script( 'arn-free-ai-admin', plugins_url( 'admin.js', __FILE__ ), array(), ARN_Free_AI::VERSION, true );
		wp_localize_script(
			'arn-free-ai-admin',
			'arnFreeAi',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonces'  => array(
					'test'        => wp_create_nonce( 'arn_free_ai_test' ),
					'models'      => wp_create_nonce( 'arn_free_ai_models' ),
					'remove_key'  => wp_create_nonce( 'arn_free_ai_remove_key' ),
					'clear_usage' => wp_create_nonce( 'arn_free_ai_clear_usage' ),
				),
				'text'    => array(
					'working'     => __( 'Working…', 'arnsmart-url-manager' ),
					'failed'      => __( 'The request failed. Reload the page and try again.', 'arnsmart-url-manager' ),
					'removeKey'   => __( 'Remove the saved key for this provider?', 'arnsmart-url-manager' ),
					'clearUsage'  => __( 'Delete the whole AI usage history of this site?', 'arnsmart-url-manager' ),
					'keySource'   => array(
						'none'     => __( 'No key yet', 'arnsmart-url-manager' ),
						'constant' => __( 'Key from wp-config.php', 'arnsmart-url-manager' ),
					),
					'modelsFound' => __( 'Pick a model from the list in the Model ID box.', 'arnsmart-url-manager' ),
				),
			)
		);
	}

	/**
	 * Draws the settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = isset( $_GET['arn_free_ai_notice'] ) ? sanitize_key( wp_unslash( $_GET['arn_free_ai_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: picks one fixed message after a redirect.
		$view   = require __DIR__ . '/view-admin.php';

		$view( ARN_Free_AI::settings(), ARN_Free_AI_Providers::all(), ARN_Free_AI::products(), $notice );
	}

	/**
	 * Saves the settings form.
	 */
	public static function save() {
		self::require_manager();
		check_admin_referer( 'arn_free_ai_save' );

		if ( ! is_array( $_POST['arn_free_ai'] ?? null ) || ! is_string( $_POST['arn_free_ai']['engine'] ?? null ) ) {
			self::back( 'arn_free_ai_input' );
		}

		$input = map_deep( wp_unslash( $_POST['arn_free_ai'] ), 'sanitize_text_field' );
		$revision = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? sanitize_text_field( wp_unslash( $_POST['revision'] ) ) : '';

		// API keys are validated instead: sanitize_text_field() would silently change a key (it removes "%41" and similar).
		foreach ( array_keys( ARN_Free_AI_Providers::all() ) as $provider ) {
			if ( ! isset( $_POST['arn_free_ai']['providers'][ $provider ]['key'] ) ) {
				continue;
			}

			$key = filter_var(
				wp_unslash( $_POST['arn_free_ai']['providers'][ $provider ]['key'] ),
				FILTER_VALIDATE_REGEXP,
				array( 'options' => array( 'regexp' => self::KEY_PATTERN ) )
			);
			if ( false === $key ) {
				self::back( 'arn_free_ai_key_format' );
			}

			$input['providers'][ $provider ]['key'] = trim( $key );
		}

		if ( ! self::valid_form( $input ) ) {
			self::back( 'arn_free_ai_input' );
		}

		// URL sanitization preserves the encoded path the provider expects.
		if ( isset( $_POST['arn_free_ai']['providers']['compatible']['endpoint'] ) ) {
			$entered_endpoint = filter_var(
				wp_unslash( $_POST['arn_free_ai']['providers']['compatible']['endpoint'] ),
				FILTER_VALIDATE_REGEXP,
				array( 'options' => array( 'regexp' => '/^\s*[^\x00-\x1f\x7f<>]*\s*$/D' ) )
			);
			if ( false === $entered_endpoint ) {
				self::back( 'arn_free_ai_endpoint' );
			}
			$entered_endpoint = trim( $entered_endpoint );
			$endpoint = esc_url_raw( $entered_endpoint );
			if ( '' === $endpoint && '' !== $entered_endpoint ) {
				self::back( 'arn_free_ai_endpoint' );
			}
			$input['providers']['compatible']['endpoint'] = $endpoint;
		}

		$saved = ARN_Free_AI::update(
			static function ( $settings ) use ( $input, $revision ) {
				if ( (string) $settings['revision'] !== $revision ) {
					return new WP_Error( 'arn_free_ai_stale', '' );
				}

				return self::apply( $settings, $input );
			}
		);

		self::back( is_wp_error( $saved ) ? $saved->get_error_code() : 'saved' );
	}

	/**
	 * Removes a plugin's old settings after a key conflict, when the administrator confirms.
	 */
	public static function confirm_cleanup() {
		self::require_manager();
		check_admin_referer( 'arn_free_ai_cleanup' );

		$product  = isset( $_POST['product'] ) && is_string( $_POST['product'] ) ? sanitize_key( wp_unslash( $_POST['product'] ) ) : '';
		$products = ARN_Free_AI::products();
		if ( ! isset( $products[ $product ] ) ) {
			self::back( 'arn_free_ai_migration' );
		}

		// Without a callback the plugin keeps no old data any more: only the notice is closed.
		$state = empty( $products[ $product ]['migration'] )
			? ARN_Free_AI_Migration::close( $product )
			: ARN_Free_AI_Migration::run( $product, $products[ $product ]['migration'], true );
		self::back( is_wp_error( $state ) ? $state->get_error_code() : 'cleaned' );
	}

	/**
	 * Deletes every ARN Free AI setting, key and usage row on this site.
	 */
	public static function delete_all() {
		self::require_manager();
		check_admin_referer( 'arn_free_ai_delete_all' );

		// Only the box's own value confirms; "0", an empty value or a list does not.
		$confirm = isset( $_POST['confirm'] ) && is_string( $_POST['confirm'] ) ? filter_var( wp_unslash( $_POST['confirm'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^1$/D' ) ) ) : '';
		if ( '1' !== $confirm ) {
			self::back( 'arn_free_ai_confirm' );
		}

		// Each plugin's migration record stays (1.0.6): a migration that finished, or that keeps the plugin's old key
		// because of a key conflict, does not run again on the next admin screen, so it cannot bring the old key and
		// route back right after the deletion. AI stays off until an administrator sets it up.
		$deleted = ARN_Free_AI::update(
			static function ( $settings ) {
				return array_merge( ARN_Free_AI::defaults(), array( 'migrated' => (array) $settings['migrated'] ) );
			}
		);
		if ( is_wp_error( $deleted ) ) {
			self::back( $deleted->get_error_code() );
		}
		if ( ! $deleted['migrated'] ) {
			delete_option( ARN_Free_AI::OPTION );
		}
		ARN_Free_AI_Usage::drop();
		ARN_Free_AI::forget();
		self::back( 'deleted' );
	}

	/**
	 * Test connection with the values typed on the screen.
	 */
	public static function ajax_test() {
		self::require_ajax( 'arn_free_ai_test' );
		self::require_text_fields( array( 'engine', 'provider', 'model', 'endpoint', 'key' ) );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in require_ajax().
		$draft = array(
			'engine'   => isset( $_POST['engine'] ) ? sanitize_key( wp_unslash( $_POST['engine'] ) ) : 'direct',
			'provider' => isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '',
			'model'    => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
			'endpoint' => isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint'] ) ) : '',
			'key'      => isset( $_POST['key'] ) ? filter_var( wp_unslash( $_POST['key'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => self::KEY_PATTERN ) ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( false === $draft['key'] ) {
			self::key_format_error();
		}
		$draft['key'] = trim( $draft['key'] );

		$started = microtime( true );
		$result  = ARN_Free_AI::test( $draft );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		$message = sprintf(
			/* translators: 1: milliseconds, 2: provider and model. */
			__( 'Connection works. The AI answered in %1$d ms (%2$s).', 'arnsmart-url-manager' ),
			(int) round( ( microtime( true ) - $started ) * 1000 ),
			trim( $result['provider'] . ' ' . $result['model'] )
		);
		$message .= ' ' . sprintf(
			/* translators: 1: input tokens, 2: output tokens. */
			__( 'Tokens: %1$s in / %2$s out.', 'arnsmart-url-manager' ),
			number_format_i18n( (int) $result['input_tokens'] ),
			number_format_i18n( (int) $result['output_tokens'] )
		);
		if ( $result['estimated'] ) {
			$message .= ' ' . __( '(estimated)', 'arnsmart-url-manager' );
		}

		wp_send_json_success( array( 'message' => $message ) );
	}

	/**
	 * Load models: the provider's own list for the typed or saved key.
	 */
	public static function ajax_models() {
		self::require_ajax( 'arn_free_ai_models' );
		self::require_text_fields( array( 'provider', 'key', 'endpoint' ) );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in require_ajax().
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$key      = isset( $_POST['key'] ) ? filter_var( wp_unslash( $_POST['key'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => self::KEY_PATTERN ) ) ) : '';
		$endpoint = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( false === $key ) {
			self::key_format_error();
		}
		$key = trim( $key );

		$settings       = ARN_Free_AI::settings();
		$saved_endpoint = (string) ( $settings['providers'][ $provider ]['endpoint'] ?? '' );
		if ( '' === $endpoint ) {
			$endpoint = $saved_endpoint;
		}
		if ( '' === $key ) {
			// A saved key is only sent to the endpoint it was saved with.
			if ( 'compatible' === $provider && $endpoint !== $saved_endpoint ) {
				wp_send_json_error( array( 'message' => __( 'Enter the API key again to use it with a new endpoint.', 'arnsmart-url-manager' ) ), 400 );
			}
			$key = ARN_Free_AI_Vault::provider_key( $provider, $settings );
		}
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Enter the API key for this provider first.', 'arnsmart-url-manager' ) ), 400 );
		}

		$models = ARN_Free_AI_Providers::list_models( $provider, $key, $endpoint );
		if ( is_wp_error( $models ) ) {
			wp_send_json_error( array( 'message' => $models->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'models'  => $models,
				/* translators: %d: number of models. */
				'message' => sprintf( _n( '%d model found.', '%d models found.', count( $models ), 'arnsmart-url-manager' ), count( $models ) ),
			)
		);
	}

	/**
	 * Remove saved key for one provider.
	 */
	public static function ajax_remove_key() {
		self::require_ajax( 'arn_free_ai_remove_key' );
		self::require_text_fields( array( 'provider' ) );

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in require_ajax().
		if ( ! ARN_Free_AI_Providers::get( $provider ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown provider.', 'arnsmart-url-manager' ) ), 400 );
		}

		$saved = ARN_Free_AI::update(
			static function ( $settings ) use ( $provider ) {
				unset( $settings['providers'][ $provider ]['secret'] );

				return $settings;
			}
		);
		if ( is_wp_error( $saved ) || '' !== (string) ( $saved['providers'][ $provider ]['secret'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'The saved key could not be removed.', 'arnsmart-url-manager' ) ), 500 );
		}

		$message = __( 'The saved key was removed.', 'arnsmart-url-manager' );
		if ( 'constant' === ARN_Free_AI_Vault::key_source( $provider, $saved ) ) {
			/* translators: %s: constant name. */
			$message .= ' ' . sprintf( __( 'The key in wp-config.php (%s) is still used; remove that line to stop it.', 'arnsmart-url-manager' ), ARN_Free_AI_Vault::constant_name( $provider ) );
		}

		wp_send_json_success(
			array(
				'message'  => $message,
				'revision' => $saved['revision'],
				'source'   => ARN_Free_AI_Vault::key_source( $provider, $saved ),
			)
		);
	}

	/**
	 * Clear usage history.
	 */
	public static function ajax_clear_usage() {
		self::require_ajax( 'arn_free_ai_clear_usage' );

		if ( ! ARN_Free_AI_Usage::clear() ) {
			wp_send_json_error( array( 'message' => __( 'The usage history could not be deleted.', 'arnsmart-url-manager' ) ), 500 );
		}

		wp_send_json_success( array( 'message' => __( 'The usage history was deleted.', 'arnsmart-url-manager' ) ) );
	}

	/**
	 * Applies the posted form to the settings; every field is validated here.
	 *
	 * @param array $settings Fresh settings.
	 * @param array $input    Posted values.
	 * @return array|WP_Error
	 */
	public static function apply( array $settings, array $input ) {
		if ( ! self::valid_form( $input ) ) {
			return new WP_Error( 'arn_free_ai_input', '' );
		}

		$all    = ARN_Free_AI_Providers::all();
		$engine = sanitize_key( (string) ( $input['engine'] ?? '' ) );
		if ( ! in_array( $engine, array( '', 'direct', 'wordpress' ), true ) ) {
			$engine = '';
		}
		if ( 'wordpress' === $engine && ! ARN_Free_AI_WordPress::available() ) {
			return new WP_Error( 'arn_free_ai_wordpress', '' );
		}
		$settings['engine']        = $engine;
		$settings['engine_origin'] = '';

		$text                       = sanitize_key( (string) ( $input['text_provider'] ?? '' ) );
		$image                      = sanitize_key( (string) ( $input['image_provider'] ?? 'same' ) );
		$settings['text_provider']  = isset( $all[ $text ] ) ? $text : '';
		$settings['image_provider'] = isset( $all[ $image ] ) ? $image : 'same';

		foreach ( $all as $id => $info ) {
			$posted  = (array) ( $input['providers'][ $id ] ?? array() );
			$current = (array) ( $settings['providers'][ $id ] ?? array() );

			$current['model']       = ARN_Free_AI::clean_model( $posted['model'] ?? '' );
			$current['image_model'] = ARN_Free_AI::clean_model( $posted['image_model'] ?? '' );
			if ( 'model' === $info['image'] ) {
				$current['image_supported'] = ! empty( $posted['image_supported'] );
			}
			$key = self::clean_key( $posted['key'] ?? '' );
			if ( '' !== trim( (string) ( $posted['key'] ?? '' ) ) && '' === $key ) {
				return new WP_Error( 'arn_free_ai_key_format', '' );
			}
			if ( 'compatible' === $id ) {
				$entered_endpoint = trim( (string) ( $posted['endpoint'] ?? '' ) );
				$endpoint = esc_url_raw( $entered_endpoint );
				if ( '' !== $entered_endpoint && ( '' === $endpoint || is_wp_error( ARN_Free_AI_Providers::check_url( $endpoint ) ) ) ) {
					return new WP_Error( 'arn_free_ai_endpoint', '' );
				}
				if ( $endpoint !== ( $current['endpoint'] ?? '' ) ) {
					// A key in wp-config.php goes only to the address it was saved with (1.0.6): while the constant is
					// defined, a saved address is not changed from here, also when a key is typed (the constant wins).
					if ( '' !== ( $current['endpoint'] ?? '' ) && 'constant' === ARN_Free_AI_Vault::key_source( $id, $settings ) ) {
						return new WP_Error( 'arn_free_ai_endpoint_constant', '' );
					}
					if ( ! empty( $current['secret'] ) && '' === $key ) {
						return new WP_Error( 'arn_free_ai_endpoint_key', '' );
					}
				}
				$current['endpoint'] = $endpoint;
			}
			if ( '' !== $key ) {
				$secret = ARN_Free_AI_Vault::encrypt( $key );
				if ( is_wp_error( $secret ) ) {
					return $secret;
				}
				$current['secret'] = $secret;
			}

			$settings['providers'][ $id ] = array_filter(
				$current,
				static function ( $value ) {
					return '' !== $value && false !== $value;
				}
			);
		}

		$prices = array();
		foreach ( (array) ( $input['prices'] ?? array() ) as $pair => $price ) {
			$pair = sanitize_text_field( (string) $pair );
			if ( false === strpos( $pair, ':' ) || ! is_array( $price ) ) {
				continue;
			}
			$in  = self::number( $price['input'] ?? '', 1000000 );
			$out = self::number( $price['output'] ?? '', 1000000 );
			if ( '' !== $in || '' !== $out ) {
				$prices[ $pair ] = array(
					'input'  => $in,
					'output' => $out,
				);
			}
		}
		$settings['prices'] = $prices;

		$settings['limits'] = array(
			'tokens' => (int) self::number( preg_replace( '/[^0-9]/', '', (string) ( $input['limits']['tokens'] ?? '' ) ), 1000000000 ),
			'usd'    => (float) self::number( $input['limits']['usd'] ?? '', 1000000 ),
		);

		foreach ( array_keys( ARN_Free_AI::products() ) as $product ) {
			$settings['products'][ $product ] = array( 'allowed' => ! empty( $input['products'][ $product ] ) );
		}

		return $settings;
	}

	/**
	 * Whether the posted form has the expected shape: single values where the screen
	 * sends single values, and lists only for providers, prices, limits and plugins.
	 *
	 * @param array $input Posted values.
	 * @return bool
	 */
	private static function valid_form( array $input ) {
		foreach ( array( 'engine', 'text_provider', 'image_provider' ) as $field ) {
			if ( isset( $input[ $field ] ) && ! is_scalar( $input[ $field ] ) ) {
				return false;
			}
		}

		foreach ( array( 'limits', 'products' ) as $group ) {
			if ( isset( $input[ $group ] ) && ! self::scalar_list( $input[ $group ] ) ) {
				return false;
			}
		}

		foreach ( array( 'providers', 'prices' ) as $group ) {
			if ( ! isset( $input[ $group ] ) ) {
				continue;
			}
			if ( ! is_array( $input[ $group ] ) ) {
				return false;
			}
			foreach ( $input[ $group ] as $row ) {
				if ( ! self::scalar_list( $row ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Whether a value is a list of single values.
	 *
	 * @param mixed $value Posted value.
	 * @return bool
	 */
	private static function scalar_list( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A pasted API key, or an empty string when it has an unexpected form.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		return 1 === preg_match( self::KEY_PATTERN, $value ) ? $value : '';
	}

	/**
	 * A decimal between zero and a maximum, or an empty string when none was entered.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Upper bound.
	 * @return string
	 */
	private static function number( $value, $max ) {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '';
		}

		return (string) min( $max, max( 0, (float) $value ) );
	}

	/**
	 * Stops a form handler without the right capability.
	 */
	private static function require_manager() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'arnsmart-url-manager' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Checks the nonce and capability of an AJAX action.
	 *
	 * @param string $action Nonce action.
	 */
	private static function require_ajax( $action ) {
		if ( ! check_ajax_referer( $action, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Reload it and try again.', 'arnsmart-url-manager' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'arnsmart-url-manager' ) ), 403 );
		}
	}

	/**
	 * Stops an AJAX action when a field that must be one value arrives as a list.
	 *
	 * @param string[] $fields Posted field names.
	 */
	private static function require_text_fields( array $fields ) {
		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after require_ajax(); only the type is checked here.
				wp_send_json_error( array( 'message' => __( 'The request contained unexpected values. Reload the page and try again.', 'arnsmart-url-manager' ) ), 400 );
			}
		}
	}

	/**
	 * Stops an AJAX action when the typed API key has an unexpected form.
	 */
	private static function key_format_error() {
		wp_send_json_error( array( 'message' => self::notice( 'arn_free_ai_key_format' )[1] ), 400 );
	}

	/**
	 * Returns to the settings screen with one fixed notice.
	 *
	 * @param string $notice Notice code.
	 */
	private static function back( $notice ) {
		wp_safe_redirect( add_query_arg( 'arn_free_ai_notice', sanitize_key( $notice ), arn_free_ai_url() ) );
		exit;
	}

	/**
	 * Message for a notice code.
	 *
	 * @param string $code Notice code.
	 * @return array Type (success or error) and message, or an empty array.
	 */
	public static function notice( $code ) {
		$messages = array(
			'saved'                  => array( 'success', __( 'Settings saved.', 'arnsmart-url-manager' ) ),
			'cleaned'                => array( 'success', __( 'The old AI settings of the plugin were removed.', 'arnsmart-url-manager' ) ),
			'deleted'                => array( 'success', __( 'All ARN Free AI settings, keys and usage were deleted.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_stale'      => array( 'error', __( 'The settings were changed in another window. Nothing was saved; check the values below and save again.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_busy'       => array( 'error', __( 'The settings are being saved elsewhere. Try again in a moment.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_vault'      => array( 'error', __( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing). Nothing was saved. You can put the key in wp-config.php instead.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_key_format' => array( 'error', __( 'An API key has an unexpected form (spaces, characters other than letters, digits and symbols, or more than 1024 characters). Nothing was saved.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_input'      => array( 'error', __( 'The form contained unexpected values. Nothing was saved; reload the page and save again.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_endpoint'   => array( 'error', __( 'The compatible provider address must be a public HTTPS address. Nothing was saved.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_wordpress'  => array( 'error', __( 'WordPress AI needs WordPress 7.0 or later. Nothing was saved.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_endpoint_key' => array( 'error', __( 'Enter the API key again or remove the saved key before changing the compatible provider address. Nothing was saved.', 'arnsmart-url-manager' ) ),
			/* translators: %s: constant name. */
			'arn_free_ai_endpoint_constant' => array( 'error', sprintf( __( 'The compatible provider key comes from wp-config.php (%s), so it is sent only to the saved address. To use another address, remove that line from wp-config.php, change the address, then add the key for the new address. Nothing was saved.', 'arnsmart-url-manager' ), ARN_Free_AI_Vault::constant_name( 'compatible' ) ) ),
			'arn_free_ai_confirm'    => array( 'error', __( 'Tick the confirmation box to delete all ARN Free AI data.', 'arnsmart-url-manager' ) ),
			'arn_free_ai_migration'  => array( 'error', __( 'The old AI settings could not be removed. Try again, or contact support.', 'arnsmart-url-manager' ) ),
		);

		return $messages[ $code ] ?? array();
	}
}
