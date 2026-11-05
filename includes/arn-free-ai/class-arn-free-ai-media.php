<?php
/**
 * ARN Free AI image preparation.
 *
 * Callers pass only an attachment ID. The bytes come from the current site's
 * upload folder: a WordPress-made size first, at most 4 MiB, JPEG, PNG, WebP or GIF.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Media { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const MAX_BYTES = 4194304;

	/**
	 * Image bytes for one attachment.
	 *
	 * @param int $attachment_id Attachment ID on the current site.
	 * @return array|WP_Error mime and base64 data.
	 */
	public static function prepare( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		$post          = $attachment_id ? get_post( $attachment_id ) : null;
		$allowed       = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'arn_free_ai_image', __( 'The image could not be found in the media library.', 'arnsmart-url-manager' ) );
		}

		$mime = (string) get_post_mime_type( $attachment_id );
		if ( ! in_array( $mime, $allowed, true ) ) {
			return new WP_Error( 'arn_free_ai_image', __( 'Only JPEG, PNG, WebP and GIF images can be sent to the AI.', 'arnsmart-url-manager' ) );
		}

		$original = get_attached_file( $attachment_id );
		$uploads  = wp_get_upload_dir();
		$base     = realpath( (string) $uploads['basedir'] );
		$base     = $base ? trailingslashit( wp_normalize_path( $base ) ) : '';
		$meta     = wp_get_attachment_metadata( $attachment_id );
		$files    = array();

		if ( $original && is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
			foreach ( array( 'medium_large', 'large', 'medium' ) as $size ) {
				if ( ! empty( $meta['sizes'][ $size ]['file'] ) ) {
					$files[] = trailingslashit( dirname( $original ) ) . wp_basename( $meta['sizes'][ $size ]['file'] );
				}
			}
		}
		if ( $original ) {
			$files[] = $original;
		}

		foreach ( $files as $file ) {
			$real = realpath( $file );
			if ( ! $base || ! $real || 0 !== strpos( wp_normalize_path( $real ), $base ) || ! is_readable( $real ) ) {
				continue;
			}
			if ( filesize( $real ) > self::MAX_BYTES ) {
				continue;
			}

			$real_mime = (string) wp_get_image_mime( $real );
			if ( ! in_array( $real_mime, $allowed, true ) ) {
				continue;
			}

			$bytes = file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload file inside the upload folder.
			if ( false !== $bytes ) {
				return array(
					'mime' => $real_mime,
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Providers take images as base64 text.
					'data' => base64_encode( $bytes ),
				);
			}
		}

		return new WP_Error( 'arn_free_ai_image', __( 'No readable copy of this image up to 4 MB was found, so nothing was sent.', 'arnsmart-url-manager' ) );
	}
}
