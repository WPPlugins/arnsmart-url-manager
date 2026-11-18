<?php
if (!defined('ABSPATH')) exit;

class Linkix_Admin_Bio_Pages_Page {
    /** A failed save keeps its notice and submitted fields here for render(). */
    private static $notice_type = '';
    private static $notice_message = '';
    private static $submitted_data = [];

    /**
     * Saves and deletes run on the screen's load hook, before any output, so the redirect
     * after a successful save or delete works.
     */
    /**
     * The Bio form for the save and the live preview, each field read once: post_array() runs every
     * field through sanitize_text_field(), which joined the lines of the description and intro text.
     * The multi-line fields keep their lines; buttons and socials are read as sent and parsed and
     * sanitized line by line in Linkix_Bio_Pages_Service (unslashed once, so a "\" in a label stays).
     */
    public static function request_data(): array {
        $post = class_exists('Linkix_Security') ? Linkix_Security::post_array() : [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Read only; the callers verify the nonce before anything is saved.
        foreach (['description', 'intro_text'] as $key) {
            if (isset($_POST[$key]) && is_string($_POST[$key])) {
                $post[$key] = sanitize_textarea_field(wp_unslash($_POST[$key]));
            }
        }
        foreach (['buttons_text', 'socials_text'] as $raw_key) {
            if (isset($_POST[$raw_key]) && is_string($_POST[$raw_key])) {
                $post[$raw_key] = wp_unslash($_POST[$raw_key]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in service layer.
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return $post;
    }

    public static function handle_post() {
        if (!current_user_can('manage_options')) return;

        $post = self::request_data();
        // Only the exact button values run an action; Delete takes the nonce of its own row.
        $action = Linkix_Security::allowed_action($post['linkix_bio_action'] ?? '', ['save', 'delete'], '');
        if ($action === '') return;
        $id = absint($post['bio_id'] ?? 0);
        check_admin_referer($action === 'delete' ? 'linkix_bio_delete_' . $id : 'linkix_bio_save', 'linkix_bio_nonce');

        if ($action === 'save') {
            $result = Linkix_Bio_Pages_Service::save($post);
            if (is_wp_error($result)) {
                self::$notice_type = 'error';
                self::$notice_message = $result->get_error_message();
                self::$submitted_data = $post;
                return;
            }
            Linkix_Admin_Request::flash_notice(!empty($post['bio_id']) ? __('Bio page updated.', 'arnsmart-url-manager') : __('Bio page saved.', 'arnsmart-url-manager'));
            $redirect = add_query_arg(['page' => 'linkix-bio-pages', 'bio_id' => (int) ($result['id'] ?? 0)], admin_url('admin.php'));
            wp_safe_redirect($redirect);
            exit;
        }
        if ($action === 'delete') {
            if ($id > 0) {
                Linkix_Bio_Pages_Service::delete($id);
                Linkix_Admin_Request::flash_notice(__('Bio page deleted.', 'arnsmart-url-manager'));
                $redirect = add_query_arg(['page' => 'linkix-bio-pages'], admin_url('admin.php'));
                wp_safe_redirect($redirect);
                exit;
            }
        }
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;

        $notice_type = self::$notice_type;
        $notice_message = self::$notice_message;
        $submitted_data = self::$submitted_data;
        $get = class_exists('Linkix_Security') ? Linkix_Security::get_array() : [];

        if (!empty($get['linkix_bio_preview']) && current_user_can('manage_options')) {
            $preview_id = absint($get['bio_id'] ?? 0);
            $row = $preview_id > 0 ? Linkix_Bio_Pages_Repository::get($preview_id) : null;
            if ($row) {
                Linkix_Bio_Pages_Resolver::render_saved_preview($row);
            }
            Linkix_Bio_Pages_Resolver::render_saved_preview([]);
        }

        $items = Linkix_Bio_Pages_Repository::all();
        $edit_id = absint($get['bio_id'] ?? 0);
        $editing = $edit_id > 0 ? Linkix_Bio_Pages_Repository::get($edit_id) : null;
        if (!$editing && !empty($items[0])) {
            $editing = $items[0];
        }
        if (!empty($submitted_data) && $notice_type === 'error') {
            $editing = [
                'id' => absint($submitted_data['bio_id'] ?? 0),
                'type' => sanitize_key((string)($submitted_data['bio_type'] ?? 'bio')),
                'title' => (string)($submitted_data['title'] ?? ''),
                'slug' => (string)($submitted_data['slug'] ?? ''),
                'description' => (string)($submitted_data['description'] ?? ''),
                'intro_text' => (string)($submitted_data['intro_text'] ?? ''),
                'theme' => 'custom',
                'image_url' => (string)($submitted_data['image_url'] ?? ''),
                'primary_color' => (string)($submitted_data['primary_color'] ?? '#6c63ff'),
                'button_color' => (string)($submitted_data['button_color'] ?? '#6c63ff'),
                'text_color' => (string)($submitted_data['text_color'] ?? '#ffffff'),
                'background_mode' => (string)($submitted_data['background_mode'] ?? 'solid'),
                'bg_color_1' => (string)($submitted_data['bg_color_1'] ?? '#0b1024'),
                'bg_color_2' => (string)($submitted_data['bg_color_2'] ?? '#1f2940'),
                'google_font' => (string)($submitted_data['google_font'] ?? 'Inter'),
                'css_effect' => (string)($submitted_data['css_effect'] ?? 'none'),
                'background' => (string)($submitted_data['background'] ?? ''),
                'title_font_size' => (int)($submitted_data['title_font_size'] ?? 40),
                'description_font_size' => (int)($submitted_data['description_font_size'] ?? 15),
                'intro_font_size' => (int)($submitted_data['intro_font_size'] ?? 15),
                'logo_width' => (int)($submitted_data['logo_width'] ?? 104),
                'redirect_url' => (string)($submitted_data['redirect_url'] ?? ''),
                'countdown' => (int)($submitted_data['countdown'] ?? 3),
                'cta_label' => (string)($submitted_data['cta_label'] ?? ''),
                'skip_label' => (string)($submitted_data['skip_label'] ?? ''),
                'buttons' => [],
                'socials' => [],
                '_buttons_text' => (string)($submitted_data['buttons_text'] ?? ''),
                '_socials_text' => (string)($submitted_data['socials_text'] ?? ''),
            ];
        }

        Linkix_Admin_Layout::page_header(
            __('Bio Page', 'arnsmart-url-manager'),
            __('Set up a single public bio page with links, socials, and QR support.', 'arnsmart-url-manager')
        );

        $cards = [
            __('Page', 'arnsmart-url-manager') => count($items),
            __('Total Views', 'arnsmart-url-manager') => array_sum(array_map(static function($row){ return (int)($row['view_count'] ?? 0); }, $items)),
            __('Total Clicks', 'arnsmart-url-manager') => array_sum(array_map(static function($row){ return (int)($row['click_count'] ?? 0); }, $items)),
        ];
        Linkix_Admin_UI::render_cards($cards);

        $buttons_text = '';
        if (!empty($editing['buttons']) && is_array($editing['buttons'])) {
            foreach ($editing['buttons'] as $button) {
                $buttons_text .= trim((string)($button['label'] ?? '')) . ' | ' . trim((string)($button['url'] ?? '')) . "
";
            }
        }
        if (!empty($editing['_buttons_text'])) $buttons_text = (string)$editing['_buttons_text'];
        $socials_text = '';
        if (!empty($editing['socials']) && is_array($editing['socials'])) {
            foreach ($editing['socials'] as $social) {
                $socials_text .= trim((string)($social['platform'] ?? '')) . ' | ' . trim((string)($social['url'] ?? '')) . "
";
            }
        }
        if (!empty($editing['_socials_text'])) $socials_text = (string)$editing['_socials_text'];

        $preview_id = absint($editing['id'] ?? 0);
        $public_preview_url = $preview_id > 0
            ? add_query_arg(['linkix_preview' => 'bio', 'preview_type' => 'bio', 'bio_id' => $preview_id], home_url('/'))
            : add_query_arg(['linkix_preview' => 'bio', 'preview_type' => 'bio'], home_url('/'));
        $saved_public_url = !empty($editing['slug']) ? Linkix_Bio_Pages_Service::public_url((string)($editing['slug'] ?? '')) : '';
        $preview_iframe_url = add_query_arg(['page' => 'linkix-bio-pages', 'linkix_bio_preview' => 1, 'bio_id' => $preview_id], admin_url('admin.php'));
        $font_options = ['System', 'Inter', 'Roboto', 'Open Sans', 'Lato', 'Poppins'];
        $font_options = array_values(array_filter(array_unique($font_options)));
        
        echo '<div class="linkix-grid linkix-smart-app-grid">';
        echo '<div class="linkix-panel">';
        echo '<div class="linkix-smart-intro"><p><strong>' . esc_html__('Bio Page', 'arnsmart-url-manager') . ':</strong> ' . esc_html__('Create one clean public bio page for your profile and important links.', 'arnsmart-url-manager') . '</p><p class="linkix-smart-note">' . esc_html__('Use the tabs below to manage identity details, links, and visual settings.', 'arnsmart-url-manager') . '</p></div>';
        echo '<div class="linkix-bio-preview-actions">';
        echo '<a class="button button-secondary" target="_blank" href="' . esc_url($public_preview_url) . '">' . esc_html__('Open public preview', 'arnsmart-url-manager') . '</a>';
        echo '</div>';
        $flashed = $notice_message === '' ? Linkix_Admin_Request::take_notice() : null;
        if ($flashed) {
            $notice_type = $flashed['type'];
            $notice_message = $flashed['message'];
        }
        if ($notice_message !== '') {
            echo '<div class="notice notice-' . esc_attr($notice_type === 'error' ? 'error' : 'success') . ' inline linkix-smart-inline-notice"><p>' . esc_html($notice_message) . '</p></div>';
        }
        echo '<div class="linkix-smart-form-head"><h2>' . esc_html($editing ? __('Edit Bio Page', 'arnsmart-url-manager') : __('Set Up Bio Page', 'arnsmart-url-manager')) . '</h2></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=linkix-bio-pages')) . '" class="linkix-smart-app-form linkix-bio-form" data-linkix-bio-preview-form>';
        wp_nonce_field('linkix_bio_save', 'linkix_bio_nonce');
        echo '<input type="hidden" name="linkix_bio_action" value="save" />';
        echo '<input type="hidden" name="bio_id" value="' . esc_attr((string)($editing['id'] ?? '')) . '" />';

        echo '<div class="linkix-bio-tabs" data-linkix-tabs>';
        echo '<div class="linkix-bio-tabs__nav" role="tablist" aria-label="' . esc_attr__('Bio page sections', 'arnsmart-url-manager') . '">';
        echo '<button type="button" class="linkix-bio-tabs__button is-active" data-tab="general">🧾 ' . esc_html__('General', 'arnsmart-url-manager') . '</button>';
        echo '<button type="button" class="linkix-bio-tabs__button" data-tab="buttons">🔗 ' . esc_html__('Buttons & Social', 'arnsmart-url-manager') . '</button>';
        echo '<button type="button" class="linkix-bio-tabs__button" data-tab="visual">🎨 ' . esc_html__('Visual Settings', 'arnsmart-url-manager') . '</button>';
        echo '</div>';

        echo '<div class="linkix-bio-tabs__panel is-active" data-panel="general">';
        echo '<div class="linkix-settings-card__grid">';
        echo '<label><span>' . esc_html__('Page type', 'arnsmart-url-manager') . '</span><select name="bio_type"><option value="bio" ' . selected((string)($editing['type'] ?? 'bio'), 'bio', false) . '>' . esc_html__('Bio Page', 'arnsmart-url-manager') . '</option></select></label>';
        echo '<label><span>' . esc_html__('Title', 'arnsmart-url-manager') . '</span><input type="text" name="title" value="' . esc_attr((string)($editing['title'] ?? '')) . '" placeholder="ARN Smart" /></label>';
        echo '<label><span>' . esc_html__('Slug', 'arnsmart-url-manager') . '</span><input type="text" name="slug" value="' . esc_attr((string)($editing['slug'] ?? '')) . '" placeholder="arnsmart" /></label>';
        echo '<label class="linkix-settings-card__full"><span>' . esc_html__('Description', 'arnsmart-url-manager') . '</span><textarea name="description" rows="3">' . esc_textarea((string)($editing['description'] ?? '')) . '</textarea></label>';
        echo '<label class="linkix-settings-card__full"><span>' . esc_html__('Intro text', 'arnsmart-url-manager') . '</span><textarea name="intro_text" rows="4" placeholder="Welcome to our links">' . esc_textarea((string)($editing['intro_text'] ?? '')) . '</textarea></label>';
        echo '<label class="linkix-settings-card__full"><span>' . esc_html__('Image or logo URL', 'arnsmart-url-manager') . '</span><div class="linkix-bio-media-row"><input type="url" class="linkix-bio-media-input" name="image_url" value="' . esc_attr((string)($editing['image_url'] ?? '')) . '" placeholder="https://example.com/logo.png" /><button type="button" class="button button-secondary linkix-media-pick">' . esc_html__('Choose image', 'arnsmart-url-manager') . '</button></div></label>';
        echo '</div>';
        echo '</div>';

        echo '<div class="linkix-bio-tabs__panel" data-panel="buttons">';
        echo '<div class="linkix-settings-card__grid">';
        echo '<label class="linkix-settings-card__full"><span>' . esc_html__('Buttons', 'arnsmart-url-manager') . '</span><textarea name="buttons_text" rows="7" placeholder="Shop | https://example.com/shop
WhatsApp | https://wa.me/90555">' . esc_textarea($buttons_text) . '</textarea><small>' . esc_html__('One button per line: Label | URL', 'arnsmart-url-manager') . '</small></label>';
        echo '<label class="linkix-settings-card__full"><span>' . esc_html__('Social links', 'arnsmart-url-manager') . '</span><textarea name="socials_text" rows="6" placeholder="Instagram | https://instagram.com/arnsmart
X | https://x.com/arnsmart">' . esc_textarea($socials_text) . '</textarea><small>' . esc_html__('One social link per line: Platform | URL', 'arnsmart-url-manager') . '</small></label>';
        echo '</div>';
        echo '</div>';

                echo '<div class="linkix-bio-tabs__panel" data-panel="visual">';
        echo '<div class="linkix-settings-card__grid">';
        echo '<label><span>' . esc_html__('Primary color', 'arnsmart-url-manager') . '</span><input type="color" name="primary_color" value="' . esc_attr((string)($editing['primary_color'] ?? '#6c63ff')) . '" /></label>';
        echo '<label><span>' . esc_html__('Button color', 'arnsmart-url-manager') . '</span><input type="color" name="button_color" value="' . esc_attr((string)($editing['button_color'] ?? ($editing['primary_color'] ?? '#6c63ff'))) . '" /></label>';
        echo '<label><span>' . esc_html__('Text color', 'arnsmart-url-manager') . '</span><input type="color" name="text_color" value="' . esc_attr((string)($editing['text_color'] ?? '#ffffff')) . '" /></label>';
        echo '<label><span>' . esc_html__('Background mode', 'arnsmart-url-manager') . '</span><select name="background_mode" data-linkix-bg-mode><option value="solid" ' . selected((string)($editing['background_mode'] ?? 'solid'), 'solid', false) . '>' . esc_html__('Solid', 'arnsmart-url-manager') . '</option><option value="gradient" ' . selected((string)($editing['background_mode'] ?? ''), 'gradient', false) . '>' . esc_html__('Gradient', 'arnsmart-url-manager') . '</option></select></label>';
        echo '<label><span>' . esc_html__('Background color 1', 'arnsmart-url-manager') . '</span><input type="color" name="bg_color_1" value="' . esc_attr((string)($editing['bg_color_1'] ?? '#0b1024')) . '" /></label>';
        echo '<label class="linkix-bio-bg-color-2"><span>' . esc_html__('Background color 2', 'arnsmart-url-manager') . '</span><input type="color" name="bg_color_2" value="' . esc_attr((string)($editing['bg_color_2'] ?? '#1f2940')) . '" /></label>';
        echo '<label><span>' . esc_html__('Font family', 'arnsmart-url-manager') . '</span><select name="google_font">';
        foreach ($font_options as $font_option) {
            echo '<option value="' . esc_attr($font_option) . '" ' . selected((string)($editing['google_font'] ?? 'System'), $font_option, false) . '>' . esc_html($font_option) . '</option>';
        }
        echo '</select></label>';
        echo '<label><span>' . esc_html__('Effect', 'arnsmart-url-manager') . '</span><select name="css_effect">'
            . '<option value="none" ' . selected((string)($editing['css_effect'] ?? 'none'), 'none', false) . '>' . esc_html__('None', 'arnsmart-url-manager') . '</option>'
            . '<option value="fade" ' . selected((string)($editing['css_effect'] ?? ''), 'fade', false) . '>' . esc_html__('Fade', 'arnsmart-url-manager') . '</option>'
            . '<option value="side-fade" ' . selected((string)($editing['css_effect'] ?? ''), 'side-fade', false) . '>' . esc_html__('Side fade', 'arnsmart-url-manager') . '</option>'
            . '<option value="up-fade" ' . selected((string)($editing['css_effect'] ?? ''), 'up-fade', false) . '>' . esc_html__('Up fade', 'arnsmart-url-manager') . '</option>'
            . '<option value="glow" ' . selected((string)($editing['css_effect'] ?? ''), 'glow', false) . '>' . esc_html__('Glow', 'arnsmart-url-manager') . '</option>'
            . '<option value="heart" ' . selected((string)($editing['css_effect'] ?? ''), 'heart', false) . '>' . esc_html__('Heart', 'arnsmart-url-manager') . '</option>'
            . '</select></label>';
        echo '<label class="linkix-settings-card__full"><span>' . esc_html__('Custom background CSS (optional)', 'arnsmart-url-manager') . '</span><input type="text" name="background" value="' . esc_attr((string)($editing['background'] ?? '')) . '" placeholder="linear-gradient(180deg, #0b1024 0%, #1f2940 100%)" /></label>';
        echo '<label><span>' . esc_html__('Title font size', 'arnsmart-url-manager') . '</span><input type="number" min="20" max="64" step="1" name="title_font_size" value="' . esc_attr((string)($editing['title_font_size'] ?? 40)) . '" /></label>';
        echo '<label><span>' . esc_html__('Description font size', 'arnsmart-url-manager') . '</span><input type="number" min="11" max="32" step="1" name="description_font_size" value="' . esc_attr((string)($editing['description_font_size'] ?? 15)) . '" /></label>';
        echo '<label><span>' . esc_html__('Intro text font size', 'arnsmart-url-manager') . '</span><input type="number" min="11" max="32" step="1" name="intro_font_size" value="' . esc_attr((string)($editing['intro_font_size'] ?? 15)) . '" /></label>';
        echo '<label><span>' . esc_html__('Logo width', 'arnsmart-url-manager') . '</span><input type="number" min="56" max="220" step="1" name="logo_width" value="' . esc_attr((string)($editing['logo_width'] ?? 104)) . '" /></label>';
        echo '</div>';
        echo '<p class="description linkix-smart-helper">' . esc_html__('Each bio page keeps its own colors, font, and effect. Use solid or gradient background colors, or override them with custom CSS when needed.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';

        echo '</div>';
        echo '<p class="description linkix-smart-helper">' . esc_html__('Create one editable bio page with basic link blocks and QR support.', 'arnsmart-url-manager') . '</p>';
        echo '<div class="linkix-bio-form__footer"><button class="button button-primary" type="submit">' . esc_html($editing ? __('Update Bio Page', 'arnsmart-url-manager') : __('Save Bio Page', 'arnsmart-url-manager')) . '</button></div>';
        echo '</form></div>';
        echo '<div class="linkix-panel linkix-bio-side-panel">';
        echo '<h2>' . esc_html__('Preview', 'arnsmart-url-manager') . '</h2>';
        echo '<p class="linkix-smart-note">' . esc_html__('A live phone-style preview of the saved bio page. Save changes, then refresh the preview if needed.', 'arnsmart-url-manager') . '</p>';
        echo '<div class="linkix-bio-device">';
        echo '<img class="linkix-bio-device__frame" src="' . esc_url(plugins_url('assets/images/telephone-mockup.png', LINKIX_FILE)) . '" alt="' . esc_attr__('Phone mockup', 'arnsmart-url-manager') . '" />';
        echo '<div class="linkix-bio-device__screen">';
        echo '<iframe title="' . esc_attr__('Bio page preview', 'arnsmart-url-manager') . '" src="' . esc_url($preview_iframe_url) . '" loading="lazy"></iframe>';
        echo '</div></div>';
        if ($saved_public_url !== '') {
            echo '<div class="linkix-smart-link-box"><div class="linkix-smart-link-box__head"><span>' . esc_html__('Public URL', 'arnsmart-url-manager') . '</span><button type="button" class="button button-secondary linkix-copy-direct" data-copy="' . esc_attr($saved_public_url) . '">' . esc_html__('Copy', 'arnsmart-url-manager') . '</button></div><code>' . esc_html($saved_public_url) . '</code></div>';
        }
        echo '<div class="linkix-panel linkix-panel--spaced"><h2>' . esc_html__('Library', 'arnsmart-url-manager') . '</h2>';
        if (empty($items)) {
            echo '<div class="linkix-empty-state"><p><strong>' . esc_html__('Bio page not configured yet.', 'arnsmart-url-manager') . '</strong></p><p>' . esc_html__('Set up your bio page from the form on the left.', 'arnsmart-url-manager') . '</p></div>';
        } else {
            echo '<div class="linkix-stacked-list">';
            foreach ($items as $row) {
                $public_url = Linkix_Bio_Pages_Service::public_url((string)$row['slug']);
                $qr_preview = Linkix_Bio_Pages_Service::qr_preview($row, 180);
                echo '<article class="linkix-list-card linkix-smart-card">';
                echo '<div class="linkix-smart-card__top">';
                echo '<div class="linkix-smart-meta-chip"><span class="linkix-smart-meta-chip__label">' . esc_html__('Type', 'arnsmart-url-manager') . '</span><strong>' . esc_html(ucfirst((string)($row['type'] ?? 'bio'))) . '</strong></div>';
                echo '<div class="linkix-smart-meta-chip"><span class="linkix-smart-meta-chip__label">' . esc_html__('Views', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string)((int)($row['view_count'] ?? 0))) . '</strong></div>';
                echo '<div class="linkix-smart-meta-chip"><span class="linkix-smart-meta-chip__label">' . esc_html__('Clicks', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string)((int)($row['click_count'] ?? 0))) . '</strong></div>';
                echo '</div>';
                echo '<div class="linkix-smart-card__body">';
                echo '<div class="linkix-smart-card__main">';
                echo '<div class="linkix-smart-card__identity">';
                if (!empty($qr_preview['png'])) {
                    echo '<div class="linkix-smart-card__qr"><img src="' . esc_url((string)$qr_preview['png']) . '" alt="' . esc_attr__('QR code preview', 'arnsmart-url-manager') . '" /></div>';
                }
                echo '<div class="linkix-smart-card__title-block"><strong>' . esc_html((string)$row['title']) . '</strong><p>' . esc_html((string)($row['description'] ?: __('Bio page destination.', 'arnsmart-url-manager'))) . '</p></div>';
                echo '</div>';
                echo '<div class="linkix-smart-links">';
                echo '<div class="linkix-smart-link-box"><div class="linkix-smart-link-box__head"><span>' . esc_html__('Public URL', 'arnsmart-url-manager') . '</span><button type="button" class="button button-secondary linkix-copy-direct" data-copy="' . esc_attr($public_url) . '">' . esc_html__('Copy', 'arnsmart-url-manager') . '</button></div><code>' . esc_html($public_url) . '</code></div>';
                echo '<div class="linkix-smart-link-box"><div class="linkix-smart-link-box__head"><span>' . esc_html__('Visual', 'arnsmart-url-manager') . '</span></div><code>' . esc_html((string)($row['google_font'] ?? 'System')) . ' · ' . esc_html((string)($row['css_effect'] ?? 'none')) . ' · T ' . esc_html((string)($row['title_font_size'] ?? 40)) . 'px · D ' . esc_html((string)($row['description_font_size'] ?? 15)) . 'px · I ' . esc_html((string)($row['intro_font_size'] ?? 15)) . 'px · L ' . esc_html((string)($row['logo_width'] ?? 104)) . 'px</code></div>';
                echo '</div></div></div>';
                echo '<div class="linkix-smart-card__actions">';
                echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-bio-pages&bio_id=' . (int)$row['id'])) . '">' . esc_html__('Edit', 'arnsmart-url-manager') . '</a>';
                echo '<a class="button" target="_blank" href="' . esc_url($public_url) . '">' . esc_html__('Open', 'arnsmart-url-manager') . '</a>';
                if (!empty($qr_preview['png_download'])) {
                    echo '<a class="button button-secondary" target="_blank" href="' . esc_url((string)$qr_preview['png_download']) . '">' . esc_html__('QR PNG', 'arnsmart-url-manager') . '</a>';
                }
                echo '<form method="post" class="linkix-smart-delete-form" data-confirm="' . esc_attr(__('Delete this Bio Page?', 'arnsmart-url-manager')) . '">';
                wp_nonce_field('linkix_bio_delete_' . (int) $row['id'], 'linkix_bio_nonce');
                echo '<input type="hidden" name="linkix_bio_action" value="delete" /><input type="hidden" name="bio_id" value="' . esc_attr((string)$row['id']) . '" />';
                echo '<button type="submit" class="button-link-delete">' . esc_html__('Delete', 'arnsmart-url-manager') . '</button>';
                echo '</form></div></article>';
            }
            echo '</div>';
        }
        echo '</div>';
        echo '</div></div>';
        Linkix_Admin_Layout::page_footer();
    }
}
