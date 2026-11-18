<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bio_Pages_Resolver {
    public static function init() {
        add_action('init', [__CLASS__, 'add_rewrite']);
        add_filter('query_vars', [__CLASS__, 'query_vars']);
        add_filter('request', [__CLASS__, 'yield_to_wordpress']);
        add_action('template_redirect', [__CLASS__, 'maybe_resolve'], 1);
    }

    /**
     * A path under the prefix that is no Bio page but a real WordPress address (a child page of a
     * page named like the prefix) opens as WordPress would open it without this plugin.
     */
    public static function yield_to_wordpress($query_vars) {
        $slug = sanitize_title(Linkix_Security::scalar($query_vars['linkix_bio_slug'] ?? ''));
        if ($slug === '' || Linkix_Bio_Pages_Repository::get_by_slug($slug)) {
            return $query_vars;
        }
        $wordpress = Linkix_Security::wordpress_query_vars((array) $query_vars);
        return null === $wordpress ? $query_vars : $wordpress;
    }

    public static function add_rewrite() {
        global $wp_rewrite;

        if (!is_object($wp_rewrite)) {
            return;
        }

        $prefix = preg_quote(trim((string)Linkix_Bio_Pages_Service::settings()['route_prefix'], '/'), '#');
        add_rewrite_rule('^' . $prefix . '/([^/]+)/?$', 'index.php?linkix_bio_slug=$matches[1]', 'top');
    }

    public static function query_vars($vars) {
        $vars[] = 'linkix_bio_slug';
        $vars[] = 'linkix_bio_click';
        $vars[] = 'linkix_preview';
        return $vars;
    }


    protected static function preview_row($type = 'bio') {
        return [
            'id' => 0,
            'type' => 'bio',
            'slug' => 'preview',
            'title' => 'ARN Smart',
            'description' => 'Modern plugins, smart automations, and polished digital products.',
            'intro_text' => 'Everything in one clean place.

Choose where you want to go next.',
            'theme' => 'custom',
            'image_url' => '',
            'primary_color' => '#6c63ff',
            'button_color' => '#6c63ff',
            'text_color' => '#ffffff',
            'background_mode' => 'solid',
            'bg_color_1' => '#0b1024',
            'bg_color_2' => '#1f2940',
            'google_font' => 'System',
            'css_effect' => 'none',
            'background' => 'linear-gradient(180deg, #0b1024 0%, #070b18 100%)',
            'title_font_size' => 40,
            'description_font_size' => 15,
            'intro_font_size' => 15,
            'logo_width' => 104,
                        'buttons' => [
                ['label' => 'Visit Website', 'url' => home_url('/')],
                ['label' => 'View Products', 'url' => home_url('/')],
                ['label' => 'Contact Us', 'url' => home_url('/')],
            ],
            'socials' => [
                ['platform' => 'Instagram', 'url' => 'https://instagram.com'],
                ['platform' => 'YouTube', 'url' => 'https://youtube.com'],
            ],
        ];
    }

    public static function render_saved_preview(array $row = [], $ajax_mode = false) {
        if (empty($row)) {
            $row = self::preview_row('bio');
        }
        self::render_bio($row, (bool) $ajax_mode);
    }

    /**
     * @font-face rules for the chosen Bio font family. The files ship in assets/fonts (SIL Open Font
     * License 1.1, each family's license next to its files) and load from this site; no request goes
     * to a font service. unicode-range lets the browser fetch the Latin Extended file only when the
     * page uses those letters.
     */
    protected static function bundled_font_faces($font_key) {
        $families = [
            'inter' => ['Inter', ['100 900' => 'inter-%s-wght-normal.woff2']],
            'roboto' => ['Roboto', ['100 900' => 'roboto-%s-wght-normal.woff2']],
            'open sans' => ['Open Sans', ['300 800' => 'open-sans-%s-wght-normal.woff2']],
            'lato' => ['Lato', ['400' => 'lato-%s-400-normal.woff2', '700' => 'lato-%s-700-normal.woff2', '900' => 'lato-%s-900-normal.woff2']],
            'poppins' => ['Poppins', ['400' => 'poppins-%s-400-normal.woff2', '700' => 'poppins-%s-700-normal.woff2', '800' => 'poppins-%s-800-normal.woff2']],
        ];
        if (!isset($families[$font_key])) {
            return '';
        }
        $subsets = [
            'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+2074,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
            'latin-ext' => 'U+0100-02AF,U+0304,U+0308,U+0329,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF',
        ];
        list($family, $faces) = $families[$font_key];
        $css = '';
        foreach ($faces as $weight => $pattern) {
            foreach ($subsets as $subset => $range) {
                $url = plugins_url('assets/fonts/' . sprintf($pattern, $subset), LINKIX_FILE);
                $css .= '@font-face{font-family:"' . $family . '";font-style:normal;font-weight:' . $weight . ';font-display:swap;' .
                    'src:url("' . esc_url_raw($url) . '") format("woff2");unicode-range:' . $range . ';}';
            }
        }
        return $css;
    }

    protected static function render_bio(array $row, $ajax_mode = false) {
        $primary = !empty($row['primary_color']) ? (string)$row['primary_color'] : '#6c63ff';
        $button = !empty($row['button_color']) ? (string)$row['button_color'] : $primary;
        $text = !empty($row['text_color']) ? (string)$row['text_color'] : '#ffffff';
        $bg1 = !empty($row['bg_color_1']) ? (string)$row['bg_color_1'] : '#0b1024';
        $bg2 = !empty($row['bg_color_2']) ? (string)$row['bg_color_2'] : '#1f2940';
        $bg_mode = !empty($row['background_mode']) ? (string)$row['background_mode'] : 'solid';
        $background = trim((string)($row['background'] ?? ''));
        if ($background === '') {
            $background = $bg_mode === 'gradient'
                ? 'linear-gradient(180deg, ' . $bg1 . ' 0%, ' . $bg2 . ' 100%)'
                : $bg1;
        }
        $font_key = strtolower(trim((string) ($row['google_font'] ?? 'system')));
        $font_map = [
            'system' => 'system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif',
            'inter' => 'Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif',
            'roboto' => 'Roboto,Arial,sans-serif',
            'open sans' => '"Open Sans",Arial,sans-serif',
            'lato' => 'Lato,Arial,sans-serif',
            'poppins' => 'Poppins,Arial,sans-serif',
        ];
        $font = $font_map[$font_key] ?? $font_map['system'];
        $effect = sanitize_key((string)($row['css_effect'] ?? 'none'));
        $allowed_effects = ['none', 'fade', 'side-fade', 'up-fade', 'glow', 'heart'];
        if (!in_array($effect, $allowed_effects, true)) $effect = 'none';
        $social_map = [
            'instagram' => '◎', 'facebook' => 'f', 'youtube' => '▶', 'x' => '𝕏', 'twitter' => '𝕏',
            'linkedin' => 'in', 'tiktok' => '♪', 'whatsapp' => '✆', 'telegram' => '➤',
            'website' => '↗', 'web' => '↗', 'email' => '@'
        ];
        nocache_headers();
        status_header(200);
        $title_size = max(20, min(64, absint($row['title_font_size'] ?? 40)));
        $description_size = max(11, min(32, absint($row['description_font_size'] ?? 15)));
        $intro_size = max(11, min(32, absint($row['intro_font_size'] ?? 15)));
        $logo_width = max(56, min(220, absint($row['logo_width'] ?? 104)));
        $style_handle = 'linkix-bio-public';
        $inline_css = self::bundled_font_faces($font_key) . ':root{' .
            '--lx-primary:' . sanitize_hex_color($primary) . ';' .
            '--lx-button:' . sanitize_hex_color($button) . ';' .
            '--lx-text:' . sanitize_hex_color($text) . ';' .
            '--lx-font:' . sanitize_text_field($font) . ';' .
            '--lx-background:' . preg_replace('/[^#(),.%\-a-zA-Z0-9\s]/', '', (string) $background) . ';' .
            '--lx-title-size:' . $title_size . 'px;' .
            '--lx-description-size:' . $description_size . 'px;' .
            '--lx-intro-size:' . $intro_size . 'px;' .
            '--lx-logo-width:' . $logo_width . 'px;' .
        '}';
        wp_register_style($style_handle, plugins_url('assets/css/bio-public.css', LINKIX_FILE), [], LINKIX_VERSION);
        wp_enqueue_style($style_handle);
        wp_add_inline_style($style_handle, $inline_css);
        // language_attributes() prints lang and dir already escaped; escaped again they were invalid and an RTL page was drawn left to right.
        echo '<!doctype html><html ';
        language_attributes();
        echo '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . esc_html((string)$row['title']) . '</title>';
        if ($ajax_mode) {
            $css_file = LINKIX_PATH . 'assets/css/bio-public.css';
            $css = file_exists($css_file) ? (string) file_get_contents($css_file) : '';
            // Bio page is a standalone HTML document (not inside WP's <head>).
            // wp_add_inline_style() cannot be used because wp_print_styles() is only
            // available during the normal WP request cycle, not inside an AJAX handler
            // that streams a full HTML document. The $css value is read from a
            // plugin-controlled file; $inline_css holds the @font-face rules of the fixed
            // bundled-font table (URLs through esc_url_raw(plugins_url())) followed by the
            // :root variables built from sanitize_hex_color() / sanitize_text_field() values.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS-only content; built from sanitized values, a fixed font table and a read-only plugin asset file.
            echo '<style>' . $css . $inline_css . '</style>';
        } else {
            wp_print_styles($style_handle);
        }
        echo '</head><body class="lx-bio-effect-' . esc_attr($effect) . '"><div class="lx-bio-page">';
        if ($effect === 'heart') {
            echo '<span class="lx-heart">♥</span><span class="lx-heart">♥</span><span class="lx-heart">♥</span><span class="lx-heart">♥</span><span class="lx-heart">♥</span>';
        }
        echo '<div class="lx-bio-shell"><div class="lx-bio-card">';
        if (!empty($row['image_url'])) {
            echo '<div class="lx-bio-media"><img src="' . esc_url((string)$row['image_url']) . '" alt="' . esc_attr((string)$row['title']) . '"></div>';
        }
        echo '<h1 class="lx-bio-title">' . esc_html((string)$row['title']) . '</h1>';
        if (!empty($row['description'])) echo '<p class="lx-bio-desc">' . esc_html((string)$row['description']) . '</p>';
        if (!empty($row['intro_text'])) echo '<p class="lx-bio-intro">' . nl2br(esc_html((string)$row['intro_text'])) . '</p>';
        if (!empty($row['buttons']) && is_array($row['buttons'])) {
            echo '<div class="lx-bio-buttons">';
            foreach ($row['buttons'] as $idx => $button_row) {
                $u = add_query_arg(['linkix_bio_click' => 'btn-' . (int)$idx], Linkix_Bio_Pages_Service::public_url((string)$row['slug']));
                $u = add_query_arg('to', rawurlencode((string)$button_row['url']), $u);
                echo '<a class="lx-bio-button" target="_blank" rel="noopener" href="' . esc_url($u) . '">' . esc_html((string)$button_row['label']) . '</a>';
            }
            echo '</div>';
        }
        if (!empty($row['socials']) && is_array($row['socials'])) {
            echo '<div class="lx-bio-socials">';
            foreach ($row['socials'] as $idx => $social) {
                $platform = (string)($social['platform'] ?? 'Link');
                $icon = $social_map[strtolower($platform)] ?? '↗';
                $u = add_query_arg(['linkix_bio_click' => 'social-' . (int)$idx], Linkix_Bio_Pages_Service::public_url((string)$row['slug']));
                $u = add_query_arg('to', rawurlencode((string)$social['url']), $u);
                echo '<a class="lx-bio-social" target="_blank" rel="noopener" href="' . esc_url($u) . '"><span class="lx-bio-social__icon">' . esc_html($icon) . '</span><span>' . esc_html($platform) . '</span></a>';
            }
            echo '</div>';
        }
        echo '</div></div></div></body></html>';
        if (!$ajax_mode) {
            exit;
        }
    }

    /**
     * Where a Bio click may go: one of this page's saved button or social links, never an
     * arbitrary address from the request. The "to" in a rendered link must match a saved link
     * (it survives reordering); without "to" the link at the click key's position is used.
     */
    protected static function click_target(array $row, $click_key, $requested) {
        $links = [];
        foreach (['btn-' => 'buttons', 'social-' => 'socials'] as $prefix => $field) {
            foreach ((array) ($row[$field] ?? []) as $idx => $link) {
                $url = Linkix_Security::validate_redirect_url((string) ($link['url'] ?? ''));
                if ($url !== '') {
                    $links[$prefix . (int) $idx] = $url;
                }
            }
        }
        if ($requested === '') {
            return $links[$click_key] ?? '';
        }
        $requested = Linkix_Security::validate_redirect_url($requested);
        return ($requested !== '' && in_array($requested, $links, true)) ? $requested : '';
    }

    public static function maybe_resolve() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        // Query variables sent as lists (?linkix_preview[]=) count as empty, without a PHP warning.
        $preview = sanitize_key(Linkix_Security::scalar(get_query_var('linkix_preview')));
        $preview_type = sanitize_key((string) Linkix_Security::safe_get('preview_type', ''));
        if ($preview === 'bio' && $preview_type === 'bio') {
            $preview = $preview_type;
        }
        if ($preview === 'bio') {
            $preview_id = absint((string) Linkix_Security::safe_get('bio_id', 0));
            if ($preview_id > 0) {
                $preview_row = Linkix_Bio_Pages_Repository::get($preview_id);
                if ($preview_row) {
                    self::render_bio($preview_row);
                }
            }
            self::render_bio(self::preview_row('bio'));
        }
        $slug = sanitize_title(Linkix_Security::scalar(get_query_var('linkix_bio_slug')));
        if ($slug === '') return;
        $row = Linkix_Bio_Pages_Repository::get_by_slug($slug);
        if (!$row) {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        $click_key = sanitize_text_field(Linkix_Security::scalar(get_query_var('linkix_bio_click')));
        if ($click_key !== '') {
            // PHP has decoded the link's "to" once, which gives the saved address back. It is read as an address:
            // sanitize_text_field() and a second decode broke saved links with percent-encoded characters
            // (spaces, non-Latin paths, WhatsApp ?text=). click_target() accepts only the page's saved links.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public click link of a Bio page; nothing is saved from it.
            $requested = isset($_GET['to']) && is_string($_GET['to']) ? esc_url_raw(wp_unslash($_GET['to'])) : '';
            $to = self::click_target($row, $click_key, $requested);
            if ($to !== '') {
                Linkix_Bio_Pages_Service::increment_click((int)$row['id']);
                if (class_exists('Linkix_Analytics_Collector')) {
                    Linkix_Analytics_Collector::log_event('bio_click', [
                        'group_type' => 'bio_page',
                        'group_key' => (string)$row['slug'],
                        'path' => '/' . trim((string)$slug, '/') . '/',
                        'target_url' => (string)$to,
                        'source_type' => (sanitize_key((string) Linkix_Security::safe_get('src', '')) === 'qr') ? 'qr' : 'direct',
                    ]);
                }
                // Saved buttons and socials usually link to other sites: allow only this
                // target's host, which click_target() took from the page's saved links.
                $to_host = wp_parse_url($to, PHP_URL_HOST);
                if ($to_host) {
                    add_filter('allowed_redirect_hosts', static function ($hosts) use ($to_host) {
                        $hosts[] = strtolower((string) $to_host);
                        return array_values(array_unique(array_filter($hosts)));
                    });
                }
                wp_safe_redirect($to, 302, 'Linkix');
                exit;
            }
        }
        Linkix_Bio_Pages_Service::increment_view((int)$row['id']);
        if (class_exists('Linkix_Analytics_Collector')) {
            Linkix_Analytics_Collector::log_event('bio_view', [
                'group_type' => 'bio_page',
                'group_key' => (string)$row['slug'],
                'path' => '/' . trim((string)$slug, '/') . '/',
                'source_type' => (sanitize_key((string) Linkix_Security::safe_get('src', '')) === 'qr') ? 'qr' : 'direct',
            ]);
        }
        self::render_bio($row);
    }
}
