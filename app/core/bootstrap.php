<?php
if (!defined('ABSPATH')) exit;

class Linkix_Bootstrap {
    public static function load_files() {
        require_once LINKIX_PATH . 'app/core/i18n.php';
        require_once LINKIX_PATH . 'app/core/security.php';
        require_once LINKIX_PATH . 'app/core/module-manager.php';
        require_once LINKIX_PATH . 'app/core/activator.php';
        require_once LINKIX_PATH . 'app/database/schema.php';
        require_once LINKIX_PATH . 'app/modules/shortlinks/repository.php';
        require_once LINKIX_PATH . 'app/modules/shortlinks/generator.php';
        require_once LINKIX_PATH . 'app/modules/shortlinks/service.php';
        require_once LINKIX_PATH . 'app/modules/shortlinks/qr-engine.php';
        require_once LINKIX_PATH . 'app/modules/shortlinks/resolver.php';
        require_once LINKIX_PATH . 'app/modules/redirects/repository.php';
        require_once LINKIX_PATH . 'app/modules/redirects/resolver.php';
        require_once LINKIX_PATH . 'app/modules/advisor/service.php';
        require_once LINKIX_PATH . 'app/modules/analytics/source-classifier.php';
        require_once LINKIX_PATH . 'app/modules/analytics/device-detector.php';
        require_once LINKIX_PATH . 'app/modules/analytics/repository.php';
        require_once LINKIX_PATH . 'app/modules/analytics/collector.php';
        require_once LINKIX_PATH . 'app/modules/analytics/reporter.php';
        require_once LINKIX_PATH . 'app/modules/analytics/retention.php';
        require_once LINKIX_PATH . 'app/modules/analytics/analytics.php';
        require_once LINKIX_PATH . 'app/modules/bio-pages/repository.php';
        require_once LINKIX_PATH . 'app/modules/bio-pages/service.php';
        require_once LINKIX_PATH . 'app/modules/bio-pages/resolver.php';
        require_once LINKIX_PATH . 'app/modules/admin/admin.php';
    }

    public static function init() {
        add_action('plugins_loaded', [__CLASS__, 'boot'], 5);
    }

    public static function boot() {
        Linkix_I18n::load();

        Linkix_Schema::maybe_install();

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

        add_action('init', [__CLASS__, 'maybe_refresh_rewrite_rules'], 99);

        Linkix_Admin::init();
    }

    public static function maybe_refresh_rewrite_rules(): void {
        if (is_admin() && !wp_doing_ajax() && get_option('linkix_rewrite_version') !== LINKIX_VERSION) {
            Linkix_Activator::register_rewrites();
            update_option('linkix_rewrite_version', LINKIX_VERSION, false);
            flush_rewrite_rules(false);
        }
    }
}
