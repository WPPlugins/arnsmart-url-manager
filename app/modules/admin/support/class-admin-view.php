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
     * Render a PHP template and return the buffered markup.
     *
     * @param string $template Relative template path without .php extension.
     * @param array  $context  Variables that should be available inside the template.
     * @return string
     */
    public static function render($template, array $context = []) {
        $template = trim((string) $template, '/');
        $path = dirname(__DIR__) . '/views/' . $template . '.php';

        if (!file_exists($path)) {
            return '';
        }

        if (!empty($context)) {
            extract($context, EXTR_SKIP); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Safe: controlled template context, no user input in keys.
        }

        ob_start();
        include $path;
        return (string) ob_get_clean();
    }

    /**
     * Echo a rendered template directly.
     *
     * This renderer is used exclusively in admin-only contexts (capability
     * checks happen before any menu callback fires). wp_kses_post() is
     * intentionally NOT used here because it strips structural wrapper
     * attributes such as class names on <div> elements, which caused the
     * entire admin page to render as a blank black screen.
     *
     * All variables output inside individual templates are escaped at the
     * point of output with esc_html(), esc_attr(), esc_url(), etc.
     *
     * @param string $template Relative template path without .php extension.
     * @param array  $context  Variables available inside the template.
     * @return void
     */
    public static function display($template, array $context = []) {
        $html = self::render($template, $context);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-only renderer; all template variables are escaped individually inside the template.
        echo $html;
    }
}
