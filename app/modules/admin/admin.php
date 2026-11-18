<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Main Linkix admin bootstrap.
 *
 * The admin module is organized into focused page classes, action handlers,
 * AJAX controllers, editor integrations, and shared UI services. Those classes
 * are autoloaded by Linkix_Bootstrap when their callbacks run.
 */
class Linkix_Admin {
    /**
     * Register all admin hooks for the plugin.
     *
     * @return void
     */
    public static function init() {
        add_action('admin_init', ['Linkix_Admin_Request', 'reject_malformed'], 0);
        Linkix_Admin_Assets::init();
        Linkix_Admin_Shortlinks_Page::init();
        Linkix_Admin_Redirects_Page::init();
    }
}
