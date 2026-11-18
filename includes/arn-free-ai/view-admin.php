<?php
/**
 * Settings → ARN Free AI screen.
 *
 * Returns the function that draws the screen; ARN_Free_AI_Admin::render() calls it with
 * the settings, providers, registered plugins and notice. Every variable of the screen
 * stays inside that function. No saved key or ciphertext is ever printed.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

return static function ( $arn_free_ai_settings, $arn_free_ai_providers, $arn_free_ai_products, $arn_free_ai_notice ) {
	$arn_free_ai_caps    = array(
		'yes'   => __( 'Text + Image', 'arnsmart-url-manager' ),
		'no'    => __( 'Text only', 'arnsmart-url-manager' ),
		'model' => __( 'Text + Image on some models', 'arnsmart-url-manager' ),
	);
	$arn_free_ai_sources = array(
		'saved'      => __( 'Key saved', 'arnsmart-url-manager' ),
		'none'       => __( 'No key yet', 'arnsmart-url-manager' ),
		'constant'   => __( 'Key from wp-config.php', 'arnsmart-url-manager' ),
		'unreadable' => __( 'Key cannot be read — enter it again', 'arnsmart-url-manager' ),
	);
	$arn_free_ai_engine  = (string) $arn_free_ai_settings['engine'];
	$arn_free_ai_wp      = ARN_Free_AI_WordPress::available();
	$arn_free_ai_month   = ARN_Free_AI_Usage::totals( wp_date( 'Y-m-01' ), wp_date( 'Y-m-t' ) );
	$arn_free_ai_limit   = ARN_Free_AI_Usage::limit_error( $arn_free_ai_settings );
	$arn_free_ai_runner  = basename( dirname( __DIR__, 2 ) );

	$arn_free_ai_money = static function ( $usd ) {
		$usd = (float) $usd;

		return '$' . number_format_i18n( $usd, $usd > 0 && $usd < 0.01 ? 4 : 2 );
	};

	$arn_free_ai_features = array(
		'test'     => __( 'Connection tests', 'arnsmart-url-manager' ),
		'imported' => __( 'Imported from the plugin', 'arnsmart-url-manager' ),
		'other'    => __( 'Other', 'arnsmart-url-manager' ),
	);
	foreach ( $arn_free_ai_products as $arn_free_ai_product ) {
		foreach ( $arn_free_ai_product['features'] as $arn_free_ai_feature => $arn_free_ai_label ) {
			$arn_free_ai_features[ sanitize_key( $arn_free_ai_feature ) ] = (string) $arn_free_ai_label;
		}
	}

	$arn_free_ai_pairs = array_keys( (array) $arn_free_ai_settings['prices'] );
	foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) {
		$arn_free_ai_config = (array) ( $arn_free_ai_settings['providers'][ $arn_free_ai_id ] ?? array() );
		$arn_free_ai_used   = 'none' !== ARN_Free_AI_Vault::key_source( $arn_free_ai_id, $arn_free_ai_settings )
			|| $arn_free_ai_id === $arn_free_ai_settings['text_provider']
			|| $arn_free_ai_id === $arn_free_ai_settings['image_provider'];
		foreach ( array( 'model', 'image_model' ) as $arn_free_ai_field ) {
			if ( $arn_free_ai_used && ! empty( $arn_free_ai_config[ $arn_free_ai_field ] ) ) {
				$arn_free_ai_pairs[] = $arn_free_ai_id . ':' . $arn_free_ai_config[ $arn_free_ai_field ];
			}
		}
	}
	$arn_free_ai_pairs = array_unique( array_merge( $arn_free_ai_pairs, ARN_Free_AI_Usage::recent_models() ) );
	sort( $arn_free_ai_pairs );

	$arn_free_ai_table = static function ( array $rows, callable $name ) use ( $arn_free_ai_money ) {
		?>
		<table class="widefat striped arn-free-ai__table">
			<thead>
				<tr>
					<th scope="col"></th>
					<th scope="col"><?php esc_html_e( 'Requests', 'arnsmart-url-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Failed', 'arnsmart-url-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Input tokens', 'arnsmart-url-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Output tokens', 'arnsmart-url-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost', 'arnsmart-url-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $name( $row['label'] ) ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['failed'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['input_tokens'] ) ); ?></td>
						<td>
							<?php echo esc_html( number_format_i18n( $row['output_tokens'] ) ); ?>
							<?php if ( $row['estimated'] ) : ?>
								<small><?php esc_html_e( '(part estimated)', 'arnsmart-url-manager' ); ?></small>
							<?php endif; ?>
						</td>
						<td>
							<?php
							if ( ! $row['priced'] ) {
								echo '—';
							} else {
								echo esc_html( '≈' . $arn_free_ai_money( $row['cost'] ) . ( $row['priced'] < $row['requests'] ? ' *' : '' ) );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	};
	?>
	<div class="wrap arn-free-ai">
		<h1>ARN Free AI</h1>
		<p class="arn-free-ai__intro"><?php esc_html_e( 'One AI connection for the ARN Free plugins on this site. Requests go only to the AI provider you choose here, with your own API key. Nothing is sent to ARN.', 'arnsmart-url-manager' ); ?></p>

		<?php $arn_free_ai_message = ARN_Free_AI_Admin::notice( $arn_free_ai_notice ); ?>
		<?php if ( $arn_free_ai_message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $arn_free_ai_message[0] ); ?>"><p><?php echo esc_html( $arn_free_ai_message[1] ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! ARN_Free_AI_Vault::available() ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing), so keys cannot be saved here. Put the key in wp-config.php instead, for example define( \'ARN_FREE_AI_OPENAI_KEY\', \'…\' );', 'arnsmart-url-manager' ); ?></p></div>
		<?php endif; ?>

		<?php foreach ( $arn_free_ai_products as $arn_free_ai_product_id => $arn_free_ai_product ) : ?>
			<?php
			$arn_free_ai_migrated = (array) ( $arn_free_ai_settings['migrated'][ $arn_free_ai_product_id ] ?? array() );
			$arn_free_ai_state    = (string) ( $arn_free_ai_migrated['state'] ?? '' );
			?>
			<?php if ( 'conflict' === $arn_free_ai_state ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: plugin name, 2: provider names. */
								__( '%1$s had its own API key for %2$s, but ARN Free AI already had a different key saved, so the saved key was kept. The plugin still stores its old key. If you want to use that key, enter it below and save. Then remove the old settings of the plugin.', 'arnsmart-url-manager' ),
								$arn_free_ai_product['label'],
								implode(
									', ',
									array_map(
										static function ( $provider ) use ( $arn_free_ai_providers ) {
											return $arn_free_ai_providers[ $provider ]['label'] ?? (string) $provider;
										},
										(array) ( $arn_free_ai_migrated['conflicts'] ?? array() )
									)
								)
							)
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="arn_free_ai_cleanup">
						<input type="hidden" name="product" value="<?php echo esc_attr( $arn_free_ai_product_id ); ?>">
						<?php wp_nonce_field( 'arn_free_ai_cleanup' ); ?>
						<p><button type="submit" class="button"><?php esc_html_e( 'Remove the old settings of the plugin', 'arnsmart-url-manager' ); ?></button></p>
					</form>
				</div>
			<?php elseif ( '' !== $arn_free_ai_state && 'done' !== $arn_free_ai_state ) : ?>
				<div class="notice notice-info">
					<p>
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Moving the old AI settings of %s is not finished yet. It continues when you open another admin page.', 'arnsmart-url-manager' ), $arn_free_ai_product['label'] ) );
						?>
					</p>
				</div>
			<?php endif; ?>
			<?php foreach ( ARN_Free_AI_Migration::old_constants( $arn_free_ai_product_id ) as $arn_free_ai_old => $arn_free_ai_new ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						/* translators: 1: old constant name, 2: new constant name. */
						echo esc_html( sprintf( __( 'wp-config.php still defines %1$s. ARN Free AI does not read it. Rename it to %2$s, or remove the line and save the key below.', 'arnsmart-url-manager' ), $arn_free_ai_old, $arn_free_ai_new ) );
						?>
					</p>
				</div>
			<?php endforeach; ?>
		<?php endforeach; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arn-free-ai__form" data-arn-free-ai-form>
			<input type="hidden" name="action" value="arn_free_ai_save">
			<input type="hidden" name="revision" value="<?php echo esc_attr( (string) $arn_free_ai_settings['revision'] ); ?>" data-arn-free-ai-revision>
			<?php wp_nonce_field( 'arn_free_ai_save' ); ?>

			<section class="arn-free-ai__section">
				<h2><?php esc_html_e( 'Connection', 'arnsmart-url-manager' ); ?></h2>
				<fieldset class="arn-free-ai__engines">
					<legend class="screen-reader-text"><?php esc_html_e( 'AI engine', 'arnsmart-url-manager' ); ?></legend>
					<label>
						<input type="radio" name="arn_free_ai[engine]" value="" data-arn-free-ai-engine <?php checked( '', $arn_free_ai_engine ); ?>>
						<?php esc_html_e( 'Off — no AI requests are sent', 'arnsmart-url-manager' ); ?>
					</label>
					<label>
						<input type="radio" name="arn_free_ai[engine]" value="direct" data-arn-free-ai-engine <?php checked( 'direct', $arn_free_ai_engine ); ?>>
						<?php esc_html_e( 'Direct provider — use your own API key with one of the providers below', 'arnsmart-url-manager' ); ?>
					</label>
					<label>
						<input type="radio" name="arn_free_ai[engine]" value="wordpress" data-arn-free-ai-engine <?php checked( 'wordpress', $arn_free_ai_engine ); ?> <?php disabled( ! $arn_free_ai_wp ); ?>>
						<?php esc_html_e( 'WordPress AI — use the provider connected under Settings → Connectors', 'arnsmart-url-manager' ); ?>
						<?php if ( ! $arn_free_ai_wp ) : ?>
							<span class="description"><?php esc_html_e( '(needs WordPress 7.0 or later)', 'arnsmart-url-manager' ); ?></span>
						<?php endif; ?>
					</label>
				</fieldset>

				<div class="arn-free-ai__panel" data-arn-free-ai-panel="wordpress">
					<p class="description"><?php esc_html_e( 'WordPress keeps the provider key under Settings → Connectors; ARN Free AI does not ask for it or store it. Usage is counted here from what WordPress reports.', 'arnsmart-url-manager' ); ?></p>
					<p class="arn-free-ai__actions" data-arn-free-ai-card="wordpress">
						<button type="button" class="button button-primary" data-arn-free-ai-action="test" <?php disabled( ! $arn_free_ai_wp ); ?>><?php esc_html_e( 'Test connection', 'arnsmart-url-manager' ); ?></button>
						<span class="arn-free-ai__status" role="status" aria-live="polite" data-arn-free-ai-status></span>
					</p>
				</div>

				<div class="arn-free-ai__panel" data-arn-free-ai-panel="direct">
					<p class="arn-free-ai__choice">
						<label for="arn-free-ai-text-provider"><strong><?php esc_html_e( 'Provider for text', 'arnsmart-url-manager' ); ?></strong></label>
						<select id="arn-free-ai-text-provider" name="arn_free_ai[text_provider]" data-arn-free-ai-text>
							<option value=""><?php esc_html_e( 'Choose a provider', 'arnsmart-url-manager' ); ?></option>
							<?php foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) : ?>
								<option value="<?php echo esc_attr( $arn_free_ai_id ); ?>" <?php selected( $arn_free_ai_id, $arn_free_ai_settings['text_provider'] ); ?>><?php echo esc_html( $arn_free_ai_info['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="arn-free-ai__choice">
						<label for="arn-free-ai-image-provider"><strong><?php esc_html_e( 'Provider for images', 'arnsmart-url-manager' ); ?></strong></label>
						<select id="arn-free-ai-image-provider" name="arn_free_ai[image_provider]" data-arn-free-ai-image>
							<option value="same"><?php esc_html_e( 'Same as text', 'arnsmart-url-manager' ); ?></option>
							<?php foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) : ?>
								<?php if ( 'no' !== $arn_free_ai_info['image'] ) : ?>
									<option value="<?php echo esc_attr( $arn_free_ai_id ); ?>" <?php selected( $arn_free_ai_id, $arn_free_ai_settings['image_provider'] ); ?>><?php echo esc_html( $arn_free_ai_info['label'] ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						<span class="description"><?php esc_html_e( 'Used by features that look at pictures, such as alt text. Each provider keeps its own key and model.', 'arnsmart-url-manager' ); ?></span>
					</p>

					<?php foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) : ?>
						<?php
						$arn_free_ai_config = (array) ( $arn_free_ai_settings['providers'][ $arn_free_ai_id ] ?? array() );
						$arn_free_ai_source = ARN_Free_AI_Vault::key_source( $arn_free_ai_id, $arn_free_ai_settings );
						$arn_free_ai_name   = 'arn_free_ai[providers][' . $arn_free_ai_id . ']';
						$arn_free_ai_dom    = 'arn-free-ai-' . $arn_free_ai_id;
						?>
						<div class="arn-free-ai__card" data-arn-free-ai-card="<?php echo esc_attr( $arn_free_ai_id ); ?>">
							<h3>
								<?php echo esc_html( $arn_free_ai_info['label'] ); ?>
								<span class="arn-free-ai__badge"><?php echo esc_html( $arn_free_ai_caps[ $arn_free_ai_info['image'] ] ); ?></span>
								<span class="arn-free-ai__badge arn-free-ai__badge--<?php echo esc_attr( $arn_free_ai_source ); ?>" data-arn-free-ai-key-badge><?php echo esc_html( $arn_free_ai_sources[ $arn_free_ai_source ] ); ?></span>
							</h3>

							<p>
								<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-key"><?php esc_html_e( 'API key', 'arnsmart-url-manager' ); ?></label><br>
								<input type="password" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-key" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[key]" value="" autocomplete="new-password" data-arn-free-ai-field="key">
								<span class="description"><?php esc_html_e( 'Leave empty to keep the saved key.', 'arnsmart-url-manager' ); ?></span>
								<?php if ( '' !== $arn_free_ai_info['key_url'] ) : ?>
									<a href="<?php echo esc_url( $arn_free_ai_info['key_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Where do I get a key?', 'arnsmart-url-manager' ); ?></a>
								<?php endif; ?>
							</p>

							<?php if ( 'compatible' === $arn_free_ai_id ) : ?>
								<p>
									<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-endpoint"><?php esc_html_e( 'Endpoint', 'arnsmart-url-manager' ); ?></label><br>
									<input type="url" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-endpoint" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[endpoint]" value="<?php echo esc_attr( (string) ( $arn_free_ai_config['endpoint'] ?? '' ) ); ?>" placeholder="https://example.com/v1/chat/completions" data-arn-free-ai-field="endpoint">
									<span class="description"><?php esc_html_e( 'The full HTTPS chat-completions address of your service.', 'arnsmart-url-manager' ); ?></span>
								</p>
							<?php endif; ?>

							<p>
								<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-model"><?php esc_html_e( 'Model ID', 'arnsmart-url-manager' ); ?></label><br>
								<input type="text" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-model" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[model]" value="<?php echo esc_attr( (string) ( $arn_free_ai_config['model'] ?? '' ) ); ?>" list="<?php echo esc_attr( $arn_free_ai_dom ); ?>-models" autocomplete="off" data-arn-free-ai-field="model">
								<datalist id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-models" data-arn-free-ai-models></datalist>
								<span class="description"><?php esc_html_e( 'Model names change often: click "Load models" to see the ones your key can use.', 'arnsmart-url-manager' ); ?></span>
							</p>

							<?php if ( 'no' !== $arn_free_ai_info['image'] ) : ?>
								<p>
									<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-image-model"><?php esc_html_e( 'Image model ID (optional)', 'arnsmart-url-manager' ); ?></label><br>
									<input type="text" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-image-model" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[image_model]" value="<?php echo esc_attr( (string) ( $arn_free_ai_config['image_model'] ?? '' ) ); ?>" list="<?php echo esc_attr( $arn_free_ai_dom ); ?>-models" autocomplete="off">
									<span class="description"><?php esc_html_e( 'Leave empty to use the model above for images too.', 'arnsmart-url-manager' ); ?></span>
								</p>
							<?php endif; ?>

							<?php if ( 'model' === $arn_free_ai_info['image'] ) : ?>
								<p>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[image_supported]" value="1" <?php checked( ! empty( $arn_free_ai_config['image_supported'] ) ); ?>>
										<?php esc_html_e( 'The image model I entered can read images', 'arnsmart-url-manager' ); ?>
									</label>
								</p>
							<?php endif; ?>

							<p class="arn-free-ai__actions">
								<button type="button" class="button" data-arn-free-ai-action="models"><?php esc_html_e( 'Load models', 'arnsmart-url-manager' ); ?></button>
								<button type="button" class="button button-primary" data-arn-free-ai-action="test"><?php esc_html_e( 'Test connection', 'arnsmart-url-manager' ); ?></button>
								<?php if ( 'saved' === $arn_free_ai_source || 'unreadable' === $arn_free_ai_source ) : ?>
									<button type="button" class="button-link button-link-delete" data-arn-free-ai-action="remove_key"><?php esc_html_e( 'Remove saved key', 'arnsmart-url-manager' ); ?></button>
								<?php endif; ?>
								<span class="arn-free-ai__status" role="status" aria-live="polite" data-arn-free-ai-status></span>
							</p>
						</div>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="arn-free-ai__section">
				<h2><?php esc_html_e( 'Prices', 'arnsmart-url-manager' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Optional. Copy the price of each model from the provider\'s pricing page (US dollars per 1 million tokens). Without a price, usage shows tokens only. 0 means free.', 'arnsmart-url-manager' ); ?></p>
				<?php if ( $arn_free_ai_pairs ) : ?>
					<table class="widefat striped arn-free-ai__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Provider and model', 'arnsmart-url-manager' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Input $ per 1M tokens', 'arnsmart-url-manager' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Output $ per 1M tokens', 'arnsmart-url-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $arn_free_ai_pairs as $arn_free_ai_pair ) : ?>
								<?php $arn_free_ai_price = (array) ( $arn_free_ai_settings['prices'][ $arn_free_ai_pair ] ?? array() ); ?>
								<tr>
									<th scope="row"><code><?php echo esc_html( $arn_free_ai_pair ); ?></code></th>
									<td><input type="text" inputmode="decimal" class="small-text" name="arn_free_ai[prices][<?php echo esc_attr( $arn_free_ai_pair ); ?>][input]" value="<?php echo esc_attr( (string) ( $arn_free_ai_price['input'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Input price', 'arnsmart-url-manager' ); ?>"></td>
									<td><input type="text" inputmode="decimal" class="small-text" name="arn_free_ai[prices][<?php echo esc_attr( $arn_free_ai_pair ); ?>][output]" value="<?php echo esc_attr( (string) ( $arn_free_ai_price['output'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Output price', 'arnsmart-url-manager' ); ?>"></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<p><?php esc_html_e( 'Models appear here after you enter a model ID and save, or after the first requests.', 'arnsmart-url-manager' ); ?></p>
				<?php endif; ?>
			</section>

			<section class="arn-free-ai__section" data-arn-free-ai-usage>
				<h2><?php esc_html_e( 'Usage and limits', 'arnsmart-url-manager' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Counted from every request the ARN Free plugins send. Token numbers come from the provider; when it reports none they are estimated from the text length. Cost is an estimate from the prices above; your provider bill is the final word.', 'arnsmart-url-manager' ); ?></p>
				<div class="arn-free-ai__metrics">
					<div><strong data-arn-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arn_free_ai_month['requests'] ) ); ?></strong><span><?php esc_html_e( 'Requests this month', 'arnsmart-url-manager' ); ?></span></div>
					<div><strong data-arn-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arn_free_ai_month['input_tokens'] + $arn_free_ai_month['output_tokens'] ) ); ?></strong><span><?php esc_html_e( 'Tokens this month', 'arnsmart-url-manager' ); ?></span></div>
					<div><strong data-arn-free-ai-empty="—"><?php echo esc_html( $arn_free_ai_month['priced'] ? '≈' . $arn_free_ai_money( $arn_free_ai_month['cost'] ) : '—' ); ?></strong><span><?php esc_html_e( 'Cost this month', 'arnsmart-url-manager' ); ?></span></div>
					<div><strong data-arn-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arn_free_ai_month['failed'] ) ); ?></strong><span><?php esc_html_e( 'Failed this month', 'arnsmart-url-manager' ); ?></span></div>
				</div>
				<?php if ( $arn_free_ai_limit ) : ?>
					<div class="notice notice-warning inline" data-arn-free-ai-usage-report><p><?php esc_html_e( 'The monthly limit is reached: AI requests are paused until next month (connection tests still work).', 'arnsmart-url-manager' ); ?></p></div>
				<?php endif; ?>

				<?php
				$arn_free_ai_from = wp_date( 'Y-m-01' );
				$arn_free_ai_to   = wp_date( 'Y-m-t' );
				$arn_free_ai_sets = array(
					'product'  => array(
						__( 'This month by plugin', 'arnsmart-url-manager' ),
						static function ( $label ) use ( $arn_free_ai_products ) {
							if ( ARN_Free_AI::TEST_PRODUCT === $label ) {
								return __( 'Connection tests', 'arnsmart-url-manager' );
							}

							return $arn_free_ai_products[ $label ]['label'] ?? $label;
						},
					),
					'feature'  => array(
						__( 'This month by feature', 'arnsmart-url-manager' ),
						static function ( $label ) use ( $arn_free_ai_features ) {
							return $arn_free_ai_features[ $label ] ?? $label;
						},
					),
					'provider' => array(
						__( 'This month by model', 'arnsmart-url-manager' ),
						static function ( $label ) {
							return $label;
						},
					),
				);
				?>
				<?php foreach ( $arn_free_ai_sets as $arn_free_ai_group => $arn_free_ai_set ) : ?>
					<?php
					$arn_free_ai_rows = ARN_Free_AI_Usage::report(
						array(
							'from'  => $arn_free_ai_from,
							'to'    => $arn_free_ai_to,
							'group' => $arn_free_ai_group,
						)
					);
					?>
					<?php if ( $arn_free_ai_rows ) : ?>
						<details class="arn-free-ai__fold" data-arn-free-ai-usage-report>
							<summary><?php echo esc_html( $arn_free_ai_set[0] ); ?></summary>
							<?php $arn_free_ai_table( $arn_free_ai_rows, $arn_free_ai_set[1] ); ?>
						</details>
					<?php endif; ?>
				<?php endforeach; ?>

				<?php
				$arn_free_ai_months = ARN_Free_AI_Usage::report(
					array(
						'from'  => wp_date( 'Y-m-01', strtotime( '-11 months' ) ),
						'group' => 'month',
					)
				);
				?>
				<?php if ( count( $arn_free_ai_months ) > 1 ) : ?>
					<details class="arn-free-ai__fold" data-arn-free-ai-usage-report>
						<summary><?php esc_html_e( 'Last 12 months', 'arnsmart-url-manager' ); ?></summary>
						<?php
						$arn_free_ai_table(
							$arn_free_ai_months,
							static function ( $label ) {
								return $label;
							}
						);
						?>
					</details>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( '* Some requests in this row had no price, so the cost covers only part of them.', 'arnsmart-url-manager' ); ?></p>

				<h3><?php esc_html_e( 'Monthly limit', 'arnsmart-url-manager' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Optional. When either limit is reached, no new AI request is sent until next month; connection tests still work. Requests sent at the same moment can go slightly over. Leave empty for no limit.', 'arnsmart-url-manager' ); ?></p>
				<p class="arn-free-ai__limits">
					<label>
						<?php esc_html_e( 'Tokens per month', 'arnsmart-url-manager' ); ?>
						<input type="text" inputmode="numeric" class="small-text" name="arn_free_ai[limits][tokens]" value="<?php echo esc_attr( $arn_free_ai_settings['limits']['tokens'] ? (string) $arn_free_ai_settings['limits']['tokens'] : '' ); ?>" placeholder="500000">
					</label>
					<label>
						<?php esc_html_e( 'US dollars per month', 'arnsmart-url-manager' ); ?>
						<input type="text" inputmode="decimal" class="small-text" name="arn_free_ai[limits][usd]" value="<?php echo esc_attr( $arn_free_ai_settings['limits']['usd'] ? (string) $arn_free_ai_settings['limits']['usd'] : '' ); ?>" placeholder="5">
					</label>
				</p>
				<p class="arn-free-ai__actions" data-arn-free-ai-card="usage">
					<button type="button" class="button" data-arn-free-ai-action="clear_usage"><?php esc_html_e( 'Clear usage history', 'arnsmart-url-manager' ); ?></button>
					<span class="arn-free-ai__status" role="status" aria-live="polite" data-arn-free-ai-status></span>
				</p>
			</section>

			<section class="arn-free-ai__section">
				<h2><?php esc_html_e( 'Plugins', 'arnsmart-url-manager' ); ?></h2>
				<?php if ( $arn_free_ai_products ) : ?>
					<table class="widefat striped arn-free-ai__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Plugin', 'arnsmart-url-manager' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Version', 'arnsmart-url-manager' ); ?></th>
								<th scope="col"><?php esc_html_e( 'AI allowed', 'arnsmart-url-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $arn_free_ai_products as $arn_free_ai_product_id => $arn_free_ai_product ) : ?>
								<?php $arn_free_ai_allowed = $arn_free_ai_settings['products'][ $arn_free_ai_product_id ]['allowed'] ?? true; ?>
								<tr>
									<th scope="row"><?php echo esc_html( $arn_free_ai_product['label'] ); ?></th>
									<td><?php echo esc_html( $arn_free_ai_product['version'] ); ?></td>
									<td>
										<label>
											<input type="checkbox" name="arn_free_ai[products][<?php echo esc_attr( $arn_free_ai_product_id ); ?>]" value="1" <?php checked( (bool) $arn_free_ai_allowed ); ?>>
											<span class="screen-reader-text"><?php echo esc_html( $arn_free_ai_product['label'] ); ?></span>
										</label>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
				<p class="description">
					<?php
					/* translators: 1: module version, 2: plugin folder name. */
					echo esc_html( sprintf( __( 'ARN Free AI %1$s is running from the "%2$s" plugin. When several ARN Free plugins are installed, the newest copy runs.', 'arnsmart-url-manager' ), ARN_Free_AI::VERSION, $arn_free_ai_runner ) );
					?>
				</p>
			</section>

			<?php submit_button( __( 'Save settings', 'arnsmart-url-manager' ) ); ?>
		</form>

		<section class="arn-free-ai__section arn-free-ai__danger">
			<h2><?php esc_html_e( 'Delete all data', 'arnsmart-url-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="arn_free_ai_delete_all">
				<?php wp_nonce_field( 'arn_free_ai_delete_all' ); ?>
				<p>
					<label>
						<input type="checkbox" name="confirm" value="1" required>
						<?php esc_html_e( 'Delete every ARN Free AI setting, saved key and usage row on this site.', 'arnsmart-url-manager' ); ?>
					</label>
				</p>
				<p><button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete all ARN Free AI data', 'arnsmart-url-manager' ); ?></button></p>
			</form>
		</section>
	</div>
	<?php
};
