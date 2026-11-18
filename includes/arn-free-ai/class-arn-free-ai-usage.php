<?php
/**
 * ARN Free AI usage ledger: one row per day and route, written with one atomic query.
 *
 * No prompt, answer or key is stored. Cost uses the price entered at request time
 * and is an estimate; the provider's bill is the final word.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Usage { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const SCHEMA        = '1.0.0';
	const SCHEMA_OPTION = 'arn_free_ai_schema';
	const KEEP_MONTHS   = 24;

	/**
	 * Ledger table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'arn_free_ai_usage';
	}

	/**
	 * Whether the ledger can be written. The table is created only on admin
	 * screens (not AJAX) and in cron, never during a visitor or AJAX request.
	 *
	 * @return bool
	 */
	public static function ready() {
		if ( self::SCHEMA === get_option( self::SCHEMA_OPTION ) ) {
			return true;
		}
		if ( wp_doing_cron() || ( is_admin() && ! wp_doing_ajax() ) ) {
			return self::install();
		}

		return false;
	}

	/**
	 * Creates or updates the table under a lock.
	 *
	 * @return bool
	 */
	public static function install() {
		global $wpdb;

		if ( self::SCHEMA === get_option( self::SCHEMA_OPTION ) ) {
			return true;
		}

		$lock = 'arn_free_ai_schema_' . get_current_blog_id();
		if ( ! ARN_Free_AI::lock( $lock ) ) {
			return false;
		}

		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$table     = self::table();
			$collation = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				route char(40) NOT NULL,
				product varchar(32) NOT NULL,
				feature varchar(64) NOT NULL,
				engine varchar(16) NOT NULL,
				provider varchar(64) NOT NULL,
				model varchar(191) NOT NULL,
				requests int(10) unsigned NOT NULL DEFAULT 0,
				failed int(10) unsigned NOT NULL DEFAULT 0,
				estimated int(10) unsigned NOT NULL DEFAULT 0,
				input_tokens bigint(20) unsigned NOT NULL DEFAULT 0,
				output_tokens bigint(20) unsigned NOT NULL DEFAULT 0,
				cost decimal(20,10) NOT NULL DEFAULT 0,
				priced int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_route (day,route),
				KEY product_day (product,day)
				) $collation;"
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check that the table was created.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				return false;
			}

			// Autoloaded: wp-admin screens check this small marker on every request.
			update_option( self::SCHEMA_OPTION, self::SCHEMA, true );

			return true;
		} finally {
			ARN_Free_AI::unlock( $lock );
		}
	}

	/**
	 * Adds to the day's row for one route (one query, no read first).
	 *
	 * @param array $row day, product, feature, engine, provider, model and the counters.
	 * @return bool
	 */
	public static function add( array $row ) {
		global $wpdb;

		$row = array_merge(
			array(
				'day'           => wp_date( 'Y-m-d' ),
				'product'       => '',
				'feature'       => 'other',
				'engine'        => '',
				'provider'      => '',
				'model'         => '',
				'requests'      => 1,
				'failed'        => 0,
				'estimated'     => 0,
				'input_tokens'  => 0,
				'output_tokens' => 0,
				'cost'          => 0,
				'priced'        => 0,
			),
			$row
		);

		$product  = substr( sanitize_key( $row['product'] ), 0, 32 );
		$feature  = substr( sanitize_key( $row['feature'] ), 0, 64 );
		$engine   = substr( sanitize_key( $row['engine'] ), 0, 16 );
		$provider = substr( sanitize_text_field( (string) $row['provider'] ), 0, 64 );
		$model    = substr( sanitize_text_field( (string) $row['model'] ), 0, 191 );
		$route    = sha1( $product . '|' . $feature . '|' . $engine . '|' . $provider . '|' . $model );
		$table    = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic counter on the module's own table; the table name comes from $wpdb->prefix.
		$written = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $table (day, route, product, feature, engine, provider, model, requests, failed, estimated, input_tokens, output_tokens, cost, priced)
				VALUES (%s, %s, %s, %s, %s, %s, %s, %d, %d, %d, %d, %d, %s, %d)
				ON DUPLICATE KEY UPDATE
					requests = requests + VALUES(requests),
					failed = failed + VALUES(failed),
					estimated = estimated + VALUES(estimated),
					input_tokens = input_tokens + VALUES(input_tokens),
					output_tokens = output_tokens + VALUES(output_tokens),
					cost = cost + VALUES(cost),
					priced = priced + VALUES(priced)",
				$row['day'],
				$route,
				$product,
				$feature,
				$engine,
				$provider,
				$model,
				max( 0, (int) $row['requests'] ),
				max( 0, (int) $row['failed'] ),
				max( 0, (int) $row['estimated'] ),
				max( 0, (int) $row['input_tokens'] ),
				max( 0, (int) $row['output_tokens'] ),
				sprintf( '%.10F', max( 0, (float) $row['cost'] ) ),
				max( 0, (int) $row['priced'] )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

		return false !== $written;
	}

	/**
	 * Records one finished request (successful or failed).
	 *
	 * @param string         $product  Product id.
	 * @param string         $feature  Feature id.
	 * @param string         $engine   direct or wordpress.
	 * @param array          $route    provider and model that were asked.
	 * @param array|WP_Error $result   Request result.
	 * @param array          $settings ARN Free AI settings (for prices).
	 * @return float|null Cost of this request, or null when unknown.
	 */
	public static function record( $product, $feature, $engine, array $route, $result, array $settings ) {
		$failed = is_wp_error( $result );
		$data   = $failed ? (array) $result->get_error_data() : $result;
		$in     = $data['input_tokens'] ?? null;
		$out    = $data['output_tokens'] ?? null;
		$model  = (string) ( ! empty( $data['model'] ) ? $data['model'] : $route['model'] );

		$provider = (string) ( ! empty( $data['provider'] ) ? $data['provider'] : $route['provider'] );
		$cost     = self::cost( $settings, $provider, $model, $in, $out );

		self::add(
			array(
				'product'       => $product,
				'feature'       => $feature,
				'engine'        => $engine,
				'provider'      => $provider,
				'model'         => $model,
				'failed'        => $failed ? 1 : 0,
				'estimated'     => ! empty( $data['estimated'] ) ? 1 : 0,
				'input_tokens'  => (int) $in,
				'output_tokens' => (int) $out,
				'cost'          => null === $cost ? 0 : $cost,
				'priced'        => null === $cost ? 0 : 1,
			)
		);

		return $cost;
	}

	/**
	 * Cost in USD from the price entered for provider:model, or null when unknown.
	 *
	 * @param array    $settings ARN Free AI settings.
	 * @param string   $provider Provider id.
	 * @param string   $model    Model id.
	 * @param int|null $in       Input tokens.
	 * @param int|null $out      Output tokens.
	 * @return float|null
	 */
	public static function cost( array $settings, $provider, $model, $in, $out ) {
		$price = $settings['prices'][ $provider . ':' . $model ] ?? null;
		if ( ! is_array( $price ) || ( '' === (string) ( $price['input'] ?? '' ) && '' === (string) ( $price['output'] ?? '' ) ) ) {
			return null;
		}
		if ( null === $in && null === $out ) {
			return null;
		}

		return ( (int) $in * (float) ( $price['input'] ?? 0 ) + (int) $out * (float) ( $price['output'] ?? 0 ) ) / 1000000;
	}

	/**
	 * Rough token count for answers without usage data: about four characters per token.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function estimate( $text ) {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );

		return (int) ceil( $length / 4 );
	}

	/**
	 * Error when this month's limit is reached, otherwise null.
	 *
	 * @param array $settings ARN Free AI settings.
	 * @return WP_Error|null
	 */
	public static function limit_error( array $settings ) {
		$tokens = absint( $settings['limits']['tokens'] ?? 0 );
		$usd    = (float) ( $settings['limits']['usd'] ?? 0 );
		if ( ! $tokens && $usd <= 0 ) {
			return null;
		}

		$month = self::totals( wp_date( 'Y-m-01' ), wp_date( 'Y-m-t' ) );
		if ( ( $tokens && $month['input_tokens'] + $month['output_tokens'] >= $tokens ) || ( $usd > 0 && $month['cost'] >= $usd ) ) {
			return new WP_Error( 'arn_free_ai_limit', __( 'The monthly AI limit is reached, so no request was sent. Raise or clear the limit under Settings → ARN Free AI, or wait until next month.', 'arnsmart-url-manager' ) );
		}

		return null;
	}

	/**
	 * Totals for a date range, optionally for one product.
	 *
	 * @param string $from    First day, Y-m-d.
	 * @param string $to      Last day, Y-m-d.
	 * @param string $product Product id or empty for all.
	 * @return array
	 */
	public static function totals( $from, $to, $product = '' ) {
		$rows = self::report(
			array(
				'from'    => $from,
				'to'      => $to,
				'product' => $product,
				'group'   => 'all',
			)
		);

		return $rows ? $rows[0] : self::blank();
	}

	/**
	 * Grouped usage rows.
	 *
	 * @param array $args from, to (Y-m-d), product, group: all, day, month, product, feature, provider.
	 * @return array
	 */
	public static function report( array $args ) {
		global $wpdb;

		if ( self::SCHEMA !== get_option( self::SCHEMA_OPTION ) ) {
			return array();
		}

		$groups = array(
			'all'      => "'all'",
			'day'      => 'day',
			'month'    => "DATE_FORMAT(day, '%Y-%m')",
			'product'  => 'product',
			'feature'  => 'feature',
			'provider' => "CONCAT(provider, ':', model)",
		);
		$group  = $groups[ $args['group'] ?? 'all' ] ?? $groups['all'];
		$table  = self::table();
		$where  = $wpdb->prepare( 'day >= %s AND day <= %s', $args['from'] ?? '1970-01-01', $args['to'] ?? '9999-12-31' );
		if ( ! empty( $args['product'] ) ) {
			$where .= $wpdb->prepare( ' AND product = %s', sanitize_key( $args['product'] ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Report on the module's own table; $group comes from the fixed list above and $where is prepared.
		$rows = $wpdb->get_results(
			"SELECT $group AS label, SUM(requests) AS requests, SUM(failed) AS failed, SUM(estimated) AS estimated,
				SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens, SUM(cost) AS cost, SUM(priced) AS priced
			FROM $table WHERE $where GROUP BY label ORDER BY label DESC",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( null === $row['requests'] ) {
				continue;
			}
			$out[] = array(
				'label'         => (string) $row['label'],
				'requests'      => (int) $row['requests'],
				'failed'        => (int) $row['failed'],
				'estimated'     => (int) $row['estimated'],
				'input_tokens'  => (int) $row['input_tokens'],
				'output_tokens' => (int) $row['output_tokens'],
				'cost'          => (float) $row['cost'],
				'priced'        => (int) $row['priced'],
			);
		}

		return $out;
	}

	/**
	 * Provider:model pairs seen in the last three months (for the Prices table).
	 *
	 * @return array
	 */
	public static function recent_models() {
		$labels = array();
		foreach ( self::report( array( 'from' => wp_date( 'Y-m-01', strtotime( '-3 months' ) ), 'group' => 'provider' ) ) as $row ) {
			$pair = explode( ':', $row['label'], 2 );
			// Imported rows without a model and WordPress AI rows without a provider cannot be priced.
			if ( 2 === count( $pair ) && '' !== $pair[0] && '' !== $pair[1] && 'wordpress' !== $pair[0] ) {
				$labels[] = $row['label'];
			}
		}

		return $labels;
	}

	/**
	 * Removes rows older than the keeping period, at most 500 per call.
	 */
	public static function cleanup() {
		global $wpdb;

		if ( self::SCHEMA !== get_option( self::SCHEMA_OPTION ) ) {
			return;
		}

		$table  = self::table();
		$before = wp_date( 'Y-m-01', strtotime( '-' . self::KEEP_MONTHS . ' months' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded cleanup of the module's own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE day < %s LIMIT 500", $before ) );
	}

	/**
	 * Deletes every usage row.
	 *
	 * @return bool
	 */
	public static function clear() {
		global $wpdb;

		if ( self::SCHEMA !== get_option( self::SCHEMA_OPTION ) ) {
			return true;
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Administrator-confirmed clearing of the module's own table.
		return false !== $wpdb->query( "DELETE FROM $table" );
	}

	/**
	 * Drops the table and its schema marker.
	 */
	public static function drop() {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Administrator-confirmed removal of the module's own table.
		$wpdb->query( "DROP TABLE IF EXISTS $table" );
		delete_option( self::SCHEMA_OPTION );
	}

	/**
	 * Adds the ledger table of a site being deleted from a network to the tables WordPress drops with it (1.0.6).
	 * Only while an ARN Free plugin is loaded in that request (network-active, or active on the main site); the table
	 * of a plugin active only on the deleted sub-site stays.
	 *
	 * @param string[] $tables  Tables WordPress drops.
	 * @param int      $site_id The site being deleted.
	 * @return string[]
	 */
	public static function drop_tables( $tables, $site_id ) {
		global $wpdb;

		$tables   = (array) $tables;
		$tables[] = $wpdb->get_blog_prefix( (int) $site_id ) . 'arn_free_ai_usage';

		return $tables;
	}

	/**
	 * An empty totals row.
	 *
	 * @return array
	 */
	public static function blank() {
		return array(
			'label'         => '',
			'requests'      => 0,
			'failed'        => 0,
			'estimated'     => 0,
			'input_tokens'  => 0,
			'output_tokens' => 0,
			'cost'          => 0.0,
			'priced'        => 0,
		);
	}
}
