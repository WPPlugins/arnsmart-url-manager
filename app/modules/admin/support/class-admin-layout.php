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

    /**
     * Search box of a list screen: a GET form that searches every record on the server.
     *
     * @param string $page_slug   The screen's page parameter.
     * @param string $search      Current search term.
     * @param string $placeholder Placeholder text.
     * @return void
     */
    public static function list_search($page_slug, $search, $placeholder) {
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '" class="linkix-list-search">';
        echo '<input type="hidden" name="page" value="' . esc_attr((string) $page_slug) . '" />';
        echo '<input type="search" name="s" value="' . esc_attr((string) $search) . '" placeholder="' . esc_attr((string) $placeholder) . '" aria-label="' . esc_attr((string) $placeholder) . '" /> ';
        echo '<button type="submit" class="button">' . esc_html__('Search', 'arnsmart-url-manager') . '</button>';
        echo '</form>';
    }

    /**
     * Page links of a list screen ("Page 2 of 7", previous and next), keeping the search term.
     *
     * @param string $page_slug   The screen's page parameter.
     * @param string $search      Current search term.
     * @param int    $paged       Current page.
     * @param int    $total_pages Number of pages.
     * @param int    $total       Number of records.
     * @return void
     */
    public static function list_pagination($page_slug, $search, $paged, $total_pages, $total) {
        $base = ['page' => (string) $page_slug];
        if ((string) $search !== '') {
            $base['s'] = (string) $search;
        }
        echo '<div class="tablenav"><div class="tablenav-pages">';
        /* translators: %s: number of records. */
        echo '<span class="displaying-num">' . esc_html(sprintf(_n('%s item', '%s items', (int) $total, 'arnsmart-url-manager'), number_format_i18n((int) $total))) . '</span> ';
        if ($paged > 1) {
            echo '<a class="button" href="' . esc_url(add_query_arg($base + ['paged' => $paged - 1], admin_url('admin.php'))) . '">' . esc_html__('Previous page', 'arnsmart-url-manager') . '</a> ';
        }
        /* translators: 1: current page, 2: number of pages. */
        echo '<span class="paging-input">' . esc_html(sprintf(__('Page %1$s of %2$s', 'arnsmart-url-manager'), number_format_i18n((int) $paged), number_format_i18n((int) $total_pages))) . '</span>';
        if ($paged < $total_pages) {
            echo ' <a class="button" href="' . esc_url(add_query_arg($base + ['paged' => $paged + 1], admin_url('admin.php'))) . '">' . esc_html__('Next page', 'arnsmart-url-manager') . '</a>';
        }
        echo '</div></div>';
    }}
