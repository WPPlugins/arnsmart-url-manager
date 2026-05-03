<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

require_once __DIR__ . '/support/class-admin-view.php';
require_once __DIR__ . '/support/class-admin-layout.php';
require_once __DIR__ . '/support/class-admin-ui.php';
require_once __DIR__ . '/support/class-admin-request.php';
require_once __DIR__ . '/support/class-admin-response.php';
require_once __DIR__ . '/support/class-admin-custom-qr-store.php';
require_once __DIR__ . '/support/class-admin-assets.php';
require_once __DIR__ . '/pages/class-dashboard-page.php';
require_once __DIR__ . '/pages/class-shortlinks-page.php';
require_once __DIR__ . '/pages/class-qr-studio-page.php';
require_once __DIR__ . '/pages/class-redirects-page.php';
require_once __DIR__ . '/pages/class-url-health-page.php';
require_once __DIR__ . '/pages/class-analytics-page.php';
require_once __DIR__ . '/pages/class-bio-pages-page.php';
require_once __DIR__ . '/pages/class-settings-page.php';
require_once __DIR__ . '/actions/class-qr-actions.php';
require_once __DIR__ . '/ajax/class-admin-ajax-controller.php';
require_once __DIR__ . '/editor/class-admin-meta-boxes.php';

/**
 * Main Linkix admin bootstrap.
 *
 * The admin module is now organized into focused page classes, action handlers,
 * AJAX controllers, editor integrations, and shared UI services.
 */
class Linkix_Admin {
    /**
     * Register all admin hooks for the plugin.
     *
     * @return void
     */
    public static function init() {
        Linkix_Admin_Assets::init();
        Linkix_Admin_Shortlinks_Page::init();
        Linkix_Admin_Redirects_Page::init();
    }
}
