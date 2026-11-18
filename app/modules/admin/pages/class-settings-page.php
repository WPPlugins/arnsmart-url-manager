<?php
if (!defined('ABSPATH')) exit;

class Linkix_Admin_Settings_Page {
    private static function post_data(): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified before settings are saved.
        return class_exists('Linkix_Security') ? Linkix_Security::post_array() : [];
    }

    private static function get_data(): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page state.
        return class_exists('Linkix_Security') ? Linkix_Security::get_array() : [];
    }

    private static function has_post_action(array $post): bool {
        return !empty($post['linkix_save_settings']);
    }

    private static function require_save_request(array $post): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to save Linkix settings.', 'arnsmart-url-manager'));
        }
        $nonce = isset($post['_wpnonce']) ? sanitize_text_field((string) $post['_wpnonce']) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'linkix_settings')) {
            wp_die(esc_html__('Security check failed.', 'arnsmart-url-manager'));
        }
    }


    private static function save_settings(array $post): string {
        $tab_order = ['settings-general', 'settings-qr', 'settings-routing', 'settings-analytics', 'settings-language', 'settings-maintenance'];
        $requested_tab = sanitize_key((string) ($post['linkix_active_tab'] ?? 'settings-general'));
        $active_tab = in_array($requested_tab, $tab_order, true) ? $requested_tab : 'settings-general';

        if (class_exists('Linkix_Activator') && method_exists('Linkix_Activator', 'maybe_install_current_site')) {
            Linkix_Activator::maybe_install_current_site();
        }

        $settings = get_option('linkix_settings', []);
        $old_prefix = (string) ($settings['prefix'] ?? 's');
        $settings['prefix'] = sanitize_title(wp_unslash($post['prefix'] ?? 's')) ?: 's';
        $settings['qr_enabled'] = empty($post['qr_enabled']) ? 0 : 1;
        $settings['qr_auto_generate'] = empty($post['qr_auto_generate']) ? 0 : 1;
        $settings['qr_foreground_color'] = sanitize_hex_color((string) wp_unslash($post['qr_foreground_color'] ?? '#6c63ff')) ?: '#6c63ff';
        $settings['qr_background_color'] = !empty($post['qr_background_transparent']) ? 'transparent' : (sanitize_hex_color((string) wp_unslash($post['qr_background_color'] ?? '#ffffff')) ?: '#ffffff');
        $settings['linkix_active_tab'] = $active_tab;
        update_option('linkix_settings', $settings);

        if (class_exists('Linkix_Module_Manager')) {
            Linkix_Module_Manager::save_from_request($post);
        }

        // The QR size and format stay as they are: this edition always draws 512 px PNG files
        // (Linkix_Shortlinks_Qr_Engine::default_size()), and ARN Smart Linkix keeps its own choice.
        $qr_payload = [
            'enabled'          => empty($post['qr_enabled']) ? 0 : 1,
            'auto_generate'    => empty($post['qr_auto_generate']) ? 0 : 1,
            'foreground_color' => sanitize_hex_color((string) wp_unslash($post['qr_foreground_color'] ?? '#111111')) ?: '#111111',
            'background_color' => !empty($post['qr_background_transparent']) ? 'transparent' : (sanitize_hex_color((string) wp_unslash($post['qr_background_color'] ?? '#ffffff')) ?: '#ffffff'),
        ];
        if (class_exists('Linkix_Shortlinks_Qr_Engine')) {
            Linkix_Shortlinks_Qr_Engine::update_settings($qr_payload);
        } else {
            update_option('linkix_qr_settings', $qr_payload, false);
        }

        if (class_exists('Linkix_Bio_Pages_Service')) {
            Linkix_Bio_Pages_Service::update_settings($post);
        }

        if (class_exists('Linkix_Analytics_Module')) {
            Linkix_Analytics_Module::update_settings([
                'enabled' => empty($post['analytics_enabled']) ? 0 : 1,
                'collect_shortlink_hits' => empty($post['collect_shortlink_hits']) ? 0 : 1,
                'collect_redirect_hits' => empty($post['collect_redirect_hits']) ? 0 : 1,
                'collect_blocked_conflicts' => empty($post['collect_blocked_conflicts']) ? 0 : 1,
                'collect_unresolved_requests' => empty($post['collect_unresolved_requests']) ? 0 : 1,
                'collect_referrer_data' => empty($post['collect_referrer_data']) ? 0 : 1,
                'collect_device_data' => empty($post['collect_device_data']) ? 0 : 1,
                'raw_logging_enabled' => empty($post['raw_logging_enabled']) ? 0 : 1,
                'retention_days' => max(7, min(3650, absint($post['retention_days'] ?? 90))),
            ]);
        }

        update_option('linkix_cleanup_on_uninstall', empty($post['linkix_cleanup_on_uninstall']) ? 0 : 1, false);
        update_option('linkix_cleanup_delete_qr_files', empty($post['linkix_cleanup_delete_qr_files']) ? 0 : 1, false);

        // The rules registered on this request carry the earlier prefixes and modules: they are replaced
        // by the saved ones, so a switched-off module or an old prefix keeps no rule.
        Linkix_Activator::remove_rewrites();
        if (Linkix_Module_Manager::is_enabled('shortlinks')) Linkix_Shortlinks_Resolver::add_rewrite();
        if (Linkix_Module_Manager::is_enabled('bio_pages')) Linkix_Bio_Pages_Resolver::add_rewrite();
        flush_rewrite_rules(false);
        // The short link QR files encode the address with the prefix: after a change they are drawn again
        // in the background, so previews and downloads no longer show the old, dead address.
        if ($old_prefix !== $settings['prefix']) {
            Linkix_Scan_Jobs::start(Linkix_Scan_Jobs::QR_MAINTENANCE, ['mode' => 'rebuild_all']);
        }

        return $active_tab;
    }


    public static function maybe_handle_save(): void {
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD'])) : '';
        if (strtoupper($method) !== 'POST') {
            return;
        }
        $post = self::post_data();
        $action = isset($post['action']) ? sanitize_key((string) $post['action']) : '';
        if ($action !== 'linkix_save_settings' && empty($post['linkix_save_settings'])) {
            return;
        }
        self::handle_save();
    }

    public static function handle_save(): void {
        $post = self::post_data();
        self::require_save_request($post);
        $active_tab = self::save_settings($post);
        wp_safe_redirect(add_query_arg([
            'page' => 'linkix-settings',
            'settings-updated' => '1',
            'linkix_active_tab' => $active_tab,
        ], admin_url('admin.php')));
        exit;
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;

        $post = self::post_data();
        $get = self::get_data();

        $tab_order = ['settings-general', 'settings-qr', 'settings-routing', 'settings-analytics', 'settings-language', 'settings-maintenance'];
        $requested_tab = sanitize_key((string) ($post['linkix_active_tab'] ?? $get['linkix_active_tab'] ?? 'settings-general'));
        $active_tab = in_array($requested_tab, $tab_order, true) ? $requested_tab : 'settings-general';

        if (!empty($get['settings-updated'])) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__('Settings saved.', 'arnsmart-url-manager') . '</p></div>';
        }

        $settings = get_option('linkix_settings', ['prefix' => 's']);
        $bio = class_exists('Linkix_Bio_Pages_Service') ? Linkix_Bio_Pages_Service::settings() : [];
        $analytics = class_exists('Linkix_Analytics_Module') ? Linkix_Analytics_Module::settings() : [];
        $qr = class_exists('Linkix_Shortlinks_Qr_Engine') ? Linkix_Shortlinks_Qr_Engine::settings() : [];

        $qr = wp_parse_args($qr, [
            'enabled'          => !empty($settings['qr_enabled']) ? 1 : 0,
            'auto_generate'    => !empty($settings['qr_auto_generate']) ? 1 : 0,
            'default_size'     => 512,
            'foreground_color' => (string) ($settings['qr_foreground_color'] ?? '#111111'),
            'background_color' => (string) ($settings['qr_background_color'] ?? '#ffffff'),
        ]);

        $modules = class_exists('Linkix_Module_Manager') ? Linkix_Module_Manager::all() : [];
        $labels = class_exists('Linkix_Module_Manager') ? Linkix_Module_Manager::labels() : [];
        $cleanup_on_uninstall = (bool) get_option('linkix_cleanup_on_uninstall', 0);
        $cleanup_delete_qr_files = (bool) get_option('linkix_cleanup_delete_qr_files', 0);

        Linkix_Admin_Layout::page_header(__('Settings', 'arnsmart-url-manager'), __('Configure shortlink behavior, QR defaults, routing rules, analytics collection, language loading, and maintenance preferences.', 'arnsmart-url-manager'));

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-settings-layout">';
        wp_nonce_field('linkix_settings');
        echo '<input type="hidden" name="action" value="linkix_save_settings" />';
        echo '<input type="hidden" name="linkix_active_tab" id="linkix_active_tab" value="' . esc_attr($active_tab) . '" />';

        $tabs = [
            'settings-general' => __('General', 'arnsmart-url-manager'),
            'settings-qr' => __('QR & branding', 'arnsmart-url-manager'),
            'settings-analytics' => __('Analytics', 'arnsmart-url-manager'),
            'settings-language' => __('Language', 'arnsmart-url-manager'),
            'settings-maintenance' => __('Maintenance', 'arnsmart-url-manager'),
        ];

        echo '<div class="linkix-tab-nav linkix-tab-nav--settings">';
        foreach ($tabs as $tab_key => $tab_label) {
            echo '<button type="button" class="linkix-tab-button ' . ($active_tab === $tab_key ? 'is-active' : '') . '" data-linkix-tab="' . esc_attr($tab_key) . '">' . esc_html($tab_label) . '</button>';
        }
        echo '</div>';

        // General
        echo '<div class="linkix-tab-panel ' . ($active_tab === 'settings-general' ? 'is-active' : '') . '" data-linkix-tab-panel="settings-general">';
        echo '<div class="linkix-settings-grid">';
        echo '<div class="linkix-settings-card linkix-settings-card--compact"><h2>' . esc_html__('Shortlink settings', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-card__grid">';
        echo '<label><span>' . esc_html__('Shortlink prefix', 'arnsmart-url-manager') . '</span><input name="prefix" value="' . esc_attr((string) ($settings['prefix'] ?? 's')) . '" class="regular-text code" /></label>';
        echo '<div class="linkix-settings-note"><p>' . esc_html__('After changing the prefix, save settings once so rewrite rules update.', 'arnsmart-url-manager') . '</p></div>';
        echo '</div></div>';
        echo '<div class="linkix-settings-card linkix-settings-card--compact"><h2>' . esc_html__('Module control', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-checklist">';
        foreach ($labels as $key => $label) {
            echo '<label class="linkix-checkbox"><input type="checkbox" name="modules[' . esc_attr($key) . ']" value="1" ' . checked(!empty($modules[$key]), true, false) . ' /> <span>' . esc_html($label) . '</span></label>';
        }
        echo '</div></div>';
        echo '</div></div>';

        // QR
        echo '<div class="linkix-tab-panel ' . ($active_tab === 'settings-qr' ? 'is-active' : '') . '" data-linkix-tab-panel="settings-qr">';
        echo '<div class="linkix-settings-grid">';
        echo '<div class="linkix-settings-card linkix-settings-card--compact"><h2>' . esc_html__('QR defaults', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-card__grid">';
        echo '<label class="linkix-checkbox"><input type="checkbox" name="qr_enabled" value="1" ' . checked(!empty($qr['enabled']), true, false) . ' /> <span>' . esc_html__('Enable QR previews and downloads for shortlinks', 'arnsmart-url-manager') . '</span></label>';
        echo '<label class="linkix-checkbox"><input type="checkbox" name="qr_auto_generate" value="1" ' . checked(!empty($qr['auto_generate']), true, false) . ' /> <span>' . esc_html__('Generate QR output automatically when a shortlink exists', 'arnsmart-url-manager') . '</span></label>';
        echo '<label><span>' . esc_html__('Default QR size', 'arnsmart-url-manager') . '</span><input type="number" value="512" readonly /></label>';
        echo '<label><span>' . esc_html__('Default QR format', 'arnsmart-url-manager') . '</span><input type="text" value="PNG" readonly /></label>';
        echo '<div class="linkix-settings-note"><p>' . esc_html__('PNG output is generated at 512px. SVG, HTML and card exports are not included in this edition.', 'arnsmart-url-manager') . '</p></div>';
        echo '</div></div>';
        echo '<div class="linkix-settings-card"><h2>' . esc_html__('QR branding', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-card__grid">';
        echo '<label><span>' . esc_html__('Foreground color', 'arnsmart-url-manager') . '</span><input type="color" name="qr_foreground_color" value="' . esc_attr((string) ($qr['foreground_color'] ?? '#111111')) . '" /></label>';
        echo '<label><span>' . esc_html__('Background color', 'arnsmart-url-manager') . '</span><input type="color" name="qr_background_color" value="' . esc_attr((string) (($qr['background_color'] ?? '#ffffff') === 'transparent' ? '#ffffff' : ($qr['background_color'] ?? '#ffffff'))) . '" /></label>';
        echo '<label class="linkix-checkbox"><input type="checkbox" name="qr_background_transparent" value="1" ' . checked((string) ($qr['background_color'] ?? '') === 'transparent', true, false) . ' /> <span>' . esc_html__('Transparent background', 'arnsmart-url-manager') . '</span></label>';
        echo '</div></div>';
        echo '</div></div>';
        // Analytics
        echo '<div class="linkix-tab-panel ' . ($active_tab === 'settings-analytics' ? 'is-active' : '') . '" data-linkix-tab-panel="settings-analytics">';
        echo '<div class="linkix-settings-grid"><div class="linkix-settings-card linkix-settings-card--full"><h2>' . esc_html__('Analytics collection', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-card__grid">';
        foreach (['analytics_enabled' => __('Enable analytics module', 'arnsmart-url-manager'), 'collect_shortlink_hits' => __('Collect shortlink hits', 'arnsmart-url-manager'), 'collect_redirect_hits' => __('Collect redirect hits', 'arnsmart-url-manager'), 'collect_blocked_conflicts' => __('Collect blocked conflicts', 'arnsmart-url-manager'), 'collect_unresolved_requests' => __('Collect unresolved requests', 'arnsmart-url-manager'), 'collect_referrer_data' => __('Store referrer classification', 'arnsmart-url-manager'), 'collect_device_data' => __('Store device classification', 'arnsmart-url-manager'), 'raw_logging_enabled' => __('Keep raw event logs', 'arnsmart-url-manager')] as $key => $label) {
            $source_key = $key === 'analytics_enabled' ? 'enabled' : $key;
            echo '<label class="linkix-checkbox"><input type="checkbox" name="' . esc_attr($key) . '" value="1" ' . checked(!empty($analytics[$source_key]), true, false) . ' /> <span>' . esc_html($label) . '</span></label>';
        }
        echo '<label><span>' . esc_html__('Retention days', 'arnsmart-url-manager') . '</span><input type="number" min="7" step="1" name="retention_days" value="' . esc_attr((string) ($analytics['retention_days'] ?? 90)) . '" /></label>';
        echo '</div></div></div></div>';

        // Language
        echo '<div class="linkix-tab-panel ' . ($active_tab === 'settings-language' ? 'is-active' : '') . '" data-linkix-tab-panel="settings-language">';
        echo '<div class="linkix-settings-grid"><div class="linkix-settings-card linkix-settings-card--compact"><h2>' . esc_html__('Language', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-card__grid">';
        echo '<div class="linkix-settings-note"><p><strong>' . esc_html__('Text domain', 'arnsmart-url-manager') . ':</strong> arnsmart-url-manager</p><p>' . esc_html__('Translations load automatically from wp-content/languages/plugins (WordPress.org language packs); on WordPress 6.7 or later the plugin\'s /languages folder is also used.', 'arnsmart-url-manager') . '</p></div>';
        echo '</div></div></div></div>';

        // Maintenance
        echo '<div class="linkix-tab-panel ' . ($active_tab === 'settings-maintenance' ? 'is-active' : '') . '" data-linkix-tab-panel="settings-maintenance">';
        echo '<div class="linkix-settings-grid"><div class="linkix-settings-card linkix-settings-card--full"><h2>' . esc_html__('Uninstall cleanup', 'arnsmart-url-manager') . '</h2><div class="linkix-settings-card__grid">';
        echo '<label class="linkix-checkbox"><input type="checkbox" name="linkix_cleanup_on_uninstall" value="1" ' . checked($cleanup_on_uninstall, true, false) . ' /> <span>' . esc_html__('Enable cleanup on uninstall', 'arnsmart-url-manager') . '</span></label>';
        echo '<label class="linkix-checkbox"><input type="checkbox" name="linkix_cleanup_delete_qr_files" value="1" ' . checked($cleanup_delete_qr_files, true, false) . ' /> <span>' . esc_html__('Also delete generated QR files', 'arnsmart-url-manager') . '</span></label>';
        echo '<div class="linkix-settings-note"><p>' . esc_html__('Cleanup runs only when the plugin is deleted from WordPress. Normal deactivation keeps all data intact.', 'arnsmart-url-manager') . '</p></div>';
        echo '</div></div></div></div>';

        echo '<p class="submit linkix-settings-submit"><button type="submit" name="linkix_save_settings" value="1" class="button button-primary button-large">' . esc_html__('Save Settings', 'arnsmart-url-manager') . '</button></p>';
        echo '</form>';
        Linkix_Admin_Layout::page_footer();
    }
}
