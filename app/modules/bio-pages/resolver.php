<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bio_Pages_Resolver {
    public static function init() {
        add_action('init', [__CLASS__, 'add_rewrite']);
        add_filter('query_vars', [__CLASS__, 'query_vars']);
        add_action('template_redirect', [__CLASS__, 'maybe_resolve'], 1);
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
        $inline_css = ':root{' .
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
        echo '<!doctype html><html ' . esc_attr(get_language_attributes()) . '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . esc_html((string)$row['title']) . '</title>';
        if ($ajax_mode) {
            $css_file = LINKIX_PATH . 'assets/css/bio-public.css';
            $css = file_exists($css_file) ? (string) file_get_contents($css_file) : '';
            // Bio page is a standalone HTML document (not inside WP's <head>).
            // wp_add_inline_style() cannot be used because wp_print_styles() is only
            // available during the normal WP request cycle, not inside an AJAX handler
            // that streams a full HTML document. The $css value is read from a
            // plugin-controlled file and $inline_css is built entirely from
            // sanitize_hex_color() / sanitize_text_field() values.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS-only content; built from sanitized values and a read-only plugin asset file.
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
        $preview = sanitize_key((string)get_query_var('linkix_preview'));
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
        $slug = get_query_var('linkix_bio_slug');
        if (!$slug) return;
        $slug = sanitize_title((string)$slug);
        $row = Linkix_Bio_Pages_Repository::get_by_slug($slug);
        if (!$row) {
            global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
        }
        $click_key = sanitize_text_field((string)get_query_var('linkix_bio_click'));
        if ($click_key !== '') {
            $to = self::click_target($row, $click_key, rawurldecode((string) Linkix_Security::safe_get('to', '')));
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
