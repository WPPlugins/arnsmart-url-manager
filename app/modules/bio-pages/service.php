<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bio_Pages_Service {
    public static function defaults() {
        return [
            'route_prefix' => 'bio',
        ];
    }

    public static function settings() {
        $saved = get_option('linkix_bio_settings', []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public static function update_settings(array $request) {
        // A form without the Bio route field (the Settings form has none) keeps the saved prefix.
        if (!isset($request['bio_route_prefix']) || !is_string($request['bio_route_prefix'])) {
            return self::settings();
        }
        // Settings of ARN Smart Linkix in the shared option stay as they are.
        $saved = get_option('linkix_bio_settings', []);
        $next = array_merge(is_array($saved) ? $saved : [], [
            'route_prefix' => sanitize_title((string)($request['bio_route_prefix'] ?? 'bio')) ?: 'bio',
        ]);
        update_option('linkix_bio_settings', $next, false);
        return $next;
    }

    public static function public_url($slug) {
        // With the "Plain" permalink structure there are no rewrite rules (and Apache has no
        // WordPress .htaccess block), so the address carries the slug as a query variable.
        if ('' === (string) get_option('permalink_structure')) {
            return add_query_arg('linkix_bio_slug', rawurlencode(trim((string)$slug, '/')), home_url('/'));
        }
        $prefix = trim((string)self::settings()['route_prefix'], '/');
        if ($prefix === '') $prefix = 'bio';
        return home_url('/' . $prefix . '/' . trim((string)$slug, '/') . '/');
    }

    public static function sanitize_slug($slug, $title = '') {
        $slug = sanitize_title((string)$slug);
        if ($slug === '') {
            $slug = sanitize_title((string)$title);
        }
        if ($slug === '') {
            $slug = 'bio-' . strtolower(wp_generate_password(6, false, false));
        }
        return $slug;
    }

    public static function unique_slug($slug, $title = '', $exclude_id = 0) {
        $slug = self::sanitize_slug($slug, $title);
        $base = $slug; $i = 2;
        while (Linkix_Bio_Pages_Repository::slug_exists($slug, $exclude_id)) {
            $slug = $base . '-' . $i;
            $i++;
        }
        return $slug;
    }

    protected static function parse_lines($value, $mode = 'button') {
        $rows = preg_split('/\r\n|\r|\n/', (string)$value);
        $items = [];
        foreach ($rows as $row) {
            $row = trim((string)$row);
            if ($row === '') continue;
            $parts = array_map('trim', explode('|', $row));
            if ($mode === 'button') {
                $label = $parts[0] ?? '';
                $url = $parts[1] ?? '';
                if ($label === '' || !wp_http_validate_url($url)) continue;
                $items[] = ['label' => sanitize_text_field($label), 'url' => esc_url_raw($url)];
            } else {
                $platform = $parts[0] ?? '';
                $url = $parts[1] ?? '';
                if ($platform === '' || !wp_http_validate_url($url)) continue;
                $items[] = ['platform' => sanitize_text_field($platform), 'url' => esc_url_raw($url)];
            }
        }
        return $items;
    }

    public static function raw_request_value(array $request, string $key, $default = '') {
        if (!array_key_exists($key, $request)) return $default;
        $value = $request[$key];
        if (is_array($value)) return $default;
        // The request readers unslash once (Linkix_Admin_Bio_Pages_Page::request_data()); a second
        // wp_unslash() removed the backslashes of button and social labels.
        return (string)$value;
    }


    public static function hydrate_preview_request(array $request, array $base = []) {
        $title = sanitize_text_field((string)($request['title'] ?? ($base['title'] ?? 'ARN Smart')));
        $slug  = self::sanitize_slug((string)($request['slug'] ?? ($base['slug'] ?? 'preview')), $title ?: 'preview');
        $primary = sanitize_hex_color((string)($request['primary_color'] ?? ($base['primary_color'] ?? '#6c63ff'))) ?: '#6c63ff';

        $buttons_text_raw = self::raw_request_value($request, 'buttons_text', '');
        $socials_text_raw = self::raw_request_value($request, 'socials_text', '');

        $buttons = array_key_exists('buttons_text', $request)
            ? self::parse_lines($buttons_text_raw, 'button')
            : (is_array($base['buttons'] ?? null) ? $base['buttons'] : []);

        $socials = array_key_exists('socials_text', $request)
            ? self::parse_lines($socials_text_raw, 'social')
            : (is_array($base['socials'] ?? null) ? $base['socials'] : []);

        return array_merge($base, [
            'id' => absint($base['id'] ?? 0),
            'type' => 'bio',
            'slug' => $slug,
            'title' => $title !== '' ? $title : 'ARN Smart',
            'description' => sanitize_textarea_field((string)($request['description'] ?? ($base['description'] ?? ''))),
            'intro_text' => sanitize_textarea_field((string)($request['intro_text'] ?? ($base['intro_text'] ?? ''))),
            'buttons' => $buttons,
            'socials' => $socials,
            'theme' => 'custom',
            'image_url' => esc_url_raw((string)($request['image_url'] ?? ($base['image_url'] ?? ''))),
            'primary_color' => $primary,
            'button_color' => sanitize_hex_color((string)($request['button_color'] ?? ($base['button_color'] ?? $primary))) ?: $primary,
            'text_color' => sanitize_hex_color((string)($request['text_color'] ?? ($base['text_color'] ?? '#ffffff'))) ?: '#ffffff',
            'background_mode' => in_array((string)($request['background_mode'] ?? ($base['background_mode'] ?? 'solid')), ['solid', 'gradient'], true) ? (string)($request['background_mode'] ?? ($base['background_mode'] ?? 'solid')) : 'solid',
            'bg_color_1' => sanitize_hex_color((string)($request['bg_color_1'] ?? ($base['bg_color_1'] ?? '#0b1024'))) ?: '#0b1024',
            'bg_color_2' => sanitize_hex_color((string)($request['bg_color_2'] ?? ($base['bg_color_2'] ?? '#1f2940'))) ?: '#1f2940',
            'google_font' => sanitize_text_field((string)($request['google_font'] ?? ($base['google_font'] ?? 'System'))) ?: 'System',
            'css_effect' => sanitize_key((string)($request['css_effect'] ?? ($base['css_effect'] ?? 'none'))) ?: 'none',
            'background' => sanitize_text_field((string)($request['background'] ?? ($base['background'] ?? ''))),
            'title_font_size' => max(20, min(64, absint($request['title_font_size'] ?? ($base['title_font_size'] ?? 40)))),
            'description_font_size' => max(11, min(32, absint($request['description_font_size'] ?? ($base['description_font_size'] ?? 15)))),
            'intro_font_size' => max(11, min(32, absint($request['intro_font_size'] ?? ($base['intro_font_size'] ?? 15)))),
            'logo_width' => max(56, min(220, absint($request['logo_width'] ?? ($base['logo_width'] ?? 104)))),
        ]);
    }

    public static function validate_request(array $request) {
        $type = sanitize_key((string)($request['bio_type'] ?? 'bio'));
        if ($type !== 'bio') {
            return new WP_Error('linkix_bio_invalid_type', __('Please choose a valid page type.', 'arnsmart-url-manager'));
        }
        $title = trim((string)($request['title'] ?? ''));
        if ($title === '') {
            return new WP_Error('linkix_bio_missing_title', __('Please enter a title.', 'arnsmart-url-manager'));
        }
        $image_url = trim((string)($request['image_url'] ?? ''));
        if ($image_url !== '' && !wp_http_validate_url($image_url)) {
            return new WP_Error('linkix_bio_invalid_image', __('Please enter a valid image or logo URL.', 'arnsmart-url-manager'));
        }
        $buttons = self::parse_lines(self::raw_request_value($request, 'buttons_text', ''), 'button');
        $socials = self::parse_lines(self::raw_request_value($request, 'socials_text', ''), 'social');
        if ($type === 'bio' && empty($buttons) && empty($socials) && trim((string)($request['intro_text'] ?? '')) === '') {
            return new WP_Error('linkix_bio_empty', __('Please add at least intro text, one button, or one social link.', 'arnsmart-url-manager'));
        }
        return true;
    }

    public static function save(array $request) {
        $valid = self::validate_request($request);
        if (is_wp_error($valid)) return $valid;

        $id = absint($request['bio_id'] ?? 0);
        if ($id <= 0) {
            $existing_items = Linkix_Bio_Pages_Repository::all();
            if (!empty($existing_items[0]['id'])) {
                $id = (int) $existing_items[0]['id'];
            }
        }
        $title = sanitize_text_field((string)($request['title'] ?? ''));
        $slug = self::unique_slug((string)($request['slug'] ?? ''), $title, $id);
        $row = [
            'title' => $title,
            'type' => 'bio',
            'slug' => $slug,
            'description' => sanitize_textarea_field((string)($request['description'] ?? '')),
            'intro_text' => sanitize_textarea_field((string)($request['intro_text'] ?? '')),
            'buttons' => self::parse_lines(self::raw_request_value($request, 'buttons_text', ''), 'button'),
            'socials' => self::parse_lines(self::raw_request_value($request, 'socials_text', ''), 'social'),
            'theme' => 'custom',
            'image_url' => esc_url_raw((string)($request['image_url'] ?? '')),
            'primary_color' => sanitize_hex_color((string)($request['primary_color'] ?? '#6c63ff')) ?: '#6c63ff',
            'button_color' => sanitize_hex_color((string)($request['button_color'] ?? '')) ?: (sanitize_hex_color((string)($request['primary_color'] ?? '#6c63ff')) ?: '#6c63ff'),
            'text_color' => sanitize_hex_color((string)($request['text_color'] ?? '')) ?: '#ffffff',
            'background_mode' => in_array((string)($request['background_mode'] ?? 'solid'), ['solid', 'gradient'], true) ? (string)($request['background_mode'] ?? 'solid') : 'solid',
            'bg_color_1' => sanitize_hex_color((string)($request['bg_color_1'] ?? '')) ?: '#0b1024',
            'bg_color_2' => sanitize_hex_color((string)($request['bg_color_2'] ?? '')) ?: '#1f2940',
            'google_font' => sanitize_text_field((string)($request['google_font'] ?? 'System')) ?: 'System',
            'css_effect' => sanitize_key((string)($request['css_effect'] ?? 'none')) ?: 'none',
            'background' => sanitize_text_field((string)($request['background'] ?? '')), 
            'title_font_size' => max(20, min(64, absint($request['title_font_size'] ?? 40))),
            'description_font_size' => max(11, min(32, absint($request['description_font_size'] ?? 15))),
            'intro_font_size' => max(11, min(32, absint($request['intro_font_size'] ?? 15))),
            'logo_width' => max(56, min(220, absint($request['logo_width'] ?? 104))),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];
        if ($existing = Linkix_Bio_Pages_Repository::get($id)) {
            $row['created_at'] = (string)($existing['created_at'] ?? current_time('mysql'));
            $saved = Linkix_Bio_Pages_Repository::update($id, array_merge($existing, $row));
        } else {
            $saved = Linkix_Bio_Pages_Repository::create($row);
        }
        self::sync_qr_record((int)$saved['id'], (string)$saved['slug']);
        return $saved;
    }

    public static function delete($id) {
        $row = Linkix_Bio_Pages_Repository::get($id);
        if ($row) {
            self::delete_qr_files((int)$row['id'], (string)$row['slug']);
        }
        return Linkix_Bio_Pages_Repository::delete($id);
    }

    public static function effective_theme(array $row) {
        $theme = sanitize_key((string)($row['theme'] ?? 'custom'));
        return $theme === 'dark' ? 'dark' : 'custom';
    }

    protected static function qr_bundle($id, $slug, $size = null) {
        $size = class_exists('Linkix_Shortlinks_Qr_Engine') ? Linkix_Shortlinks_Qr_Engine::normalized_size($size ?: 512) : max(120, min(1200, (int)($size ?: 512)));
        $safe_slug = sanitize_title((string)$slug);
        if ($safe_slug === '') $safe_slug = 'bio-page';
        $uploads = wp_upload_dir();
        $base_dir = trailingslashit($uploads['basedir']) . 'linkix/qr/bio-pages';
        $base_url = trailingslashit($uploads['baseurl']) . 'linkix/qr/bio-pages';
        wp_mkdir_p($base_dir);
        $base = (int)$id . '-' . $safe_slug . '-' . $size;
        return [
            'size' => $size,
            'png_file' => trailingslashit($base_dir) . $base . '.png',
            'png_url' => trailingslashit($base_url) . $base . '.png',
        ];
    }

    protected static function delete_qr_files($id, $slug) {
        $bundle = self::qr_bundle($id, $slug, 240);
        foreach (['png_file'] as $key) {
            if (!empty($bundle[$key]) && file_exists($bundle[$key])) Linkix_Security::delete_file((string) $bundle[$key]);
        }
    }

    protected static function sync_qr_record($id, $slug, $size = 240) {
        if (!class_exists('Linkix_Shortlinks_Qr_Engine')) return;
        $bundle = self::qr_bundle($id, $slug, $size);
        $target = add_query_arg('src', 'qr', self::public_url($slug));
        $png = Linkix_Shortlinks_Qr_Engine::png_binary_for_text($target, $bundle['size']);
        if (!is_wp_error($png) && is_string($png) && strlen($png) > 32) {
            Linkix_Shortlinks_Qr_Engine::persist_png_contents($bundle['png_file'], $png);
        }
    }

    public static function qr_preview(array $row, $size = 240) {
        $bundle = self::qr_bundle((int)($row['id'] ?? 0), (string)($row['slug'] ?? ''), $size);
        if (!file_exists($bundle['png_file']) && !empty($row['id']) && !empty($row['slug'])) {
            self::sync_qr_record((int)$row['id'], (string)$row['slug'], $size);
        }
        return [
            'png' => file_exists($bundle['png_file']) ? $bundle['png_url'] : '',
            'png_download' => file_exists($bundle['png_file']) ? $bundle['png_url'] : '',
        ];
    }

    public static function increment_view($id) {
        Linkix_Bio_Pages_Repository::increment_counter($id, 'view_count');
    }

    public static function increment_click($id) {
        Linkix_Bio_Pages_Repository::increment_counter($id, 'click_count');
    }
}

