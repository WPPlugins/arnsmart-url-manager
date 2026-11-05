<?php
/**
 * ARN Free AI through the WordPress AI Client (WordPress 7.0+, Settings → Connectors).
 *
 * Keys stay in WordPress Connectors; this module never reads or copies them.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_WordPress { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	/**
	 * Whether the WordPress AI Client exists on this site.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_ai_client_prompt' );
	}

	/**
	 * Sends one request through WordPress AI.
	 *
	 * @param array $messages Normalized messages.
	 * @param array $options  json, max_tokens, temperature.
	 * @return array|WP_Error
	 */
	public static function send( array $messages, array $options ) {
		if ( ! self::available() ) {
			return new WP_Error( 'arn_free_ai_wordpress', __( 'WordPress AI needs WordPress 7.0 or later. Update WordPress, or choose a direct provider under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		$system  = array();
		$history = array();
		$prompt  = '';
		foreach ( $messages as $message ) {
			if ( 'system' === $message['role'] ) {
				$system[] = $message['content'];
				$prompt  .= $message['content'] . "\n";
				continue;
			}

			$content = is_string( $message['content'] ) ? array( array( 'type' => 'text', 'text' => $message['content'] ) ) : $message['content'];
			$parts   = array();
			foreach ( $content as $part ) {
				if ( 'text' === $part['type'] ) {
					$parts[] = array(
						'channel' => 'content',
						'type'    => 'text',
						'text'    => $part['text'],
					);
					$prompt .= $part['text'] . "\n";
				} else {
					$parts[] = array(
						'channel' => 'content',
						'type'    => 'file',
						'file'    => array(
							'fileType'   => 'inline',
							'mimeType'   => $part['mime'],
							'base64Data' => $part['data'],
						),
					);
				}
			}
			$history[] = array(
				'role'  => 'assistant' === $message['role'] ? 'model' : 'user',
				'parts' => $parts,
			);
		}

		try {
			$builder = wp_ai_client_prompt( $history );
			if ( is_wp_error( $builder ) ) {
				return new WP_Error( 'arn_free_ai_wordpress', $builder->get_error_message() );
			}
			if ( $system ) {
				$builder = $builder->using_system_instruction( implode( "\n\n", $system ) );
			}
			$builder = $builder->using_max_tokens( min( 16384, max( 8, (int) ( $options['max_tokens'] ?? 2048 ) ) ) );
			if ( isset( $options['temperature'] ) && method_exists( $builder, 'using_temperature' ) ) {
				$builder = $builder->using_temperature( (float) $options['temperature'] );
			}
			if ( ! empty( $options['json'] ) ) {
				$builder = $builder->as_json_response();
			}
			if ( ! $builder->is_supported_for_text_generation() ) {
				return new WP_Error( 'arn_free_ai_wordpress', __( 'WordPress AI has no connected provider that can answer this request. Connect one under Settings → Connectors, or choose a direct provider.', 'arnsmart-url-manager' ) );
			}

			$result = $builder->generate_text_result();
			if ( is_wp_error( $result ) ) {
				return new WP_Error( 'arn_free_ai_wordpress', $result->get_error_message() );
			}

			$content = (string) $result->toText();
			$usage   = self::usage( $result );
			$data    = array(
				'content'       => $content,
				'input_tokens'  => $usage ? $usage[0] : ARN_Free_AI_Usage::estimate( $prompt ),
				'output_tokens' => $usage ? $usage[1] : ARN_Free_AI_Usage::estimate( $content ),
				'estimated'     => ! $usage,
				'finish_reason' => 'stop',
				'provider'      => self::meta_id( $result, 'getProviderMetadata', 'wordpress' ),
				'model'         => self::meta_id( $result, 'getModelMetadata', '' ),
			);
		} catch ( Throwable $exception ) {
			return new WP_Error( 'arn_free_ai_wordpress', __( 'WordPress AI could not complete the request.', 'arnsmart-url-manager' ) );
		}

		if ( '' === trim( $data['content'] ) ) {
			return new WP_Error( 'arn_free_ai_response', __( 'WordPress AI returned no text.', 'arnsmart-url-manager' ), $data );
		}

		return $data;
	}

	/**
	 * Token counts reported by WordPress AI, or null when it reports none.
	 *
	 * @param object $result Generation result.
	 * @return array|null Input and output tokens.
	 */
	private static function usage( $result ) {
		if ( ! method_exists( $result, 'getTokenUsage' ) ) {
			return null;
		}

		$usage = $result->getTokenUsage();
		if ( ! is_object( $usage ) || ! method_exists( $usage, 'getPromptTokens' ) || ! method_exists( $usage, 'getCompletionTokens' ) ) {
			return null;
		}

		$input  = $usage->getPromptTokens();
		$output = $usage->getCompletionTokens();
		if ( ! is_numeric( $input ) || ! is_numeric( $output ) ) {
			return null;
		}

		return array( max( 0, (int) $input ), max( 0, (int) $output ) );
	}

	/**
	 * Provider or model id from the result metadata.
	 *
	 * @param object $result   Generation result.
	 * @param string $method   Metadata getter.
	 * @param string $fallback Value when the metadata is missing.
	 * @return string
	 */
	private static function meta_id( $result, $method, $fallback ) {
		if ( ! method_exists( $result, $method ) ) {
			return $fallback;
		}

		$meta = $result->$method();
		if ( ! is_object( $meta ) || ! method_exists( $meta, 'getId' ) ) {
			return $fallback;
		}

		return sanitize_text_field( (string) $meta->getId() );
	}
}
