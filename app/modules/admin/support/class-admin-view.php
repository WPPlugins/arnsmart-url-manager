<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Small internal view renderer for the Linkix admin module.
 *
 * Keeps large HTML blocks out of controller methods and makes the output easier
 * to maintain. Templates live inside app/modules/admin/views.
 */
class Linkix_Admin_View {
    /**
     * Print a template. The template reads its values from $context and escapes each
     * one at the point of output (esc_html(), esc_attr(), esc_url()).
     *
     * @param string $template Relative template path without .php extension.
     * @param array  $context  Values the template reads.
     * @return void
     */
    public static function display($template, array $context = []) {
        $template = trim((string) $template, '/');
        $path = dirname(__DIR__) . '/views/' . $template . '.php';

        if (!file_exists($path)) {
            return;
        }

        include $path;
    }
}
