<?php
if (!defined('ABSPATH')) exit;

/**
 * QR Engine — PNG-only QR code generation for short links.
 *
 * Uses the bundled phpqrcode vendor library.
 * All file I/O goes through wp_upload_dir().
 */
class Linkix_Shortlinks_Qr_Engine {

    /**
     * Empty border around the code, in modules. The QR standard asks for 4; with less, scanners
     * can miss a code printed next to other ink or on a coloured background.
     */
    const QUIET_ZONE = 4;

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

    /** "Generate QR output automatically when a shortlink exists" (Settings → QR & branding). */
    public static function auto_generate_enabled(): bool {
        return !empty(self::settings()['auto_generate']);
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

    /** Pixels per module that make the code and its quiet zone come out close to $size pixels. */
    protected static function pixels_per_module(array $matrix, int $size): int {
        $modules = count($matrix) + 2 * self::QUIET_ZONE;
        return max(2, (int) round($size / $modules));
    }

    /** "Default QR size" of Settings → QR & branding (512 px in this edition). */
    public static function default_size(): int {
        // Always 512 px in this edition: a stored size belongs to ARN Smart Linkix when the site used it.
        return 512;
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
        $size = $size > 0 ? $size : self::default_size();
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

        $tmp = self::temp_file('linkix-qr-preview');
        if (!$tmp) {
            return '';
        }

        try {
            // QRcode::text() returns the matrix rows; their count sets the pixels per module.
            $tab = QRcode::text($text, false, QR_ECLEVEL_M);
            $out = '';
            if (is_array($tab) && $tab) {
                QRimage::png($tab, $tmp, self::pixels_per_module($tab, $size), self::QUIET_ZONE, false, $bg, $fg);
                $out = file_exists($tmp) ? (string) file_get_contents($tmp) : '';
            }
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

    /**
     * Draws the QR PNG of a new or renamed short link at the default size when "Generate QR
     * output automatically" is on. Only admin requests draw (Short Links screen, editor panel);
     * a visitor request never does.
     */
    public static function maybe_generate_for_shortlink($row): void {
        if (!is_object($row) || empty($row->id) || empty($row->slug)) return;
        if (!is_admin() || !self::auto_generate_enabled()) return;

        $slug = (string) $row->slug;
        self::generate_local((int) $row->id, $slug, Linkix_Shortlinks_Service::short_url($slug), self::default_size(), false);
    }

    // -------------------------------------------------------------------------
    // Preview data for admin UI
    // -------------------------------------------------------------------------

    public static function preview_data(string $short_url, int $size, int $id, string $slug): array {
        $size   = self::normalized_size($size);
        $paths  = self::paths_for_slug($slug, $size);
        $result = ['enabled' => self::is_enabled(), 'png' => '', 'error' => ''];

        if (!self::is_enabled()) return $result;

        // With "Generate QR output automatically" off, a missing file is drawn only by the
        // download and bulk actions or the QR maintenance tools.
        if (!file_exists($paths['png_file']) && self::auto_generate_enabled()) {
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
        // The Short Links cards show these as "QR Exists", "Format", "Print Ready" and "Last Generated".
        return [
            'has_png' => $has_png,
            'exists' => $has_png,
            'print_ready' => $has_png,
            'format' => $has_png ? 'PNG' : '',
            'last_generated' => $has_png ? (string) date_i18n('Y-m-d H:i:s', filemtime($paths['png_file'])) : '',
            'paths'   => $paths,
        ];
    }

    // -------------------------------------------------------------------------
    // Maintenance (run in steps by Linkix_Scan_Jobs over every short link and QR file)
    // -------------------------------------------------------------------------

    public static function scan_missing_ids(array $rows): array {
        $size    = self::default_size();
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
        $size = self::default_size();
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

    public static function rebuild_all(array $rows): int {
        $size = self::default_size();
        $done = 0;
        foreach ($rows as $row) {
            if (empty($row->slug) || empty($row->id)) continue;
            $url    = Linkix_Shortlinks_Service::short_url((string) $row->slug);
            $result = self::generate_local((int) $row->id, (string) $row->slug, $url, $size, true);
            if ($result['ok']) $done++;
        }
        return $done;
    }

    /**
     * Folders Linkix writes QR images to, each with the kind of record that owns its files:
     * short links, QR Studio items and Bio pages. The Bio page files are written by
     * Linkix_Bio_Pages_Service::qr_bundle().
     */
    public static function qr_folders(): array {
        $uploads = trailingslashit(wp_upload_dir()['basedir']);
        return [
            ['owner' => 'shortlink', 'dir' => self::base_dir('png')],
            ['owner' => 'custom', 'dir' => self::base_dir('custom/png')],
            ['owner' => 'bio', 'dir' => $uploads . 'linkix/qr/bio-pages'],
        ];
    }

    /** PNG and SVG file names of a folder that sort after $after, in byte order. */
    public static function qr_file_names(string $dir, string $after = ''): array {
        $entries = is_dir($dir) ? scandir($dir) : false;
        if (!is_array($entries)) return [];

        $names = [];
        foreach ($entries as $name) {
            $name = (string) $name;
            if (preg_match('/\.(?:png|svg)$/i', $name) && strcmp($name, $after) > 0) {
                $names[] = $name;
            }
        }
        sort($names, SORT_STRING);
        return $names;
    }

    /**
     * Owner key of a QR file name: the name without "-<size>.png" or "-<size>.svg".
     * '' for any other name; the orphan cleanup never removes such a file.
     */
    public static function owner_key_of_file(string $name): string {
        return preg_match('/^(.+)-\d+\.(?:png|svg)$/i', $name, $match) ? $match[1] : '';
    }

    /**
     * File keys of the given short links whose QR file name differs from the slug, because
     * sanitize_file_name() changed it (for example the % of an encoded non-Latin slug).
     */
    public static function renamed_file_keys(array $rows): array {
        $keys = [];
        foreach ($rows as $row) {
            $slug = (string) ($row->slug ?? '');
            $file_key = sanitize_file_name($slug);
            if ($slug !== '' && $file_key !== $slug) {
                $keys[] = strtolower($file_key);
            }
        }
        return $keys;
    }

    /**
     * Owner keys, in lower case, of the records of one folder (see qr_folders()) that use QR
     * files now, or null when the records cannot be read; the cleanup then keeps the folder.
     * $file_keys are the short link file keys to look up; the other owners are read whole.
     */
    public static function owner_keys(string $owner, array $file_keys): ?array {
        $keys = [];
        if ($owner === 'shortlink') {
            $slugs = Linkix_Shortlinks_Repository::existing_slugs($file_keys);
            if ($slugs === null) return null;
            foreach ($slugs as $slug) {
                $keys[] = sanitize_file_name((string) $slug);
            }
        } elseif ($owner === 'custom') {
            // Linkix_Admin_Custom_QR_Store::file_bundle() names the files.
            foreach (array_keys(Linkix_Admin_Custom_QR_Store::items()) as $item_id) {
                $keys[] = sanitize_title((string) $item_id) ?: 'custom-qr';
            }
        } elseif ($owner === 'bio') {
            foreach (Linkix_Bio_Pages_Repository::all() as $page) {
                $keys[] = (int) ($page['id'] ?? 0) . '-' . (sanitize_title((string) ($page['slug'] ?? '')) ?: 'bio-page');
            }
        } else {
            return null;
        }
        return array_map('strtolower', $keys);
    }

    /**
     * Removes the files among $names, in one folder of qr_folders(), whose owner no longer
     * exists. Names are compared without case, so a file is never removed for differing
     * only in case from a live record. $extra_keys are owner keys known to be in use
     * (renamed_file_keys()). Returns the number of removed files.
     */
    public static function remove_orphan_files(array $folder, array $names, array $extra_keys = []): int {
        $file_keys = [];
        foreach ($names as $name) {
            $key = self::owner_key_of_file((string) $name);
            if ($key !== '') {
                $file_keys[(string) $name] = $key;
            }
        }
        if (!$file_keys) return 0;

        $owned = self::owner_keys((string) $folder['owner'], array_values(array_unique($file_keys)));
        if ($owned === null) return 0;
        $owned = array_flip(array_merge($owned, $extra_keys));

        $removed = 0;
        foreach ($file_keys as $name => $key) {
            if (!isset($owned[strtolower($key)]) && Linkix_Security::delete_file(trailingslashit((string) $folder['dir']) . $name)) {
                $removed++;
            }
        }
        return $removed;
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

    /**
     * Temporary file for the QR library. wp_tempnam() is in wp-admin/includes/file.php, which
     * WP-Cron requests (the QR maintenance steps of Linkix_Scan_Jobs) do not load.
     */
    private static function temp_file(string $name): string {
        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        return (string) wp_tempnam($name);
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
