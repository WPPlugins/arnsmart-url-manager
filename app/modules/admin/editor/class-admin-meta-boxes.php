<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

class Linkix_Admin_Meta_Boxes {
    public static function supported_post_types() {
        return get_post_types(['public' => true], 'names');
    }

    public static function row_actions($actions, $post) {
        if (!in_array($post->post_type, self::supported_post_types(), true)) {
            return $actions;
        }
        if (!current_user_can('edit_post', $post->ID)) {
            return $actions;
        }
        $existing = Linkix_Shortlinks_Repository::get_by_object($post->ID, $post->post_type);
        if ($existing) {
            $actions['linkix_shortlink'] = '<a href="' . esc_url(Linkix_Shortlinks_Service::short_url($existing->slug)) . '" target="_blank">' . esc_html__('Short Link', 'arnsmart-url-manager') . '</a>';
        } else {
            $actions['linkix_shortlink'] = '<a href="#" class="linkix-create-shortlink" data-post-id="'.esc_attr($post->ID).'">' . esc_html__('Create Short Link', 'arnsmart-url-manager') . '</a>';
        }
        return $actions;
    }

    public static function meta_boxes() {
        foreach (self::supported_post_types() as $pt) {
            add_meta_box('linkix-url-panel', __('Linkix URL Panel', 'arnsmart-url-manager'), [__CLASS__, 'render_meta_box'], $pt, 'side', 'high');
            add_meta_box('linkix-smart-url-advisor', __('Smart URL Advisor', 'arnsmart-url-manager'), [__CLASS__, 'render_advisor_meta_box'], $pt, 'side', 'default');
        }
    }

    public static function render_meta_box($post) {
        $short = Linkix_Shortlinks_Service::panel_data($post->ID);
        if (is_wp_error($short)) {
            echo '<p>' . esc_html__('Panel unavailable.', 'arnsmart-url-manager') . '</p>';
            return;
        }
        $row = $short['row'];
        $short_url = $row ? Linkix_Shortlinks_Service::short_url($row->slug) : '';
        $main_url = (string) ($short['main_url'] ?? get_permalink($post->ID));

        echo '<div class="linkix-panel linkix-metabox" data-post-id="'.esc_attr($post->ID).'">';
        echo '<p><strong>' . esc_html__('Main URL', 'arnsmart-url-manager') . '</strong><br><input type="text" readonly class="widefat linkix-main-url" value="'.esc_attr($main_url).'" /></p>';

        if ($row) {
            echo '<p><strong>' . esc_html__('Short Link', 'arnsmart-url-manager') . '</strong><br><input type="text" readonly class="widefat linkix-short-url" value="'.esc_attr($short_url).'" /></p>';
            echo '<p class="linkix-actions">';
            echo '<button type="button" class="button button-secondary linkix-copy-shortlink">' . esc_html__('Copy', 'arnsmart-url-manager') . '</button> ';
            echo '<a class="button button-secondary" target="_blank" href="'.esc_url($short_url).'">' . esc_html__('Open', 'arnsmart-url-manager') . '</a> ';
            echo '<button type="button" class="button linkix-regenerate-shortlink" data-post-id="'.esc_attr($post->ID).'">' . esc_html__('Regenerate', 'arnsmart-url-manager') . '</button>';
            echo '</p>';

            if (class_exists('Linkix_Shortlinks_Qr_Engine') && Linkix_Shortlinks_Qr_Engine::is_enabled()) {
                // The panel shows the QR file of the "Default QR size", the one the downloads and the QR tools use.
                $qr_size = Linkix_Shortlinks_Qr_Engine::default_size();
                $qr_preview = Linkix_Shortlinks_Qr_Engine::preview_data($short_url, $qr_size, (int) ($row->id ?? 0), (string) ($row->slug ?? ''));
                echo '<div class="linkix-metabox-qr">';
                echo '<p><strong>' . esc_html__('QR Preview', 'arnsmart-url-manager') . '</strong></p>';
                if (!empty($qr_preview['png'])) {
                    echo '<p><img src="'.esc_url($qr_preview['png']).'" alt="'.esc_attr__('QR code preview', 'arnsmart-url-manager').'" class="linkix-metabox-qr__image" /></p>';
                } else {
                    // "Generate QR output automatically" is off and no download has drawn the QR yet.
                    echo '<p class="description">' . esc_html__('QR not generated yet', 'arnsmart-url-manager') . '</p>';
                }
                echo '</div>';
            }
        } else {
            echo '<p>' . esc_html__('No short link created yet.', 'arnsmart-url-manager') . '</p>';
            echo '<p><button type="button" class="button button-primary linkix-create-shortlink" data-post-id="'.esc_attr($post->ID).'">' . esc_html__('Create Short Link', 'arnsmart-url-manager') . '</button></p>';
        }

        // Hidden message bar that admin.js showMessage() writes to (copy result, AJAX errors).
        echo '<div class="linkix-message"></div>';
        echo '</div>';
    }

    public static function render_advisor_meta_box($post) {
        $title = get_the_title($post);
        $path = trim((string) wp_parse_url((string) get_permalink($post), PHP_URL_PATH), '/');
        $result = Linkix_Advisor_Service::analyze([
            'post_id' => $post->ID,
            'post_type' => $post->post_type,
            'title' => $title,
            'path' => $path,
        ]);
        echo '<div class="linkix-panel linkix-advisor-box">';
        echo '<p><strong>' . esc_html__('Suggested path', 'arnsmart-url-manager') . '</strong><br><code>' . esc_html((string) ($result['normalized_path'] ?? $path)) . '</code></p>';
        echo '<p><strong>' . esc_html__('Readability', 'arnsmart-url-manager') . '</strong>: ' . esc_html((string) (($result['readability']['label'] ?? ''))) . ' (' . esc_html((string) (($result['readability']['value'] ?? '0'))) . ')</p>';
        echo '<p><strong>' . esc_html__('Alignment', 'arnsmart-url-manager') . '</strong>: ' . esc_html((string) (($result['title_alignment']['label'] ?? ''))) . '</p>';
        echo '</div>';
    }
}
