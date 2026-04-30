<?php
if (!defined('ABSPATH')) exit;

class Linkix_Activator {

    public static function activate(): void {
        self::load_activation_dependencies();
        Linkix_Schema::install();
        if (class_exists('Linkix_Analytics_Retention')) {
            Linkix_Analytics_Retention::schedule();
        }
        flush_rewrite_rules();
    }

    /**
     * Load classes needed during activation that may not yet be available
     * via the normal bootstrap sequence (which runs on plugins_loaded).
     */
    private static function load_activation_dependencies(): void {
        $files = [
            LINKIX_PATH . 'app/modules/analytics/analytics.php',
        ];

        foreach ($files as $file) {
            if (is_readable($file)) {
                require_once $file;
            }
        }
    }
}
