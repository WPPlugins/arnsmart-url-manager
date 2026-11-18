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

    /** Only the exact value of an action button runs it; anything else (other case, extra characters, a list) gets the default. */
    public static function allowed_action( $action, array $allowed, $default ) {
        return is_string( $action ) && in_array( $action, $allowed, true ) ? $action : $default;
    }

    public static function safe_request_uri( $value = null ) {
        $value = null === $value ? self::server_value( 'REQUEST_URI' ) : $value;
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = preg_replace( '/[[:cntrl:]]/', '', wp_strip_all_tags( $value ) );
        return substr( (string) $value, 0, 2000 );
    }

    /**
     * Normalize a redirect path, leaving encoded path separators encoded: raw UTF-8 is
     * percent-encoded as browsers send it, encoded letters, digits and "-._~ " are decoded, every
     * other octet stays as lowercase %xx. Bytes from 128 up stay encoded, so the stored path is
     * ASCII: stored as raw UTF-8, the table's collation matched "café" with the page /cafe/ and
     * refused "cafe" as a duplicate, and strtolower() could break it on PHP 7.4.
     */
    public static function redirect_path( string $path ): string {
        $path = self::safe_request_uri( $path );
        $path = preg_replace_callback(
            '/[\x80-\xff]+/',
            static function ( $match ) {
                return rawurlencode( $match[0] );
            },
            $path
        );
        $path = preg_replace_callback(
            '/%[0-9a-f]{2}/i',
            static function ( $match ) {
                $byte = rawurldecode( $match[0] );
                return preg_match( '/^[a-z0-9._~ -]$/iD', $byte ) ? $byte : strtolower( $match[0] );
            },
            (string) $path
        );
        $path = preg_replace( '#/+#', '/', trim( (string) $path, '/' ) );
        return strtolower( (string) $path );
    }

    /**
     * A normalized redirect path (redirect_path()) in the form ARN Smart Linkix stores Source Paths
     * in (every segment through sanitize_title()), so rules saved there keep working after the site
     * returns to this plugin.
     */
    public static function linkix_redirect_path( string $path ): string {
        $segments = array_filter( array_map( 'sanitize_title', explode( '/', $path ) ), 'strlen' );
        return implode( '/', $segments );
    }

    /**
     * Whether a destination is the address being requested now (same scheme, host, port and
     * path), so redirecting there would loop. Another site with the same path is not. On the
     * site's front controller (/ or /index.php) the query string names the page, as with Plain
     * permalinks (/?p=1, /?linkix_slug=…), so there the query arguments must match too.
     */
    public static function is_current_address( string $url ): bool {
        $request_uri = self::safe_request_uri();
        $request_path = self::redirect_path( (string) wp_parse_url( $request_uri, PHP_URL_PATH ) );
        if ( self::redirect_path( (string) wp_parse_url( $url, PHP_URL_PATH ) ) !== $request_path ) {
            return false;
        }
        $home_path = self::redirect_path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
        $front_controller = in_array( $request_path, array( $home_path, ltrim( $home_path . '/index.php', '/' ) ), true );
        if ( $front_controller && self::query_args( (string) wp_parse_url( $url, PHP_URL_QUERY ) ) !== self::query_args( (string) wp_parse_url( $request_uri, PHP_URL_QUERY ) ) ) {
            return false;
        }
        $request_scheme = is_ssl() ? 'https' : 'http';
        $request_origin = $request_scheme . '://' . self::server_value( 'HTTP_HOST' );
        $target_scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
        $request_port = wp_parse_url( $request_origin, PHP_URL_PORT ) ?: ( 'https' === $request_scheme ? 443 : 80 );
        $target_port = wp_parse_url( $url, PHP_URL_PORT ) ?: ( 'https' === $target_scheme ? 443 : 80 );
        return $target_scheme === $request_scheme
            && $target_port === $request_port
            && strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( $request_origin, PHP_URL_HOST ) );
    }

    /** Query arguments of an address, in key order, for comparing two addresses. */
    private static function query_args( string $query ): array {
        parse_str( $query, $args );
        ksort( $args );
        return $args;
    }

    /**
     * WordPress' own query variables for this request when a Linkix prefix rule (/s/…, /bio/…)
     * matched a path the plugin has no record for: the site's rewrite rules are matched again
     * without Linkix's, the way WP::parse_request() matches them, so a real page under the prefix
     * (a child page of a page named "s", say) opens. Null when no other rule matches; the caller
     * then answers as before. Runs on the 'request' filter.
     *
     * @param array $query_vars The request's query variables.
     * @return array|null
     */
    public static function wordpress_query_vars( array $query_vars ) {
        global $wp, $wp_rewrite;
        if ( ! ( $wp instanceof WP ) || ! ( $wp_rewrite instanceof WP_Rewrite ) || ! $wp_rewrite->using_permalinks() ) {
            return null;
        }
        $request = (string) $wp->request;
        $rules = $wp_rewrite->wp_rewrite_rules();
        if ( '' === $request || ! is_array( $rules ) ) {
            return null;
        }
        foreach ( $rules as $match => $query ) {
            if ( 0 === strpos( (string) $query, 'index.php?linkix_' ) ) {
                continue;
            }
            if ( ! preg_match( "#^$match#", $request, $matches ) && ! preg_match( "#^$match#", urldecode( $request ), $matches ) ) {
                continue;
            }
            if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', (string) $query, $page_match ) && ! get_page_by_path( $matches[ $page_match[1] ] ) ) {
                continue;
            }
            $query = addslashes( WP_MatchesMapRegex::apply( preg_replace( '!^.+\?!', '', (string) $query ), $matches ) );
            parse_str( $query, $rule_vars );

            $post_type_vars = array();
            foreach ( get_post_types( array(), 'objects' ) as $post_type => $post_type_object ) {
                if ( is_post_type_viewable( $post_type_object ) && $post_type_object->query_var ) {
                    $post_type_vars[ $post_type_object->query_var ] = $post_type;
                }
            }
            // Variables of the query string keep precedence over the rule's, as in WP::parse_request().
            $vars = array();
            foreach ( $wp->public_query_vars as $var ) {
                if ( isset( $query_vars[ $var ] ) && 0 !== strpos( $var, 'linkix_' ) ) {
                    $vars[ $var ] = $query_vars[ $var ];
                } elseif ( isset( $rule_vars[ $var ] ) && is_scalar( $rule_vars[ $var ] ) ) {
                    $vars[ $var ] = (string) $rule_vars[ $var ];
                }
                if ( ! empty( $vars[ $var ] ) && isset( $post_type_vars[ $var ] ) ) {
                    $vars['post_type'] = $post_type_vars[ $var ];
                    $vars['name'] = $vars[ $var ];
                }
            }
            return $vars;
        }
        return null;
    }

    /**
     * Stops a request in which a field arrives as a list (or a list inside a list) where a single
     * value is expected. Fields named in $list_fields may be flat lists of single values.
     */
    public static function reject_malformed_request( array $data, array $list_fields = array() ): void {
        foreach ( $data as $key => $value ) {
            if ( ! is_array( $value ) ) {
                continue;
            }
            $valid = in_array( (string) $key, $list_fields, true );
            foreach ( $value as $item ) {
                if ( ! is_scalar( $item ) ) {
                    $valid = false;
                }
            }
            if ( ! $valid ) {
                self::bad_request();
            }
        }
    }

    /** Answers 400 and stops; called before anything is written. */
    public static function bad_request(): void {
        $message = __( 'The request was malformed. Nothing was changed.', 'arnsmart-url-manager' );
        if ( wp_doing_ajax() ) {
            wp_send_json_error( array( 'message' => $message ), 400 );
        }
        wp_die( esc_html( $message ), esc_html__( 'Bad request', 'arnsmart-url-manager' ), array( 'response' => 400 ) );
    }

    /** A single text value (a query variable or request field): a list or nothing gives the default. */
    public static function scalar( $value, string $default = '' ): string {
        return is_scalar( $value ) ? (string) $value : $default;
    }

    /** An address without its query string and fragment, which can carry e-mail addresses or tokens. */
    public static function address_without_query( string $url ): string {
        $cut = strcspn( $url, '?#' );
        return substr( $url, 0, $cut );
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

    /**
     * QR content as typed, already unslashed by the caller: any text (an address, a vCard, a Wi-Fi
     * code), with invalid UTF-8 and control characters other than line breaks and tabs removed, at
     * most $limit characters. sanitize_textarea_field() removed percent-encoded sequences
     * ("%50 off", encoded addresses), so the QR code encoded something else; the content is
     * escaped wherever it is shown.
     */
    public static function safe_text_blob( $value, $limit = 4000 ) {
        $value = wp_check_invalid_utf8( is_scalar( $value ) ? (string) $value : '' );
        $value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace( "\r\n", "\n", $value ) );
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $limit );
        }
        return substr( $value, 0, $limit );
    }

    /**
     * A destination a visitor may be sent to: an http(s) address with a host, without credentials,
     * spaces or control characters; '' otherwise. The visitor's browser opens it, the server never
     * requests it, so WordPress' filter for server requests (wp_http_validate_url()) does not fit:
     * it looked the host up in DNS on every visit (a DNS failure answered 404) and refused private
     * addresses and ports other than 80, 443 and 8080 that the screens accept.
     */
    public static function validate_redirect_url( $url ) {
        $url = trim( (string) $url );
        if ( '' === $url || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
            return '';
        }
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return '';
        }
        if ( ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
            return '';
        }
        if ( false !== strpbrk( (string) $parts['host'], ':#?[]\\' ) ) {
            return '';
        }
        return $url;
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

    /** A single request value; a list (?key[]=) gives the default instead of a PHP warning. */
    public static function safe_get( string $key, $default = null ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read helper only; callers perform context-specific validation.
        return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : $default;
    }

    public static function safe_post( string $key, $default = null ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read helper only; write handlers must verify nonce before processing.
        return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : $default;
    }

    public static function safe_request( string $key, $default = null ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read helper only; callers validate as needed.
        return isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST[ $key ] ) ) : $default;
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
