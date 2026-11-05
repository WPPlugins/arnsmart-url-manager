<?php
/**
 * ARN Free AI key storage: AES-256-GCM with a key derived from the site's auth salt.
 *
 * Saved keys never leave the server: no plaintext fallback, no key in HTML,
 * JavaScript, AJAX answers, usage rows or error messages.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Vault { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const PREFIX = 'afa1:';
	const AAD    = 'arn-free-ai-v1';

	/**
	 * Whether this server can encrypt keys.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'openssl_encrypt' )
			&& function_exists( 'openssl_decrypt' )
			&& in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true );
	}

	/**
	 * Encrypts an API key for storage.
	 *
	 * @param string $plain API key.
	 * @return string|WP_Error
	 */
	public static function encrypt( $plain ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain ) {
			return '';
		}
		if ( ! self::available() ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing), so the key was not saved.', 'arnsmart-url-manager' ) );
		}

		try {
			$iv = random_bytes( 12 );
		} catch ( Exception $exception ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'A secure random value could not be created, so the key was not saved.', 'arnsmart-url-manager' ) );
		}

		$tag    = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, self::AAD, 16 );
		if ( false === $cipher || 16 !== strlen( $tag ) ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'The API key could not be encrypted, so it was not saved.', 'arnsmart-url-manager' ) );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext is stored as base64 text.
		return self::PREFIX . base64_encode( $iv . $tag . $cipher );
	}

	/**
	 * Decrypts a stored key; returns an empty string when it cannot be read.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, self::PREFIX ) || ! self::available() ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Stored ciphertext is base64 text.
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}

		$plain = openssl_decrypt(
			substr( $raw, 28 ),
			'aes-256-gcm',
			self::key(),
			OPENSSL_RAW_DATA,
			substr( $raw, 0, 12 ),
			substr( $raw, 12, 16 ),
			self::AAD
		);

		return false === $plain ? '' : (string) $plain;
	}

	/**
	 * The wp-config constant that may hold a provider's key.
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function constant_name( $provider ) {
		return 'ARN_FREE_AI_' . strtoupper( sanitize_key( $provider ) ) . '_KEY';
	}

	/**
	 * The key to use for a provider: the wp-config constant first, then the saved key.
	 *
	 * @param string $provider Provider id.
	 * @param array  $settings ARN Free AI settings.
	 * @return string
	 */
	public static function provider_key( $provider, array $settings ) {
		$constant = self::constant_name( $provider );
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) );
		}

		return self::decrypt( $settings['providers'][ $provider ]['secret'] ?? '' );
	}

	/**
	 * Where a provider's key comes from: constant, saved, unreadable or none.
	 *
	 * @param string $provider Provider id.
	 * @param array  $settings ARN Free AI settings.
	 * @return string
	 */
	public static function key_source( $provider, array $settings ) {
		if ( defined( self::constant_name( $provider ) ) ) {
			return 'constant';
		}

		$stored = (string) ( $settings['providers'][ $provider ]['secret'] ?? '' );
		if ( '' === $stored ) {
			return 'none';
		}

		return '' === self::decrypt( $stored ) ? 'unreadable' : 'saved';
	}

	/**
	 * Encryption key for this site.
	 *
	 * @return string
	 */
	private static function key() {
		return hash_hmac( 'sha256', self::AAD . '|' . get_current_blog_id(), wp_salt( 'auth' ), true );
	}
}
