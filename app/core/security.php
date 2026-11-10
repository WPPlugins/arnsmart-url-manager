<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Linkix_Security {
    public static function current_user_can_manage() {
        return current_user_can( 'manage_options' );
    }

    public static function normalize_size( $size, $default = 240 ) {
        $size = (int) $size;
        if ( $size <= 0 ) {
            $size = (int) $default;
        }
        return max( 120, min( 1200, $size ) );
    }

    public static function allowed_format( $format, array $allowed = array( 'png' ) ) {
        $format = sanitize_key( (string) $format );
        return in_array( $format, $allowed, true ) ? $format : $allowed[0];
    }

    public static function allowed_action( $action, array $allowed, $default ) {
        $action = sanitize_key( (string) $action );
        return in_array( $action, $allowed, true ) ? $action : $default;
    }

    public static function safe_request_uri( $value = null ) {
        $value = null === $value ? self::server_value( 'REQUEST_URI' ) : $value;
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = preg_replace( '/[[:cntrl:]]/', '', wp_strip_all_tags( $value ) );
        return substr( (string) $value, 0, 2000 );
    }

    /** Normalize a redirect path, leaving encoded path separators encoded. */
    public static function redirect_path( string $path ): string {
        $path = self::safe_request_uri( $path );
        $path = preg_replace_callback(
            '/%[0-9a-f]{2}/i',
            static function ( $match ) {
                $byte = rawurldecode( $match[0] );
                return ord( $byte ) >= 128 || preg_match( '/^[a-z0-9._~ -]$/iD', $byte ) ? $byte : strtolower( $match[0] );
            },
            $path
        );
        $path = preg_replace( '#/+#', '/', trim( (string) $path, '/' ) );
        return strtolower( wp_check_invalid_utf8( (string) $path ) );
    }

    public static function safe_referrer( $value = null ) {
        $value = null === $value ? self::server_value( 'HTTP_REFERER' ) : $value;
        $value = esc_url_raw( (string) $value, array( 'http', 'https' ) );
        return is_string( $value ) ? substr( $value, 0, 2000 ) : '';
    }

    public static function safe_user_agent( $value = null ) {
        $value = null === $value ? self::server_value( 'HTTP_USER_AGENT' ) : $value;
        $value = sanitize_text_field( (string) $value );
        return substr( $value, 0, 512 );
    }

    public static function server_value( string $key, $default = '' ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Presence check only.
        if ( ! isset( $_SERVER[ $key ] ) ) {
            return $default;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately below.
        $value = wp_unslash( (string) $_SERVER[ $key ] );

        if ( 'REQUEST_URI' === $key ) {
            $value = wp_strip_all_tags( $value );
            return '/' . ltrim( (string) preg_replace( '#^/+#', '/', $value ), '/' );
        }

        if ( 'HTTP_HOST' === $key ) {
            $value = strtolower( sanitize_text_field( $value ) );
            $value = preg_replace( '/[^a-z0-9\-\.:\[\]]/i', '', (string) $value );
            return is_string( $value ) ? $value : $default;
        }

        return sanitize_text_field( $value );
    }

    public static function sanitize_text_deep( $value ) {
        if ( is_array( $value ) ) {
            return array_map( array( __CLASS__, 'sanitize_text_deep' ), $value );
        }

        return is_scalar( $value ) || null === $value
            ? sanitize_text_field( wp_unslash( (string) $value ) )
            : '';
    }

    public static function post_array(): array {
        // Read helper only; write handlers must verify nonce before processing.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $data = isset( $_POST ) && is_array( $_POST ) ? $_POST : array();
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        return self::sanitize_text_deep( $data );
    }

    public static function get_array(): array {
        // Read helper only; calling context handles nonce checks where needed.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $data = isset( $_GET ) && is_array( $_GET ) ? $_GET : array();
        // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        return self::sanitize_text_deep( $data );
    }

    public static function safe_text_blob( $value, $limit = 4000 ) {
        $value = sanitize_textarea_field( wp_unslash( (string) $value ) );
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $limit );
        }
        return substr( $value, 0, $limit );
    }

    public static function validate_redirect_url( $url ) {
        $validated = wp_http_validate_url( (string) $url );
        if ( ! $validated ) {
            return '';
        }
        $scheme = strtolower( (string) wp_parse_url( $validated, PHP_URL_SCHEME ) );
        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
            return '';
        }
        return $validated;
    }

    public static function send_download_headers( $content_type, $filename, $length = null ) {
        while ( ob_get_level() > 0 ) {
            @ob_end_clean();
        }
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'X-Frame-Options: SAMEORIGIN' );
        header( 'Referrer-Policy: no-referrer' );
        header( 'Content-Type: ' . $content_type );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( (string) $filename ) . '"' );
        if ( null !== $length ) {
            header( 'Content-Length: ' . (string) max( 0, (int) $length ) );
        }
    }

    public static function safe_get( string $key, $default = null ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read helper only; callers perform context-specific validation.
        return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : $default;
    }

    public static function safe_post( string $key, $default = null ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read helper only; write handlers must verify nonce before processing.
        return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : $default;
    }

    public static function safe_request( string $key, $default = null ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read helper only; callers validate as needed.
        return isset( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST[ $key ] ) ) : $default;
    }

    public static function output_download( string $content_type, string $filename, string $body ): void {
        self::send_download_headers( $content_type, $filename, strlen( $body ) );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary download stream (PNG/ZIP). Escaping would corrupt binary data.
        echo $body;
        exit;
    }

    public static function output_png_download( string $filename, string $png ): void {
        self::output_download( 'image/png', $filename, $png );
    }

    public static function stream_local_file( string $path, string $content_type, string $filename ): void {
        if ( '' === $path || ! file_exists( $path ) || ! is_readable( $path ) ) {
            wp_die( esc_html__( 'Requested file is not available.', 'arnsmart-url-manager' ) );
        }

        self::output_file_download( $content_type, $filename, $path );
    }

    public static function wp_filesystem() {
        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        WP_Filesystem();
        return $wp_filesystem;
    }

    public static function delete_file( string $file ): bool {
        if ( '' === $file ) {
            return false;
        }

        if ( function_exists( 'wp_delete_file' ) ) {
            wp_delete_file( $file );
            return ! file_exists( $file );
        }

        return false;
    }

    public static function move_file( string $source, string $destination, bool $overwrite = true ): bool {
        $filesystem = self::wp_filesystem();
        if ( ! $filesystem || ! is_object( $filesystem ) ) {
            return false;
        }

        return (bool) $filesystem->move( $source, $destination, $overwrite );
    }

    public static function chmod_file( string $file, int $mode = 0644 ): bool {
        $filesystem = self::wp_filesystem();
        if ( ! $filesystem || ! is_object( $filesystem ) ) {
            return false;
        }

        return (bool) $filesystem->chmod( $file, $mode, false );
    }

    public static function get_file_contents( string $file ) {
        $filesystem = self::wp_filesystem();
        if ( ! $filesystem || ! is_object( $filesystem ) ) {
            return false;
        }

        return $filesystem->get_contents( $file );
    }

    public static function put_file_contents( string $file, string $contents ): bool {
        $filesystem = self::wp_filesystem();
        if ( ! $filesystem || ! is_object( $filesystem ) ) {
            return false;
        }

        return (bool) $filesystem->put_contents( $file, $contents, FS_CHMOD_FILE );
    }

    public static function remove_dir( string $dir ): bool {
        $filesystem = self::wp_filesystem();
        if ( ! $filesystem || ! is_object( $filesystem ) ) {
            return false;
        }

        return (bool) $filesystem->rmdir( $dir, true );
    }

    public static function output_file_download( string $content_type, string $filename, string $path ): void {
        $contents = self::get_file_contents( $path );
        if ( false === $contents ) {
            wp_die( esc_html__( 'Download file could not be read.', 'arnsmart-url-manager' ) );
        }

        self::send_download_headers( $content_type, $filename, strlen( (string) $contents ) );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file download stream read from server filesystem. Escaping would corrupt binary data.
        echo $contents;
        exit;
    }
}
