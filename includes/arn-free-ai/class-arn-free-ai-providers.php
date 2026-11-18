<?php
/**
 * ARN Free AI providers: the list, the native wire formats and model discovery.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site administrator explicitly chooses a direct provider with their own API key; the WordPress AI Client path is offered beside it and covers fewer providers.

final class ARN_Free_AI_Providers { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	/**
	 * Every supported provider. "image": yes = its models read images, no = text only,
	 * model = only models the administrator confirms.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'openai'     => array(
				'label'   => 'OpenAI',
				'kind'    => 'openai',
				'url'     => 'https://api.openai.com/v1/chat/completions',
				'models'  => 'https://api.openai.com/v1/models',
				'key_url' => 'https://platform.openai.com/api-keys',
				'image'   => 'yes',
			),
			'anthropic'  => array(
				'label'   => 'Anthropic Claude',
				'kind'    => 'anthropic',
				'url'     => 'https://api.anthropic.com/v1/messages',
				'models'  => 'https://api.anthropic.com/v1/models?limit=100',
				'key_url' => 'https://console.anthropic.com/settings/keys',
				'image'   => 'yes',
			),
			'gemini'     => array(
				'label'   => 'Google Gemini',
				'kind'    => 'gemini',
				'url'     => 'https://generativelanguage.googleapis.com/v1beta/models/',
				'models'  => 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=200',
				'key_url' => 'https://aistudio.google.com/apikey',
				'image'   => 'yes',
			),
			'deepseek'   => array(
				'label'   => 'DeepSeek',
				'kind'    => 'openai',
				'url'     => 'https://api.deepseek.com/chat/completions',
				'models'  => 'https://api.deepseek.com/models',
				'key_url' => 'https://platform.deepseek.com/api_keys',
				'image'   => 'no',
			),
			'kimi'       => array(
				'label'   => 'Kimi (Moonshot AI)',
				'kind'    => 'openai',
				'url'     => 'https://api.moonshot.ai/v1/chat/completions',
				'models'  => 'https://api.moonshot.ai/v1/models',
				'key_url' => 'https://platform.moonshot.ai/console/api-keys',
				'image'   => 'model',
			),
			'xai'        => array(
				'label'   => 'xAI Grok',
				'kind'    => 'openai',
				'url'     => 'https://api.x.ai/v1/chat/completions',
				'models'  => 'https://api.x.ai/v1/models',
				'key_url' => 'https://console.x.ai/',
				'image'   => 'model',
			),
			'mistral'    => array(
				'label'   => 'Mistral',
				'kind'    => 'openai',
				'url'     => 'https://api.mistral.ai/v1/chat/completions',
				'models'  => 'https://api.mistral.ai/v1/models',
				'key_url' => 'https://console.mistral.ai/api-keys',
				'image'   => 'model',
			),
			'compatible' => array(
				'label'   => __( 'OpenAI-compatible / self-hosted', 'arnsmart-url-manager' ),
				'kind'    => 'openai',
				'url'     => '',
				'models'  => '',
				'key_url' => '',
				'image'   => 'model',
			),
		);
	}

	/**
	 * One provider's details, or null.
	 *
	 * @param string $provider Provider id.
	 * @return array|null
	 */
	public static function get( $provider ) {
		$all = self::all();

		return $all[ $provider ] ?? null;
	}

	/**
	 * Sends one generation request; busy answers are retried at most twice.
	 *
	 * @param array  $route    provider, model, endpoint.
	 * @param string $key      API key.
	 * @param array  $messages Normalized messages (image parts carry mime and data).
	 * @param array  $options  json, max_tokens, timeout, temperature, reasoning, retries.
	 * @return array|WP_Error
	 */
	public static function send( array $route, $key, array $messages, array $options ) {
		$info = self::get( $route['provider'] );
		if ( ! $info ) {
			return new WP_Error( 'arn_free_ai_setup', __( 'Choose an AI provider under Settings → ARN Free AI.', 'arnsmart-url-manager' ) );
		}

		$url = 'compatible' === $route['provider'] ? (string) $route['endpoint'] : $info['url'];
		if ( 'gemini' === $info['kind'] ) {
			$url .= rawurlencode( $route['model'] ) . ':generateContent';
		}

		$checked = self::check_url( $url );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		$request  = self::payload( $info['kind'], $route, $key, $messages, $options );
		$attempts = 0;
		$response = self::open(
			$url,
			static function () use ( $url, $request, $options, &$attempts ) {
				return self::post( $url, $request['headers'], $request['body'], $options, $attempts );
			}
		);

		return self::parse( $info['kind'], $route, $response, $attempts );
	}

	/**
	 * Model IDs the provider says the key can use (read only; nothing is saved or counted).
	 *
	 * @param string $provider Provider id.
	 * @param string $key      API key.
	 * @param string $endpoint Chat-completions address for the compatible provider.
	 * @return array|WP_Error
	 */
	public static function list_models( $provider, $key, $endpoint ) {
		$info = self::get( $provider );
		if ( ! $info ) {
			return new WP_Error( 'arn_free_ai_setup', __( 'Choose a provider first.', 'arnsmart-url-manager' ) );
		}

		// The compatible list address comes from the endpoint, so the site's trust is asked for the chat-completions
		// endpoint the administrator entered (typed in the form, or the saved one when the field is empty).
		if ( 'compatible' === $provider ) {
			if ( false === strpos( (string) $endpoint, '/chat/completions' ) ) {
				return new WP_Error( 'arn_free_ai_endpoint', __( 'Enter the full chat-completions address first (it ends with /chat/completions).', 'arnsmart-url-manager' ) );
			}
			$url   = str_replace( '/chat/completions', '/models', (string) $endpoint );
			$trust = (string) $endpoint;
		} else {
			$url   = $info['models'];
			$trust = $url;
		}

		$checked = self::check_url( $url, $trust );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		if ( 'anthropic' === $info['kind'] ) {
			$headers = array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
			);
		} elseif ( 'gemini' === $info['kind'] ) {
			$headers = array( 'x-goog-api-key' => $key );
		} else {
			$headers = array( 'Authorization' => 'Bearer ' . $key );
		}

		$response = self::open(
			$url,
			static function () use ( $url, $headers ) {
				return wp_safe_remote_get(
					$url,
					array(
						'timeout'             => 20,
						'redirection'         => 0,
						'limit_response_size' => 2 * 1024 * 1024,
						'headers'             => $headers,
					)
				);
			},
			$trust
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'arn_free_ai_unreachable', __( 'The AI provider could not be reached.', 'arnsmart-url-manager' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $body ) ) {
			return new WP_Error( 'arn_free_ai_provider', self::refusal_message( $status, $body ) );
		}

		$ids = array();
		if ( 'gemini' === $info['kind'] ) {
			foreach ( (array) ( $body['models'] ?? array() ) as $row ) {
				$methods = (array) ( $row['supportedGenerationMethods'] ?? array() );
				if ( empty( $row['name'] ) || ( $methods && ! in_array( 'generateContent', $methods, true ) ) ) {
					continue;
				}
				$ids[] = preg_replace( '#^models/#', '', (string) $row['name'] );
			}
		} else {
			foreach ( (array) ( $body['data'] ?? array() ) as $row ) {
				if ( ! empty( $row['id'] ) ) {
					$ids[] = (string) $row['id'];
				}
			}
		}

		$ids = array_filter(
			array_unique( $ids ),
			static function ( $id ) {
				return ! preg_match( '/embed|whisper|tts|dall-e|moderation|transcribe|audio|realtime|imagen|veo|sora|davinci|babbage|rerank|ocr/i', $id );
			}
		);
		sort( $ids );

		if ( ! $ids ) {
			return new WP_Error( 'arn_free_ai_provider', __( 'The provider returned no chat models for this key.', 'arnsmart-url-manager' ) );
		}

		return array_slice( array_values( $ids ), 0, 200 );
	}

	/**
	 * A provider address must be public HTTPS. An address the site trusts through the
	 * arn_free_ai_allow_insecure_endpoint filter (a self-hosted model on this server or the
	 * local network) may also use HTTP, a local address and another port. Load models asks
	 * the filter for the chat-completions endpoint the administrator entered (in the form or
	 * saved), not for the /models address it derives. WordPress itself refuses an IPv6 literal
	 * host ([::1], [fd00::1]) before any filter, so a local model is reached by localhost or IPv4.
	 *
	 * @param string $url   Address.
	 * @param string $trust Address the filter is asked about; empty means $url.
	 * @return true|WP_Error
	 */
	public static function check_url( $url, $trust = '' ) {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$valid  = '' !== (string) $url && ( 'https' === $scheme || self::trusted( '' !== (string) $trust ? $trust : $url ) ) && self::open(
			$url,
			static function () use ( $url ) {
				return wp_http_validate_url( $url );
			},
			$trust
		);

		if ( ! $valid ) {
			return new WP_Error( 'arn_free_ai_endpoint', __( 'The provider address must be a public HTTPS address.', 'arnsmart-url-manager' ) );
		}

		return true;
	}

	/**
	 * Whether the site trusts this provider address as its own (insecure or local) endpoint.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function trusted( $url ) {
		return (bool) apply_filters( 'arn_free_ai_allow_insecure_endpoint', false, $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared ARN Free AI library: the filter is the same for every ARN Free plugin that bundles it.
	}

	/**
	 * Runs a check or a request for the address. For a trusted address WordPress' local
	 * host and port checks are opened for that address alone, during this call only (1.0.6).
	 *
	 * @param string   $url   Address.
	 * @param callable $run   The check or request.
	 * @param string   $trust Address the filter is asked about; empty means $url.
	 * @return mixed What $run returns.
	 */
	private static function open( $url, callable $run, $trust = '' ) {
		if ( ! self::trusted( '' !== (string) $trust ? $trust : $url ) ) {
			return $run();
		}

		$same = static function ( $requested ) use ( $url ) {
			return strtolower( (string) $requested ) === strtolower( (string) $url );
		};
		$host = static function ( $external, $host, $requested ) use ( $same ) {
			return $same( $requested ) ? true : $external;
		};
		$port = static function ( $ports, $host, $requested ) use ( $same, $url ) {
			if ( $same( $requested ) && is_array( $ports ) ) {
				$ports[] = (int) wp_parse_url( $url, PHP_URL_PORT );
			}

			return $ports;
		};

		add_filter( 'http_request_host_is_external', $host, 10, 3 );
		add_filter( 'http_allowed_safe_ports', $port, 10, 3 );
		try {
			return $run();
		} finally {
			remove_filter( 'http_request_host_is_external', $host, 10 );
			remove_filter( 'http_allowed_safe_ports', $port, 10 );
		}
	}

	/**
	 * Headers and body in the provider's own format.
	 *
	 * @param string $kind     openai, anthropic or gemini.
	 * @param array  $route    provider, model, endpoint.
	 * @param string $key      API key.
	 * @param array  $messages Normalized messages.
	 * @param array  $options  Request options.
	 * @return array
	 */
	private static function payload( $kind, array $route, $key, array $messages, array $options ) {
		$limit   = min( 16384, max( 8, (int) ( $options['max_tokens'] ?? 2048 ) ) );
		$system  = array();
		$history = array();

		foreach ( $messages as $message ) {
			if ( 'system' === $message['role'] ) {
				$system[] = $message['content'];
				continue;
			}

			$parts   = is_string( $message['content'] ) ? array( array( 'type' => 'text', 'text' => $message['content'] ) ) : $message['content'];
			$encoded = array();
			foreach ( $parts as $part ) {
				$encoded[] = self::encode_part( $kind, $part );
			}

			if ( 'gemini' === $kind ) {
				$history[] = array(
					'role'  => 'assistant' === $message['role'] ? 'model' : 'user',
					'parts' => $encoded,
				);
			} else {
				$history[] = array(
					'role'    => $message['role'],
					'content' => is_string( $message['content'] ) && 'anthropic' !== $kind ? $message['content'] : $encoded,
				);
			}
		}

		if ( 'gemini' === $kind ) {
			$headers = array(
				'x-goog-api-key' => $key,
				'Content-Type'   => 'application/json',
			);
			$body    = array(
				'contents'         => $history,
				'generationConfig' => array( 'maxOutputTokens' => $limit ),
			);
			if ( $system ) {
				$body['systemInstruction'] = array( 'parts' => array( array( 'text' => implode( "\n\n", $system ) ) ) );
			}
			if ( ! empty( $options['json'] ) ) {
				$body['generationConfig']['responseMimeType'] = 'application/json';
			}
			if ( isset( $options['temperature'] ) ) {
				$body['generationConfig']['temperature'] = (float) $options['temperature'];
			}
		} elseif ( 'anthropic' === $kind ) {
			$headers = array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
				'Content-Type'      => 'application/json',
			);
			$body    = array(
				'model'      => $route['model'],
				'messages'   => $history,
				'max_tokens' => $limit,
			);
			if ( ! empty( $options['json'] ) ) {
				$system[] = 'Return valid JSON only.';
			}
			if ( $system ) {
				$body['system'] = implode( "\n\n", $system );
			}
			if ( isset( $options['temperature'] ) ) {
				$body['temperature'] = (float) $options['temperature'];
			}
		} else {
			$headers = array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
			);
			if ( $system ) {
				array_unshift(
					$history,
					array(
						'role'    => 'system',
						'content' => implode( "\n\n", $system ),
					)
				);
			}
			$body = array(
				'model'    => $route['model'],
				'messages' => $history,
			);
			// OpenAI's current models take max_completion_tokens; the other compatible services take max_tokens.
			$body[ 'openai' === $route['provider'] ? 'max_completion_tokens' : 'max_tokens' ] = $limit;
			if ( ! empty( $options['json'] ) ) {
				$body['response_format'] = array( 'type' => 'json_object' );
			}
			if ( isset( $options['temperature'] ) && self::takes_temperature( $route['provider'], $route['model'] ) ) {
				$body['temperature'] = (float) $options['temperature'];
			}
			if ( 'off' === ( $options['reasoning'] ?? '' ) && self::can_disable_thinking( $route['provider'], $route['model'] ) ) {
				$body['thinking'] = array( 'type' => 'disabled' );
			}
		}

		return array(
			'headers' => $headers,
			'body'    => $body,
		);
	}

	/**
	 * Whether the request may carry the product's temperature (1.0.6). OpenAI's reasoning models (the o series and
	 * the GPT-5 family) refuse any temperature but their default with HTTP 400, so they get none; the model's
	 * default works for every task.
	 *
	 * @param string $provider Provider id.
	 * @param string $model    Model id.
	 * @return bool
	 */
	private static function takes_temperature( $provider, $model ) {
		return 'openai' !== $provider || ! preg_match( '/^(?:o[0-9]|gpt-5)/i', (string) $model );
	}

	/**
	 * Whether the model takes "thinking": {"type": "disabled"}. DeepSeek: every current model.
	 * Kimi: not the models that always think; kimi-k2.7-code answers "disabled" with an error, and
	 * kimi-k2-thinking and the kimi-k3 family take no thinking field (platform.kimi.ai, Thinking Models).
	 *
	 * @param string $provider Provider id.
	 * @param string $model    Model id.
	 * @return bool
	 */
	private static function can_disable_thinking( $provider, $model ) {
		if ( 'deepseek' === $provider ) {
			return true;
		}
		if ( 'kimi' !== $provider ) {
			return false;
		}

		foreach ( array( 'kimi-k2-thinking', 'kimi-k2.7-code', 'kimi-k3' ) as $always_thinking ) {
			if ( 0 === strpos( strtolower( (string) $model ), $always_thinking ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * One text or image part in the provider's format.
	 *
	 * @param string $kind Provider kind.
	 * @param array  $part Normalized part.
	 * @return array
	 */
	private static function encode_part( $kind, array $part ) {
		if ( 'text' === $part['type'] ) {
			return 'gemini' === $kind ? array( 'text' => $part['text'] ) : array( 'type' => 'text', 'text' => $part['text'] );
		}

		if ( 'gemini' === $kind ) {
			return array(
				'inlineData' => array(
					'mimeType' => $part['mime'],
					'data'     => $part['data'],
				),
			);
		}

		if ( 'anthropic' === $kind ) {
			return array(
				'type'   => 'image',
				'source' => array(
					'type'       => 'base64',
					'media_type' => $part['mime'],
					'data'       => $part['data'],
				),
			);
		}

		return array(
			'type'      => 'image_url',
			'image_url' => array( 'url' => 'data:' . $part['mime'] . ';base64,' . $part['data'] ),
		);
	}

	/**
	 * Posts the request. A busy answer (429, 500, 502, 503, 504) is usually over within
	 * seconds, so it is tried up to two more times; timeouts are not repeated.
	 *
	 * @param string $url     Address.
	 * @param array  $headers Headers.
	 * @param array  $body    Body.
	 * @param array  $options Request options.
	 * @return array|WP_Error
	 */
	private static function post( $url, array $headers, array $body, array $options, &$attempts = 0 ) {
		$args = array(
			'timeout'             => min( 120, max( 5, (int) ( $options['timeout'] ?? 45 ) ) ),
			'redirection'         => 0,
			'limit_response_size' => 4 * 1024 * 1024,
			'headers'             => $headers,
			'body'                => wp_json_encode( $body ),
		);

		// A plugin with its own time budget (a job lock, a request limit) can ask for fewer retries.
		$retries = min( 2, max( 0, (int) ( $options['retries'] ?? 2 ) ) );
		$delays  = array_slice( array_values( (array) apply_filters( 'arn_free_ai_retry_delays', array( 2, 5 ) ) ), 0, $retries ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared ARN Free AI library: the filter is the same for every ARN Free plugin that bundles it.

		$response = wp_safe_remote_post( $url, $args );
		$attempts = 1;
		foreach ( $delays as $wait ) {
			if ( is_wp_error( $response ) || ! in_array( (int) wp_remote_retrieve_response_code( $response ), array( 429, 500, 502, 503, 504 ), true ) ) {
				break;
			}
			$retry_after = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			$wait        = $retry_after > 0 ? min( 10, $retry_after ) : (int) $wait;
			if ( $wait > 0 ) {
				sleep( $wait );
			}
			$response = wp_safe_remote_post( $url, $args );
			++$attempts;
		}

		return $response;
	}

	/**
	 * Reads text, token counts and the finish reason from the answer.
	 *
	 * @param string         $kind     Provider kind.
	 * @param array          $route    provider, model, endpoint.
	 * @param array|WP_Error $response HTTP answer.
	 * @param int            $attempts How many times the request was sent (1.0.6: the 429 and 5xx messages say it).
	 * @return array|WP_Error
	 */
	private static function parse( $kind, array $route, $response, $attempts = 1 ) {
		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			if ( false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'cURL error 28' ) ) {
				return new WP_Error( 'arn_free_ai_timeout', __( 'The AI provider did not answer in time. Try again, or choose a faster model.', 'arnsmart-url-manager' ) );
			}

			return new WP_Error( 'arn_free_ai_unreachable', __( 'The AI provider could not be reached.', 'arnsmart-url-manager' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $data ) ? $data : array();

		if ( 'gemini' === $kind ) {
			$meta    = (array) ( $data['usageMetadata'] ?? array() );
			$input   = $meta['promptTokenCount'] ?? null;
			$output  = isset( $meta['candidatesTokenCount'] ) ? (int) $meta['candidatesTokenCount'] + (int) ( $meta['thoughtsTokenCount'] ?? 0 ) : null;
			$content = '';
			foreach ( (array) ( $data['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
				if ( empty( $part['thought'] ) && is_string( $part['text'] ?? null ) ) {
					$content .= $part['text'];
				}
			}
			$finish = self::finish( 'gemini', (string) ( $data['candidates'][0]['finishReason'] ?? '' ) );
		} elseif ( 'anthropic' === $kind ) {
			$usage   = (array) ( $data['usage'] ?? array() );
			$input   = isset( $usage['input_tokens'] ) ? (int) $usage['input_tokens'] + (int) ( $usage['cache_read_input_tokens'] ?? 0 ) + (int) ( $usage['cache_creation_input_tokens'] ?? 0 ) : null;
			$output  = $usage['output_tokens'] ?? null;
			$content = '';
			foreach ( (array) ( $data['content'] ?? array() ) as $part ) {
				if ( 'text' === ( $part['type'] ?? '' ) ) {
					$content .= (string) ( $part['text'] ?? '' );
				}
			}
			$finish = self::finish( 'anthropic', (string) ( $data['stop_reason'] ?? '' ) );
		} else {
			$usage   = (array) ( $data['usage'] ?? array() );
			$input   = $usage['prompt_tokens'] ?? null;
			$output  = $usage['completion_tokens'] ?? null;
			$content = $data['choices'][0]['message']['content'] ?? '';
			if ( is_array( $content ) ) {
				// Some compatible providers (Mistral's reasoning models) send a list of chunks: keep the text
				// chunks and skip the thinking ones, as for Gemini and Anthropic above (1.0.6).
				$parts   = $content;
				$content = '';
				foreach ( $parts as $part ) {
					if ( 'text' === ( $part['type'] ?? '' ) && is_string( $part['text'] ?? null ) ) {
						$content .= $part['text'];
					}
				}
			}
			$finish  = empty( $data['choices'][0]['message']['refusal'] ) ? self::finish( 'openai', (string) ( $data['choices'][0]['finish_reason'] ?? '' ) ) : 'refusal';
		}

		$result = array(
			'input_tokens'  => is_numeric( $input ) ? max( 0, (int) $input ) : null,
			'output_tokens' => is_numeric( $output ) ? max( 0, (int) $output ) : null,
			'provider'      => $route['provider'],
			'model'         => $route['model'],
		);

		$attempts = max( 1, (int) $attempts );
		if ( 429 === $status ) {
			/* translators: %d: how many times the request was sent. */
			return new WP_Error( 'arn_free_ai_rate_limit', sprintf( _n( 'The AI provider refused the request because of a rate limit or quota (HTTP 429). It was tried %d time. Wait a minute, check the plan or quota in your provider account, or choose another model.', 'The AI provider refused the request because of a rate limit or quota (HTTP 429). It was tried %d times. Wait a minute, check the plan or quota in your provider account, or choose another model.', $attempts, 'arnsmart-url-manager' ), $attempts ), $result );
		}
		if ( in_array( $status, array( 500, 502, 503, 504 ), true ) ) {
			/* translators: 1: HTTP status code, 2: how many times the request was sent. */
			return new WP_Error( 'arn_free_ai_busy', sprintf( _n( 'The AI provider is busy right now (HTTP %1$d). It was tried %2$d time. Try again in a few minutes, or choose another model.', 'The AI provider is busy right now (HTTP %1$d). It was tried %2$d times. Try again in a few minutes, or choose another model.', $attempts, 'arnsmart-url-manager' ), $status, $attempts ), $result );
		}
		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error( 'arn_free_ai_provider', self::refusal_message( $status, $data ), $result );
		}

		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			if ( 'length' === $finish ) {
				$message = __( 'The model used up its output budget before returning text. Choose a model without long reasoning, or try again.', 'arnsmart-url-manager' );
			} elseif ( 'refusal' === $finish ) {
				$message = __( 'The model refused to answer this request.', 'arnsmart-url-manager' );
			} else {
				$message = __( 'The model returned no usable text. Check that this is a chat model your account can use.', 'arnsmart-url-manager' );
			}

			return new WP_Error( 'arn_free_ai_response', $message, $result );
		}

		$result['content']       = $content;
		$result['finish_reason'] = $finish;

		return $result;
	}

	/**
	 * Normalizes the provider's finish reason to stop, length, refusal or other.
	 *
	 * @param string $kind   Provider kind.
	 * @param string $reason Provider value.
	 * @return string
	 */
	private static function finish( $kind, $reason ) {
		$map = array(
			'openai'    => array(
				'stop'           => 'stop',
				'length'         => 'length',
				'content_filter' => 'refusal',
			),
			'anthropic' => array(
				'end_turn'      => 'stop',
				'stop_sequence' => 'stop',
				'max_tokens'    => 'length',
				'refusal'       => 'refusal',
			),
			'gemini'    => array(
				'STOP'               => 'stop',
				'MAX_TOKENS'         => 'length',
				'SAFETY'             => 'refusal',
				'RECITATION'         => 'refusal',
				'BLOCKLIST'          => 'refusal',
				'PROHIBITED_CONTENT' => 'refusal',
			),
		);

		return $map[ $kind ][ $reason ] ?? 'other';
	}

	/**
	 * Short, tag-free explanation of a refused request.
	 *
	 * @param int        $status HTTP status.
	 * @param array|null $body   Decoded answer.
	 * @return string
	 */
	private static function refusal_message( $status, $body ) {
		$detail = '';
		if ( is_array( $body ) ) {
			if ( isset( $body['error']['message'] ) && is_string( $body['error']['message'] ) ) {
				$detail = $body['error']['message'];
			} elseif ( isset( $body['message'] ) && is_string( $body['message'] ) ) {
				$detail = $body['message'];
			}
		}
		$detail = wp_strip_all_tags( $detail );
		$detail = function_exists( 'mb_substr' ) ? mb_substr( $detail, 0, 300, 'UTF-8' ) : substr( $detail, 0, 300 );

		/* translators: 1: HTTP status code, 2: message from the provider. */
		$message = sprintf( __( 'The AI provider rejected the request (HTTP %1$d). Check the key, the model and your account. %2$s', 'arnsmart-url-manager' ), (int) $status, $detail );

		return trim( $message );
	}
}
