<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Shared page shell helpers for the Linkix admin UI.
 */
class Linkix_Admin_Layout {
    /**
     * Render the shared admin page header.
     *
     * @param string $title       Page title.
     * @param string $description Page description.
     * @return void
     */
    public static function page_header($title, $description = '') {
        Linkix_Admin_View::display('layout/page-header', [
            'title' => (string) $title,
            'description' => (string) $description,
        ]);
    }

    /**
     * Render the shared admin page footer.
     *
     * @return void
     */
    public static function page_footer() {
        Linkix_Admin_View::display('layout/page-footer');
    }
}
