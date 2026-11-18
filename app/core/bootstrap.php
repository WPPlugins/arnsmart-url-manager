<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bootstrap {
    /**
     * Class files loaded on first use, relative to LINKIX_PATH. A visitor request only
     * loads the resolvers and services its hooks actually call; QR, advisor and admin
     * classes load when a screen, action or callback uses them.
     */
    private const CLASS_MAP = [
        // Core.
        'Linkix_I18n' => 'app/core/i18n.php',
        'Linkix_Security' => 'app/core/security.php',
        'Linkix_Module_Manager' => 'app/core/module-manager.php',
        'Linkix_Activator' => 'app/core/activator.php',
        'Linkix_Schema' => 'app/database/schema.php',

        // Short links and QR engine.
        'Linkix_Shortlinks_Repository' => 'app/modules/shortlinks/repository.php',
        'Linkix_Shortlinks_Generator' => 'app/modules/shortlinks/generator.php',
        'Linkix_Shortlinks_Service' => 'app/modules/shortlinks/service.php',
        'Linkix_Shortlinks_Qr_Engine' => 'app/modules/shortlinks/qr-engine.php',
        'Linkix_Shortlinks_Resolver' => 'app/modules/shortlinks/resolver.php',

        // Redirects and advisor.
        'Linkix_Redirects_Repository' => 'app/modules/redirects/repository.php',
        'Linkix_Redirects_Resolver' => 'app/modules/redirects/resolver.php',
        'Linkix_Advisor_Service' => 'app/modules/advisor/service.php',
        'Linkix_Scan_Jobs' => 'app/modules/advisor/scan-jobs.php',

        // Analytics.
        'Linkix_Analytics_Source_Classifier' => 'app/modules/analytics/source-classifier.php',
        'Linkix_Analytics_Device_Detector' => 'app/modules/analytics/device-detector.php',
        'Linkix_Analytics_Repository' => 'app/modules/analytics/repository.php',
        'Linkix_Analytics_Collector' => 'app/modules/analytics/collector.php',
        'Linkix_Analytics_Reporter' => 'app/modules/analytics/reporter.php',
        'Linkix_Analytics_Retention' => 'app/modules/analytics/retention.php',
        'Linkix_Analytics_Module' => 'app/modules/analytics/analytics.php',

        // Bio pages.
        'Linkix_Bio_Pages_Repository' => 'app/modules/bio-pages/repository.php',
        'Linkix_Bio_Pages_Service' => 'app/modules/bio-pages/service.php',
        'Linkix_Bio_Pages_Resolver' => 'app/modules/bio-pages/resolver.php',

        // Admin.
        'Linkix_Admin' => 'app/modules/admin/admin.php',
        'Linkix_Admin_View' => 'app/modules/admin/support/class-admin-view.php',
        'Linkix_Admin_Layout' => 'app/modules/admin/support/class-admin-layout.php',
        'Linkix_Admin_UI' => 'app/modules/admin/support/class-admin-ui.php',
        'Linkix_Admin_Request' => 'app/modules/admin/support/class-admin-request.php',
        'Linkix_Admin_Response' => 'app/modules/admin/support/class-admin-response.php',
        'Linkix_Admin_Custom_QR_Store' => 'app/modules/admin/support/class-admin-custom-qr-store.php',
        'Linkix_Admin_Assets' => 'app/modules/admin/support/class-admin-assets.php',
        'Linkix_Admin_Dashboard_Page' => 'app/modules/admin/pages/class-dashboard-page.php',
        'Linkix_Admin_Shortlinks_Page' => 'app/modules/admin/pages/class-shortlinks-page.php',
        'Linkix_Admin_QR_Studio_Page' => 'app/modules/admin/pages/class-qr-studio-page.php',
        'Linkix_Admin_Redirects_Page' => 'app/modules/admin/pages/class-redirects-page.php',
        'Linkix_Admin_Url_Health_Page' => 'app/modules/admin/pages/class-url-health-page.php',
        'Linkix_Admin_Analytics_Page' => 'app/modules/admin/pages/class-analytics-page.php',
        'Linkix_Admin_Bio_Pages_Page' => 'app/modules/admin/pages/class-bio-pages-page.php',
        'Linkix_Admin_Settings_Page' => 'app/modules/admin/pages/class-settings-page.php',
        'Linkix_Admin_QR_Actions' => 'app/modules/admin/actions/class-qr-actions.php',
        'Linkix_Admin_Ajax_Controller' => 'app/modules/admin/ajax/class-admin-ajax-controller.php',
        'Linkix_Admin_Meta_Boxes' => 'app/modules/admin/editor/class-admin-meta-boxes.php',
    ];

    /**
     * Every Linkix class is autoloaded from CLASS_MAP.
     */
    public static function load_files() {
        spl_autoload_register([__CLASS__, 'autoload']);
    }

    public static function autoload($class) {
        if (isset(self::CLASS_MAP[$class])) {
            require_once LINKIX_PATH . self::CLASS_MAP[$class];
        }
    }

    /**
     * Admin screens and Linkix's own AJAX actions need the admin hooks. Other
     * admin-ajax requests (heartbeat, editors, other plugins) skip them;
     * Quick Edit (inline-save) keeps them so the refreshed row keeps its Linkix links.
     */
    private static function needs_admin() {
        if (!wp_doing_ajax()) {
            return true;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check only; each AJAX handler verifies its own nonce.
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash((string) $_REQUEST['action'])) : '';
        return 0 === strpos($action, 'linkix_') || 'inline-save' === $action;
    }

    public static function init() {
        add_action('plugins_loaded', [__CLASS__, 'boot'], 5);
    }

    public static function boot() {
        Linkix_I18n::load();

        Linkix_Schema::maybe_install();

        if (is_multisite()) {
            add_filter('wpmu_drop_tables', ['Linkix_Schema', 'drop_site_tables'], 10, 2);
        }

        if (Linkix_Module_Manager::is_enabled('shortlinks')) {
            Linkix_Shortlinks_Resolver::init();
        }
        if (Linkix_Module_Manager::is_enabled('redirects')) {
            Linkix_Redirects_Resolver::init();
        }
        if (Linkix_Module_Manager::is_enabled('analytics')) {
            Linkix_Analytics_Module::init();
        }
        if (Linkix_Module_Manager::is_enabled('bio_pages')) {
            Linkix_Bio_Pages_Resolver::init();
        }
        // Retention also covers the click log that the short link and redirect resolvers write
        // while analytics is switched off, so the cleanup callback does not depend on that module.
        add_action('linkix_analytics_cleanup', ['Linkix_Analytics_Retention', 'run']);
        // The scan step event (Linkix_Scan_Jobs::HOOK) is handled on every request: with ALTERNATE_WP_CRON
        // and on WP-CLI, cron runs after plugins_loaded, when wp_doing_cron() was still false. The class
        // loads only when a step runs.
        add_action('linkix_scan_job_step', ['Linkix_Scan_Jobs', 'run_step'], 10, 1);

        add_action('init', [__CLASS__, 'maybe_refresh_rewrite_rules'], 99);

        if (is_admin() && self::needs_admin()) {
            Linkix_Admin::init();
        }
    }

    public static function maybe_refresh_rewrite_rules(): void {
        if (is_admin() && !wp_doing_ajax() && get_option('linkix_rewrite_version') !== LINKIX_VERSION) {
            Linkix_Activator::register_rewrites();
            update_option('linkix_rewrite_version', LINKIX_VERSION, false);
            flush_rewrite_rules(false);
        }
    }
}
