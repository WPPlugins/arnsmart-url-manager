<?php
if (!defined('ABSPATH')) exit;

/**
 * QR Engine — PNG-only QR code generation for short links.
 *
 * Uses the bundled phpqrcode vendor library.
 * All file I/O goes through wp_upload_dir().
 */
class Linkix_Shortlinks_Qr_Engine {

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

    public static function defaults(): array {
        return [
            'enabled'          => 1,
            'auto_generate'    => 1,
            'default_size'     => 512,
            'foreground_color' => '#111111',
            'background_color' => '#ffffff',
        ];
    }

    public static function settings(): array {
        $saved = get_option('linkix_qr_settings', []);
        return is_array($saved) ? wp_parse_args($saved, self::defaults()) : self::defaults();
    }

    public static function update_settings(array $data): void {
        $current = self::settings();
        update_option('linkix_qr_settings', wp_parse_args($data, $current), false);
    }

    // -------------------------------------------------------------------------
    // Capability checks
    // -------------------------------------------------------------------------

    public static function is_enabled(): bool {
        return (bool) (self::settings()['enabled'] ?? true);
    }

    public static function can_generate_locally(): bool {
        if (!self::is_enabled()) return false;
        $lib = LINKIX_PATH . 'app/vendor/phpqrcode/qrencode.php';
        return file_exists($lib) && function_exists('imagecreate');
    }

    // -------------------------------------------------------------------------
    // Path / URL helpers
    // -------------------------------------------------------------------------

    public static function base_dir(string $sub = ''): string {
        $upload = wp_upload_dir();
        $base   = trailingslashit($upload['basedir']) . 'linkix-qr';
        return $sub !== '' ? trailingslashit($base) . ltrim($sub, '/') : $base;
    }

    public static function base_url(string $sub = ''): string {
        $upload = wp_upload_dir();
        $base   = trailingslashit($upload['baseurl']) . 'linkix-qr';
        return $sub !== '' ? trailingslashit($base) . ltrim($sub, '/') : $base;
    }

    /** Clamp size to 120–1200 px range. */
    public static function normalized_size(int $size): int {
        return max(120, min(1200, (int) $size));
    }

    /** Build PNG file path and URL for a given slug and size. */
    public static function paths_for_slug(string $slug, int $size): array {
        $safe = sanitize_file_name($slug);
        $dir  = self::base_dir('png');
        $name = $safe . '-' . $size;
        return [
            'png_file' => $dir . DIRECTORY_SEPARATOR . $name . '.png',
            'png_url'  => trailingslashit(self::base_url('png')) . $name . '.png',
        ];
    }

    // -------------------------------------------------------------------------
    // Admin URL helpers
    // -------------------------------------------------------------------------

    public static function download_url(int $id, string $format = 'png', int $size = 0): string {
        $size = $size > 0 ? $size : (int) (self::settings()['default_size'] ?? 512);
        return wp_nonce_url(
            admin_url('admin-post.php?action=linkix_qr_download&shortlink_id=' . $id . '&size=' . $size),
            'linkix_qr_download_' . $id
        );
    }

    // -------------------------------------------------------------------------
    // PNG generation
    // -------------------------------------------------------------------------

    /**
     * Return raw PNG binary for the given text at the given pixel size.
     * Returns empty string on failure.
     */
    public static function png_binary_for_text(string $text, int $size): string {
        if (!self::can_generate_locally() || $text === '') return '';

        self::load_vendor();

        $fg     = self::hex_to_int(self::settings()['foreground_color'] ?? '#111111', 0x111111);
        $bg_raw = self::settings()['background_color'] ?? '#ffffff';
        $bg     = ($bg_raw === 'transparent') ? 0xFFFFFF : self::hex_to_int($bg_raw, 0xFFFFFF);
        $ppp    = max(2, (int) round($size / 29));
        $margin = 1;

        $tmp = wp_tempnam('linkix-qr-preview');
        if (!$tmp) {
            return '';
        }

        try {
            QRcode::png($text, $tmp, QR_ECLEVEL_M, $ppp, $margin, false, $bg, $fg);
            $out = file_exists($tmp) ? (string) file_get_contents($tmp) : '';
        } catch (Throwable $e) {
            $out = '';
        }

        if (file_exists($tmp) && class_exists('Linkix_Security')) {
            Linkix_Security::delete_file($tmp);
        }

        return is_string($out) ? $out : '';
    }

    // -------------------------------------------------------------------------
    // File persistence
    // -------------------------------------------------------------------------

    public static function persist_png_contents(string $file, string $png): bool {
        if ($png === '') return false;
        self::ensure_dir(dirname($file));
        return (bool) file_put_contents($file, $png);
    }

    // -------------------------------------------------------------------------
    // High-level: generate and store PNG
    // -------------------------------------------------------------------------

    /**
     * Generate (and optionally force-regenerate) a PNG file for a short link.
     *
     * @return array{ok:bool, png_url:string, png_file:string, error:string}
     */
    public static function generate_local(int $id, string $slug, string $short_url, int $size, bool $force = false): array {
        $size   = self::normalized_size($size);
        $paths  = self::paths_for_slug($slug, $size);
        $result = array_merge($paths, ['ok' => false, 'error' => '']);

        if (!self::can_generate_locally()) {
            $result['error'] = __('QR generation requires GD extension and phpqrcode library.', 'arnsmart-url-manager');
            return $result;
        }

        if ($force || !file_exists($paths['png_file'])) {
            $png = self::png_binary_for_text($short_url, $size);
            if (!self::persist_png_contents($paths['png_file'], $png)) {
                $result['error'] = __('Could not write PNG file.', 'arnsmart-url-manager');
                return $result;
            }
        }

        $result['ok'] = true;
        return $result;
    }

    // -------------------------------------------------------------------------
    // Preview data for admin UI
    // -------------------------------------------------------------------------

    public static function preview_data(string $short_url, int $size, int $id, string $slug): array {
        $size   = self::normalized_size($size);
        $paths  = self::paths_for_slug($slug, $size);
        $result = ['enabled' => self::is_enabled(), 'png' => '', 'error' => ''];

        if (!self::is_enabled()) return $result;

        if (!file_exists($paths['png_file'])) {
            self::generate_local($id, $slug, $short_url, $size, false);
        }

        if (file_exists($paths['png_file'])) {
            $result['png'] = $paths['png_url'];
        }

        return $result;
    }

    // -------------------------------------------------------------------------
    // Dashboard summary
    // -------------------------------------------------------------------------

    public static function dashboard(array $rows, int $size): array {
        $size     = self::normalized_size($size);
        $statuses = [];
        $missing  = 0;
        $total    = 0;

        foreach ($rows as $row) {
            if (empty($row->slug)) continue;
            $total++;
            $status = self::status_for_row($row, $size);
            $statuses[(int) $row->id] = $status;
            if (!$status['has_png']) $missing++;
        }

        return [
            'total_qr_codes' => $total,
            'missing_qr'     => $missing,
            'statuses'       => $statuses,
        ];
    }

    public static function status_for_row(object $row, int $size): array {
        $size    = self::normalized_size($size);
        $paths   = self::paths_for_slug((string) ($row->slug ?? ''), $size);
        $has_png = file_exists($paths['png_file']);
        return [
            'has_png' => $has_png,
            'paths'   => $paths,
        ];
    }

    // -------------------------------------------------------------------------
    // Maintenance
    // -------------------------------------------------------------------------

    public static function scan_missing_ids(array $rows): array {
        $size    = self::normalized_size((int) (self::settings()['default_size'] ?? 512));
        $missing = [];
        foreach ($rows as $row) {
            if (empty($row->slug) || empty($row->id)) continue;
            $paths = self::paths_for_slug((string) $row->slug, $size);
            if (!file_exists($paths['png_file'])) {
                $missing[] = (int) $row->id;
            }
        }
        return $missing;
    }

    public static function regenerate_missing(array $rows): int {
        $size = self::normalized_size((int) (self::settings()['default_size'] ?? 512));
        $done = 0;
        foreach ($rows as $row) {
            if (empty($row->slug) || empty($row->id)) continue;
            $paths = self::paths_for_slug((string) $row->slug, $size);
            if (!file_exists($paths['png_file'])) {
                $url    = Linkix_Shortlinks_Service::short_url((string) $row->slug);
                $result = self::generate_local((int) $row->id, (string) $row->slug, $url, $size, false);
                if ($result['ok']) $done++;
            }
        }
        return $done;
    }

    public static function cleanup_orphans(array $rows): int {
        $known = [];
        foreach ($rows as $row) {
            if (!empty($row->slug)) {
                $known[] = sanitize_file_name((string) $row->slug);
            }
        }
        $removed = 0;
        $dir     = self::base_dir('png');
        if (!is_dir($dir)) return 0;
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.png') ?: [] as $file) {
            $base = preg_replace('/-\d+\.png$/', '', basename($file));
            if (!in_array($base, $known, true)) {
                if (wp_delete_file($file)) $removed++;
            }
        }
        return $removed;
    }

    public static function rebuild_all(array $rows): int {
        $size = self::normalized_size((int) (self::settings()['default_size'] ?? 512));
        $done = 0;
        foreach ($rows as $row) {
            if (empty($row->slug) || empty($row->id)) continue;
            $url    = Linkix_Shortlinks_Service::short_url((string) $row->slug);
            $result = self::generate_local((int) $row->id, (string) $row->slug, $url, $size, true);
            if ($result['ok']) $done++;
        }
        return $done;
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    private static function load_vendor(): void {
        static $loaded = false;
        if ($loaded) return;
        if (!class_exists('QRcode', false)) {
            $base = LINKIX_PATH . 'app/vendor/phpqrcode/';
            @include_once $base . 'qrconst.php';
            @include_once $base . 'qrconfig.php';
            @include_once $base . 'qrtools.php';
            @include_once $base . 'qrspec.php';
            @include_once $base . 'qrimage.php';
            @include_once $base . 'qrinput.php';
            @include_once $base . 'qrbitstream.php';
            @include_once $base . 'qrsplit.php';
            @include_once $base . 'qrrscode.php';
            @include_once $base . 'qrmask.php';
            @include_once $base . 'qrencode.php';
        }
        $loaded = true;
    }

    private static function hex_to_int(string $hex, int $fallback = 0x000000): int {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (strlen($hex) !== 6) return $fallback;
        return (int) hexdec($hex);
    }

    private static function ensure_dir(string $dir): void {
        if (is_dir($dir)) return;
        wp_mkdir_p($dir);
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Options -Indexes\n");
        }
        $index = $dir . DIRECTORY_SEPARATOR . 'index.php';
        if (!file_exists($index)) {
            file_put_contents($index, "<?php // silence\n");
        }
    }
}
