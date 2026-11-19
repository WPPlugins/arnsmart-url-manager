<?php
if (!defined('ABSPATH')) exit;

class Linkix_I18n {
    public static function load() {
        // Runs on plugins_loaded; translations are loaded on init (priority 0, before the plugin's own init work).
        add_action('init', [__CLASS__, 'load_textdomain'], 0);
    }

    // The translations bundled in the languages folder; a language pack installed from WordPress.org takes precedence.
    public static function load_textdomain() {
        load_plugin_textdomain('arnsmart-url-manager', false, dirname(plugin_basename(LINKIX_FILE)) . '/languages');
    }
}
