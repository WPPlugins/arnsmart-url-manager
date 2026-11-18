<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Registers Linkix admin menus, assets, and callbacks.
 */
class Linkix_Admin_Assets {

public static function init() {
    add_action('admin_menu', [__CLASS__, 'menus']);
    add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
    add_action('admin_post_linkix_save_settings', ['Linkix_Admin_Settings_Page', 'handle_save']);
    add_action('admin_init', ['Linkix_Admin_Settings_Page', 'maybe_handle_save'], 0);

    add_filter('post_row_actions', ['Linkix_Admin_Meta_Boxes', 'row_actions'], 20, 2);
    add_filter('page_row_actions', ['Linkix_Admin_Meta_Boxes', 'row_actions'], 20, 2);
    add_action('add_meta_boxes', ['Linkix_Admin_Meta_Boxes', 'meta_boxes']);

    add_action('wp_ajax_linkix_create_shortlink', [__CLASS__, 'ajax_create_shortlink']);
    add_action('wp_ajax_linkix_regenerate_shortlink', [__CLASS__, 'ajax_regenerate_shortlink']);
    add_action('wp_ajax_linkix_analyze_advisor', [__CLASS__, 'ajax_analyze_advisor']);
    add_action('wp_ajax_linkix_bio_preview_html', [__CLASS__, 'ajax_bio_preview_html']);

    add_action('admin_post_linkix_qr_download', ['Linkix_Admin_QR_Actions', 'handle_qr_download']);
    add_action('admin_post_linkix_qr_bulk', ['Linkix_Admin_QR_Actions', 'handle_qr_bulk']);
    add_action('admin_post_linkix_qr_maintenance', ['Linkix_Admin_QR_Actions', 'handle_qr_maintenance']);
    add_action('admin_post_linkix_custom_qr_save', ['Linkix_Admin_QR_Actions', 'handle_custom_qr_save']);
    add_action('admin_post_linkix_custom_qr_delete', ['Linkix_Admin_QR_Actions', 'handle_custom_qr_delete']);
    add_action('admin_post_linkix_custom_qr_download', ['Linkix_Admin_QR_Actions', 'handle_custom_qr_download']);
}


private static function require_ajax_capability(): void {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized request.', 'arnsmart-url-manager')], 403);
        }
    }

    // Creating and regenerating a short link writes rows and QR files and changes a published address:
    // like the Short Links screen, only administrators may do it (edit_post alone let any editor).
    public static function ajax_create_shortlink() { self::require_ajax_capability(); Linkix_Admin_Ajax_Controller::ajax_create_shortlink(); }
    public static function ajax_regenerate_shortlink() { self::require_ajax_capability(); Linkix_Admin_Ajax_Controller::ajax_regenerate_shortlink(); }
    public static function ajax_analyze_advisor() { self::require_ajax_capability(); Linkix_Admin_Ajax_Controller::ajax_analyze_advisor(); }
    public static function ajax_bio_preview_html() {
        self::require_ajax_capability();
        check_ajax_referer('linkix_admin', 'nonce');

        // The same reader as the save: the preview showed buttons joined on one line before.
        $request = Linkix_Admin_Bio_Pages_Page::request_data();
        $bio_id = absint($request['bio_id'] ?? 0);
        $base = $bio_id > 0 ? (array) Linkix_Bio_Pages_Repository::get($bio_id) : [];
        $row = Linkix_Bio_Pages_Service::hydrate_preview_request($request, $base);

        ob_start();
        Linkix_Bio_Pages_Resolver::render_saved_preview($row, true);
        $html = (string) ob_get_clean();
        wp_send_json_success(['html' => $html]);
    }

// admin_head removed: inline style moved to wp_add_inline_style() inside enqueue().

public static function enqueue($hook) {
        // Load only on Linkix pages or post edit screens
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $is_post_list = $screen && isset($screen->base) && $screen->base === 'edit' && !empty($screen->post_type);

        if (strpos((string)$hook, 'linkix') !== false || in_array($hook, ['post.php', 'post-new.php', 'edit.php'], true) || $is_post_list) {
            // Admin CSS
            wp_enqueue_style(
                'linkix-admin',
                LINKIX_URL . 'assets/css/admin.css',
                [],
                LINKIX_VERSION
            );
            
            // Admin JavaScript
            wp_enqueue_media();
            wp_enqueue_script(
                'linkix-admin', 
                LINKIX_URL . 'assets/js/admin.js', 
                ['jquery'], 
                LINKIX_VERSION, 
                true
            );
            
            // Localize script for AJAX and translations

            wp_localize_script('linkix-admin', 'LinkixAdmin', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('linkix_admin'),
                'created' => __('Short link created.', 'arnsmart-url-manager'),
                'copied' => __('Copied to clipboard.', 'arnsmart-url-manager'),
                'copyFailed' => __('Copy failed. Please copy it manually.', 'arnsmart-url-manager'),
                'error' => __('Action failed.', 'arnsmart-url-manager'),
                'regenerateConfirm' => __('Generate a new short link and disable the current active one?', 'arnsmart-url-manager'),
                'redirectDeleteConfirm' => __('Delete this redirect?', 'arnsmart-url-manager'),
                'advisorLive' => __('Changes will be analyzed live.', 'arnsmart-url-manager'),
                'advisorAnalyzing' => __('Analyzing…', 'arnsmart-url-manager'),
                'advisorUnsaved' => __('Unsaved changes', 'arnsmart-url-manager'),
                'advisorSaved' => __('Saved', 'arnsmart-url-manager'),
                'qrComing' => __('QR preview is ready.', 'arnsmart-url-manager'),
                'qrPrintReady' => __('Local QR print view is ready.', 'arnsmart-url-manager'),
                'qrCardReady' => __('Branded QR card export is ready.', 'arnsmart-url-manager'),
                'bioPreviewError' => __('Live bio preview could not be updated.', 'arnsmart-url-manager'),
            ]);
        }
    }

public static function menus() {
        // Main menu
        $menu_icon = 'dashicons-admin-links';
        $icon_file = LINKIX_PATH . 'assets/logo/linkix-icon.svg';
        if (file_exists($icon_file) && is_readable($icon_file)) {
            $menu_icon = 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($icon_file));
        }

        add_menu_page(
            __('ARN Smart URL Manager', 'arnsmart-url-manager'), 
            __('ARN Smart Linkix', 'arnsmart-url-manager'), 
            'manage_options', 
            'linkix', 
            ['Linkix_Admin_Dashboard_Page', 'render'], 
            $menu_icon, 
            58
        );
        
        // Dashboard submenu
        add_submenu_page(
            'linkix', 
            __('Dashboard', 'arnsmart-url-manager'), 
            __('Dashboard', 'arnsmart-url-manager'), 
            'manage_options', 
            'linkix', 
            ['Linkix_Admin_Dashboard_Page', 'render']
        );
        // Short Links submenu (if enabled)
        if (!class_exists('Linkix_Module_Manager') || Linkix_Module_Manager::is_enabled('shortlinks')) {
            add_submenu_page(
                'linkix', 
                __('Short Links', 'arnsmart-url-manager'), 
                __('Short Links', 'arnsmart-url-manager'), 
                'manage_options', 
                'linkix-shortlinks', 
                ['Linkix_Admin_Shortlinks_Page', 'render']
            );
        }
        
        // Redirects submenu (if enabled)
        if (!class_exists('Linkix_Module_Manager') || Linkix_Module_Manager::is_enabled('redirects')) {
            add_submenu_page(
                'linkix', 
                __('Redirects', 'arnsmart-url-manager'), 
                __('Redirects', 'arnsmart-url-manager'), 
                'manage_options', 
                'linkix-redirects', 
                ['Linkix_Admin_Redirects_Page', 'render']
            );
        }
        
        // Analytics submenu (if enabled)
        if (!class_exists('Linkix_Module_Manager') || Linkix_Module_Manager::is_enabled('analytics')) {
            add_submenu_page(
                'linkix', 
                __('Analytics', 'arnsmart-url-manager'), 
                __('Analytics', 'arnsmart-url-manager'), 
                'manage_options', 
                'linkix-analytics', 
                ['Linkix_Admin_Analytics_Page', 'render']
            );
        }

        // Smart modules block
        if (!class_exists('Linkix_Module_Manager') || Linkix_Module_Manager::is_enabled('url_health')) {
            add_submenu_page(
                'linkix', 
                __('URL Health', 'arnsmart-url-manager'), 
                __('URL Health', 'arnsmart-url-manager'), 
                'manage_options', 
                'linkix-url-health', 
                ['Linkix_Admin_Url_Health_Page', 'render']
            );
        }

        if (!class_exists('Linkix_Module_Manager') || Linkix_Module_Manager::is_enabled('qr_studio')) {
            add_submenu_page(
                'linkix', 
                __('QR Studio', 'arnsmart-url-manager'), 
                __('QR Studio', 'arnsmart-url-manager'), 
                'manage_options', 
                'linkix-qr-studio', 
                ['Linkix_Admin_QR_Studio_Page', 'render']
            );
        }

        if (!class_exists('Linkix_Module_Manager') || Linkix_Module_Manager::is_enabled('bio_pages')) {
            $bio_hook = add_submenu_page(
                'linkix',
                __('Bio Pages', 'arnsmart-url-manager'),
                __('Bio Pages', 'arnsmart-url-manager'),
                'manage_options',
                'linkix-bio-pages',
                ['Linkix_Admin_Bio_Pages_Page', 'render']
            );
            if ($bio_hook) {
                // Bio page saves redirect, so they run before the screen prints anything.
                add_action('load-' . $bio_hook, ['Linkix_Admin_Bio_Pages_Page', 'handle_post']);
            }
        }
        // Settings submenu (always visible)
        add_submenu_page(
            'linkix', 
            __('Settings', 'arnsmart-url-manager'), 
            __('Settings', 'arnsmart-url-manager'), 
            'manage_options', 
            'linkix-settings', 
            ['Linkix_Admin_Settings_Page', 'render']
        );
    }
}
