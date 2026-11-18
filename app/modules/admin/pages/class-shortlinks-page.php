<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Short links admin page renderer.
 *
 * This version keeps the QR card cleaner:
 * - removes repetitive static footer notes
 * - moves all actions into one unified bottom toolbar
 * - keeps the media area focused on preview only
 * - preserves WordPress escaping and translation functions
 */
class Linkix_Admin_Shortlinks_Page {
    const PER_PAGE = 60;

    /**
     * Register early form handlers before the admin page starts rendering.
     *
     * @return void
     */
    public static function init() {
        add_action('admin_post_linkix_shortlink_manage', [__CLASS__, 'handle_form_post']);
        add_action('admin_init', [__CLASS__, 'handle_legacy_form_post'], 1);
    }

    /**
     * Handle old admin.php form submissions before WordPress outputs the admin page.
     * This prevents "headers already sent" warnings when adding/editing short links.
     *
     * @return void
     */
    public static function handle_legacy_form_post() {
        if (!is_admin() || wp_doing_ajax()) {
            return;
        }

        if (empty($_POST['linkix_shortlink_action'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in handle_form_post().
            return;
        }

        self::handle_form_post();
    }

    /**
     * Save/delete short links before any admin output is sent.
     *
     * @return void
     */
    public static function handle_form_post() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage Linkix short links.', 'arnsmart-url-manager'));
        }

        // Fields are read one by one: post_array() runs every field through sanitize_text_field(), which
        // removed percent-encoded characters from the destination address. Only the exact button values
        // run an action, and Delete takes the nonce of its own row.
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by check_admin_referer() below, before anything is written.
        $action = Linkix_Security::allowed_action(Linkix_Security::safe_post('linkix_shortlink_action', ''), ['save', 'delete'], '');
        $shortlink_id = absint(Linkix_Security::safe_post('shortlink_id', 0));
        check_admin_referer($action === 'delete' ? 'linkix_shortlink_delete_' . $shortlink_id : 'linkix_shortlink_manage', 'linkix_shortlink_nonce');

        if (class_exists('Linkix_Schema')) {
            Linkix_Schema::maybe_install();
        }

        $notice = '';
        $error = '';

        if ($action === 'save') {
            // An encoded non-Latin slug is decoded first, so sanitize_text_field() keeps its letters.
            $slug = isset($_POST['slug']) && is_string($_POST['slug']) ? sanitize_text_field(rawurldecode(wp_unslash($_POST['slug']))) : '';
            $target_url = isset($_POST['target_url']) && is_string($_POST['target_url']) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '';
            $status = sanitize_key((string) Linkix_Security::safe_post('status', 'active'));

            if ($shortlink_id > 0) {
                $result = Linkix_Shortlinks_Service::update_manual($shortlink_id, $slug, $target_url, $status);
            } else {
                $result = Linkix_Shortlinks_Service::create_manual($slug, $target_url, $status);
            }

            if (is_wp_error($result)) {
                $error = $result->get_error_message();
            } else {
                $notice = (string) ($shortlink_id > 0 ? __('Short link updated.', 'arnsmart-url-manager') : __('Short link created.', 'arnsmart-url-manager'));
            }
        } elseif ($action === 'delete') {
            if ($shortlink_id > 0) {
                Linkix_Shortlinks_Service::delete_manual($shortlink_id);
                $notice = (string) __('Short link deleted.', 'arnsmart-url-manager');
            }
        }

        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ($error !== '') {
            Linkix_Admin_Request::flash_notice($error, 'error');
        } elseif ($notice !== '') {
            Linkix_Admin_Request::flash_notice($notice);
        }

        wp_safe_redirect(add_query_arg(['page' => 'linkix-shortlinks'], admin_url('admin.php')));
        exit;
    }

    public static function render() {
        // Every short link can be reached: the list is paged and searched on the server, and the counts
        // cover all links (the screen showed only the latest 120 and counted only those).
        $search = sanitize_text_field(Linkix_Security::scalar(Linkix_Security::safe_get('s', '')));
        $total = Linkix_Shortlinks_Repository::count_matching($search);
        $total_pages = max(1, (int) ceil($total / self::PER_PAGE));
        $paged = min(max(1, absint(Linkix_Security::safe_get('paged', 1))), $total_pages);
        $rows = Linkix_Shortlinks_Repository::search($search, self::PER_PAGE, $paged);
        $summary = Linkix_Shortlinks_Repository::summary();

        $size = class_exists('Linkix_Shortlinks_Qr_Engine')
            ? Linkix_Shortlinks_Qr_Engine::default_size()
            : 240;

        $qrDashboard = class_exists('Linkix_Shortlinks_Qr_Engine')
            ? Linkix_Shortlinks_Qr_Engine::dashboard($rows, $size)
            : [
                'total_qr_codes' => 0,
                'missing_qr'     => 0,
                'last_generated' => '',
                'most_used'      => [],
                'statuses'       => [],
            ];

        $notice = '';
        $notice_type = 'success';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET params for UI display; no state changes.
        $get = [
            'shortlink_id'  => absint( Linkix_Security::safe_get( 'shortlink_id', 0 ) ),
        ];
        $flashed = Linkix_Admin_Request::take_notice();
        $edit_id = absint($get['shortlink_id'] ?? 0);
        $editing = $edit_id > 0 ? Linkix_Shortlinks_Repository::get($edit_id) : null;

        Linkix_Admin_Layout::page_header(
            __('Short Links', 'arnsmart-url-manager'),
            __('Short links now include a managed QR subsystem with bulk actions, status tracking, maintenance tools, and local pure PHP generation.', 'arnsmart-url-manager')
        );

        if ($notice !== '') {
            echo '<div class="notice notice-' . esc_attr($notice_type === 'error' ? 'error' : 'success') . ' is-dismissible"><p>' . esc_html($notice) . '</p></div>';
        } elseif ($flashed) {
            echo '<div class="notice notice-' . esc_attr($flashed['type'] === 'error' ? 'error' : 'success') . ' is-dismissible"><p>' . esc_html($flashed['message']) . '</p></div>';
        }
        self::render_qr_maintenance_notice();

        echo '<div class="linkix-shortlinks-shell">';
        echo '<div class="linkix-shortlinks-summary">';

        Linkix_Admin_UI::render_cards([
            __('Total Links', 'arnsmart-url-manager')    => $summary['total'],
            __('Active', 'arnsmart-url-manager')         => $summary['active'],
            __('Disabled', 'arnsmart-url-manager')       => $summary['disabled'],
            __('Total Hits', 'arnsmart-url-manager')     => $summary['hits'],
            __('Total QR Codes', 'arnsmart-url-manager') => (int) $qrDashboard['total_qr_codes'],
            __('Missing QR', 'arnsmart-url-manager')     => (int) $qrDashboard['missing_qr'],
        ]);

        echo '</div>';

        echo '<div class="linkix-shortlinks-toolbar linkix-panel">';
        echo '<div class="linkix-shortlinks-toolbar__left">';
        echo '<h2>' . esc_html__('Shortlink workspace', 'arnsmart-url-manager') . '</h2>';
        echo '<p>' . esc_html__('Bulk generate, regenerate, export PNG, and maintain QR assets from one screen.', 'arnsmart-url-manager') . '</p>';
        Linkix_Admin_Layout::list_search('linkix-shortlinks', $search, __('Search all short links', 'arnsmart-url-manager'));
        echo '</div>';

        echo '<div class="linkix-shortlinks-toolbar__right">';
        echo '<label class="linkix-search-field">';
        echo '<span class="screen-reader-text">' . esc_html__('Search short links', 'arnsmart-url-manager') . '</span>';
        echo '<input type="search" class="linkix-shortlinks-search" placeholder="' . esc_attr__('Search slug, target, or object type…', 'arnsmart-url-manager') . '" />';
        echo '</label>';

        echo '<select class="linkix-shortlinks-filter" aria-label="' . esc_attr__('Filter short links by status', 'arnsmart-url-manager') . '">';
        echo '<option value="all">' . esc_html__('All statuses', 'arnsmart-url-manager') . '</option>';
        echo '<option value="active">' . esc_html__('Active', 'arnsmart-url-manager') . '</option>';
        echo '<option value="disabled">' . esc_html__('Disabled', 'arnsmart-url-manager') . '</option>';
        echo '</select>';

        echo '<a class="button button-primary" href="' . esc_url(admin_url('edit.php')) . '">' . esc_html__('Open content list', 'arnsmart-url-manager') . '</a>';
        echo '</div>';
        echo '</div>';

        echo '<div class="linkix-panel linkix-shortlinks-editor">';
        echo '<div class="linkix-shortlinks-toolbar__left">';
        echo '<h2>' . esc_html($editing ? __('Edit short link', 'arnsmart-url-manager') : __('Add short link', 'arnsmart-url-manager')) . '</h2>';
        echo '<p>' . esc_html__('Create direct short links or adjust an existing slug and target from here.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="linkix_shortlink_manage" />';
        wp_nonce_field('linkix_shortlink_manage', 'linkix_shortlink_nonce');
        echo '<input type="hidden" name="linkix_shortlink_action" value="save" />';
        echo '<input type="hidden" name="shortlink_id" value="' . esc_attr((string) ($editing->id ?? '')) . '" />';
        echo '<div class="linkix-shortlinks-editor__grid">';
        echo '<label><span>' . esc_html__('Short slug (optional)', 'arnsmart-url-manager') . '</span><input type="text" name="slug" value="' . esc_attr((string) ($editing->slug ?? '')) . '" placeholder="arnsmart" /></label>';
        echo '<label><span>' . esc_html__('Target URL', 'arnsmart-url-manager') . '</span><input type="url" name="target_url" value="' . esc_attr((string) ($editing->target_url ?? '')) . '" placeholder="https://example.com" required /></label>';
        echo '<label><span>' . esc_html__('Status', 'arnsmart-url-manager') . '</span><select name="status"><option value="active" ' . selected((string) ($editing->status ?? 'active'), 'active', false) . '>' . esc_html__('Active', 'arnsmart-url-manager') . '</option><option value="disabled" ' . selected((string) ($editing->status ?? ''), 'disabled', false) . '>' . esc_html__('Disabled', 'arnsmart-url-manager') . '</option></select></label>';
        echo '<label><span>' . esc_html__('Type', 'arnsmart-url-manager') . '</span><input type="text" value="' . esc_attr((string) ($editing->object_type ?? 'manual')) . '" readonly /></label>';
        echo '</div>';
        $row_id = (int) ($editing->id ?? 0);
        echo '<div class="linkix-shortlinks-editor__actions">';
        echo '<button type="submit" class="button button-primary">' . esc_html($editing ? __('Update short link', 'arnsmart-url-manager') : __('Add short link', 'arnsmart-url-manager')) . '</button>';
        if ($editing) {
            echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-shortlinks')) . '">' . esc_html__('Add new', 'arnsmart-url-manager') . '</a>';
        }
        echo '</div>';
        echo '<p class="linkix-shortlinks-note">' . esc_html__('Leave the short slug empty for a random 5-character slug.', 'arnsmart-url-manager') . '</p>';
        echo '<p class="linkix-shortlinks-note">' . esc_html__('Smart App bridge rows can be edited here too. Their target should normally point to the related /app/ link.', 'arnsmart-url-manager') . '</p>';
        echo '</form>';
        if ($editing) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-smart-delete-form" data-confirm="' . esc_attr(__('Delete this short link?', 'arnsmart-url-manager')) . '">';
            echo '<input type="hidden" name="action" value="linkix_shortlink_manage" />';
            wp_nonce_field('linkix_shortlink_delete_' . (int) $row_id, 'linkix_shortlink_nonce');
            echo '<input type="hidden" name="linkix_shortlink_action" value="delete" />';
            echo '<input type="hidden" name="shortlink_id" value="' . esc_attr((string) $row_id) . '" />';
            echo '<p><button type="submit" class="button-link-delete">' . esc_html__('Delete short link', 'arnsmart-url-manager') . '</button></p>';
            echo '</form>';
        }
        echo '</div>';

        echo '<div class="linkix-panel linkix-qr-tools-inline">';
        echo '<div class="linkix-qr-tools-inline__title"><h3>' . esc_html__('QR maintenance tools', 'arnsmart-url-manager') . '</h3></div>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-qr-bulk-head linkix-qr-tools-inline__bulk">';
        echo '<input type="hidden" name="action" value="linkix_qr_bulk" />';
        wp_nonce_field('linkix_qr_bulk');

        echo '<div class="linkix-qr-bulk-bar">';
        echo '<label><input type="checkbox" class="linkix-check-all" /> ' . esc_html__('Select all', 'arnsmart-url-manager') . '</label>';
        echo '<select name="bulk_action">';
        echo '<option value="generate">' . esc_html__('Bulk QR generate', 'arnsmart-url-manager') . '</option>';
        echo '<option value="regenerate">' . esc_html__('Bulk regenerate', 'arnsmart-url-manager') . '</option>';
        echo '<option value="export_png">' . esc_html__('Bulk PNG export', 'arnsmart-url-manager') . '</option>';
        echo '</select>';
        echo '<button type="submit" class="button button-primary">' . esc_html__('Run bulk action', 'arnsmart-url-manager') . '</button>';
        echo '</div>';
        echo '</form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-qr-maintenance linkix-qr-tools-inline__maintenance">';
        echo '<input type="hidden" name="action" value="linkix_qr_maintenance" />';
        wp_nonce_field('linkix_qr_maintenance');
        echo '<div class="linkix-qr-maintenance__actions">';
        echo '<button class="button button-secondary" type="submit" name="maintenance_action" value="scan_missing">' . esc_html__('Missing QR scan', 'arnsmart-url-manager') . '</button>';
        echo '<button class="button button-secondary" type="submit" name="maintenance_action" value="regenerate_missing">' . esc_html__('Regenerate missing QR', 'arnsmart-url-manager') . '</button>';
        echo '<button class="button button-secondary" type="submit" name="maintenance_action" value="cleanup_orphans">' . esc_html__('Cleanup orphan QR files', 'arnsmart-url-manager') . '</button>';
        echo '<button class="button button-primary" type="submit" name="maintenance_action" value="rebuild_all">' . esc_html__('Rebuild all QR', 'arnsmart-url-manager') . '</button>';
        echo '</div>';
        echo '</form>';

        echo '<span class="linkix-toolbar-note">' . esc_html__('Pure PHP QR engine is active.', 'arnsmart-url-manager') . '</span>';
        echo '</div>';

        echo '<div class="linkix-shortlinks-layout">';
        echo '<div class="linkix-shortlinks-list">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-qr-bulk-form linkix-shortlinks-grid__form">';
        echo '<input type="hidden" name="action" value="linkix_qr_bulk" />';
        wp_nonce_field('linkix_qr_bulk');

        if (!empty($rows)) {
            foreach ($rows as $row) {
                self::render_card($row, $qrDashboard);
            }
        } else {
            echo '<p>' . esc_html__('No short links yet.', 'arnsmart-url-manager') . '</p>';
        }

        echo '</form>';
        Linkix_Admin_Layout::list_pagination('linkix-shortlinks', $search, $paged, $total_pages, $total);
        echo '</div>';
        echo '</div>';
        echo '</div>';

        Linkix_Admin_Layout::page_footer();
    }

    /**
     * Progress or last result of the QR maintenance tools, which run in steps (Linkix_Scan_Jobs).
     *
     * @return void
     */
    protected static function render_qr_maintenance_notice() {
        $job = Linkix_Scan_Jobs::state(Linkix_Scan_Jobs::QR_MAINTENANCE);
        if ($job !== null && !Linkix_Scan_Jobs::is_running(Linkix_Scan_Jobs::QR_MAINTENANCE)) {
            // A job that has not moved for ten minutes stopped (WP-Cron does not run, or a step was cut short).
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('The last background scan stopped before it finished. Run it again; if it stops again, check that WP-Cron runs on this site.', 'arnsmart-url-manager') . '</p></div>';
            return;
        }
        if ($job !== null) {
            if (($job['mode'] ?? '') === 'cleanup_orphans') {
                /* translators: %d: number of QR files checked so far. */
                $message = __('QR maintenance is running in the background: %d QR files checked so far. Reload this page to see the result.', 'arnsmart-url-manager');
            } else {
                /* translators: %d: number of short links checked so far. */
                $message = __('QR maintenance is running in the background: %d short links checked so far. Reload this page to see the result.', 'arnsmart-url-manager');
            }
            echo '<div class="notice notice-info inline"><p>' . esc_html(sprintf($message, (int) ($job['processed'] ?? 0))) . '</p></div>';
            return;
        }

        $result = Linkix_Scan_Jobs::qr_result();
        if ($result === null) {
            return;
        }
        $mode = (string) ($result['mode'] ?? '');
        if ($mode === 'regenerate_missing') {
            /* translators: %d: number of regenerated shortlinks. */
            $message = sprintf(__('Regenerated missing QR assets for %d shortlinks.', 'arnsmart-url-manager'), (int) $result['generated']);
        } elseif ($mode === 'cleanup_orphans') {
            /* translators: %d: number of removed files. */
            $message = sprintf(__('Removed %d orphan QR files.', 'arnsmart-url-manager'), (int) $result['removed']);
        } elseif ($mode === 'rebuild_all') {
            /* translators: %d: number of rebuilt shortlinks. */
            $message = sprintf(__('Rebuilt QR assets for %d shortlinks.', 'arnsmart-url-manager'), (int) $result['generated']);
        } else {
            /* translators: %d: number of shortlinks missing QR assets. */
            $message = sprintf(__('Missing QR scan completed. %d shortlinks need regeneration.', 'arnsmart-url-manager'), (int) $result['missing']);
        }
        if ($mode === 'cleanup_orphans') {
            /* translators: 1: number of QR files checked, 2: date and time the maintenance finished. */
            $details = sprintf(__('QR files checked: %1$d. Finished: %2$s.', 'arnsmart-url-manager'), (int) $result['processed'], (string) $result['finished']);
        } else {
            /* translators: 1: number of short links checked, 2: date and time the maintenance finished. */
            $details = sprintf(__('Short links checked: %1$d. Finished: %2$s.', 'arnsmart-url-manager'), (int) $result['processed'], (string) $result['finished']);
        }
        echo '<div class="notice notice-success inline"><p>' . esc_html($message . ' ' . $details) . '</p></div>';
    }

    /**
     * Render a single short link card.
     *
     * @param object $row
     * @param array  $qrDashboard
     */
    protected static function render_card($row, array $qrDashboard) {
        $slug        = (string) ($row->slug ?? '');
        $short_url   = Linkix_Shortlinks_Service::short_url($slug);
        $target_url  = (string) ($row->target_url ?? '');
        $status      = (string) ($row->status ?? 'disabled');
        $click_count = (int) ($row->click_count ?? 0);
        $object_type = (string) ($row->object_type ?? '—');
        $created_at  = (string) ($row->created_at ?? '');
        $updated_at  = (string) ($row->updated_at ?? '');
        $card_target = $target_url !== '' ? $target_url : __('No target URL stored yet.', 'arnsmart-url-manager');
        $target_host = $target_url ? wp_parse_url($target_url, PHP_URL_HOST) : '';
        $row_id      = (int) ($row->id ?? 0);

        // The card shows the QR file of the default size, the one the downloads and the QR tools use.
        $qr_size = class_exists('Linkix_Shortlinks_Qr_Engine')
            ? Linkix_Shortlinks_Qr_Engine::default_size()
            : 512;

        $qr_preview = class_exists('Linkix_Shortlinks_Qr_Engine')
            ? Linkix_Shortlinks_Qr_Engine::preview_data($short_url, $qr_size, $row_id, $slug)
            : ['enabled' => false, 'png' => '', 'svg' => '', 'print' => '', 'error' => ''];

        $qr_status = class_exists('Linkix_Shortlinks_Qr_Engine')
            ? ($qrDashboard['statuses'][$row_id] ?? [])
            : [];

        echo '<article class="linkix-short-card" data-status="' . esc_attr($status) . '" data-search="' . esc_attr(strtolower($slug . ' ' . $target_url . ' ' . $object_type)) . '">';

        echo '<div class="linkix-short-card__head alcenter">';
        echo '<div class="linkix-short-card__head-inner">';
        echo '<label class="linkix-short-card__select"><input type="checkbox" name="shortlink_ids[]" value="' . esc_attr((string) $row_id) . '" /></label>';
        echo '<span class="linkix-short-card__label">' . esc_html__('Short slug', 'arnsmart-url-manager') . '</span>';
        echo '<h3><code>' . esc_html($slug) . '</code></h3>';
        echo '</div>';
        echo '<span class="linkix-status-badge is-' . esc_attr($status) . '">' . esc_html(ucfirst($status)) . '</span>';
        echo '</div>';

        echo '<div class="linkix-short-card__layout">';

        // Preview area only.
        echo '<div class="linkix-short-card__media">';
        if (!empty($qr_preview['enabled']) && (!empty($qr_preview['png']) || !empty($qr_preview['svg']))) {
            echo '<div class="linkix-short-card__qr">';
            echo '<img src="' . esc_url(!empty($qr_preview['png']) ? $qr_preview['png'] : $qr_preview['svg']) . '" alt="' . esc_attr__('QR code preview', 'arnsmart-url-manager') . '" loading="lazy" />';
            echo '</div>';
        } else {
            echo '<div class="linkix-short-card__qr linkix-short-card__qr--empty">';
            echo '<span>' . esc_html__('QR not generated yet', 'arnsmart-url-manager') . '</span>';
            echo '</div>';
        }
        echo '</div>';

        echo '<div class="linkix-short-card__content">';
        echo '<div class="linkix-short-card__url"><input type="text" readonly value="' . esc_attr($short_url) . '" class="linkix-short-url" /></div>';

        echo '<div class="linkix-short-card__meta">';
        echo '<span><strong>' . esc_html__('Hits', 'arnsmart-url-manager') . '</strong><em>' . esc_html((string) $click_count) . '</em></span>';
        echo '<span><strong>' . esc_html__('Type', 'arnsmart-url-manager') . '</strong><em>' . esc_html($object_type ?: '—') . '</em></span>';
        echo '<span><strong>' . esc_html__('Format', 'arnsmart-url-manager') . '</strong><em>' . esc_html(!empty($qr_status['format']) ? $qr_status['format'] : '—') . '</em></span>';
        echo '<span><strong>' . esc_html__('Print Ready', 'arnsmart-url-manager') . '</strong><em>' . (!empty($qr_status['print_ready']) ? esc_html__('Yes', 'arnsmart-url-manager') : esc_html__('No', 'arnsmart-url-manager')) . '</em></span>';
        echo '<span><strong>' . esc_html__('QR Exists', 'arnsmart-url-manager') . '</strong><em>' . (!empty($qr_status['exists']) ? esc_html__('Yes', 'arnsmart-url-manager') : esc_html__('No', 'arnsmart-url-manager')) . '</em></span>';
        echo '</div>';

        echo '<div class="linkix-short-card__meta2nd">';
        echo '<span><strong>' . esc_html__('Created', 'arnsmart-url-manager') . '</strong><em>' . esc_html($created_at ?: '—') . '</em></span>';
        echo '<span><strong>' . esc_html__('Updated', 'arnsmart-url-manager') . '</strong><em>' . esc_html($updated_at ?: '—') . '</em></span>';
        echo '<span><strong>' . esc_html__('Last Generated', 'arnsmart-url-manager') . '</strong><em>' . esc_html(!empty($qr_status['last_generated']) ? $qr_status['last_generated'] : '—') . '</em></span>';
        echo '</div>';

        if (!empty($qr_preview['error'])) {
            echo '<div class="linkix-short-card__notice">';
            echo '<span class="linkix-inline-error">' . esc_html($qr_preview['error']) . '</span>';
            echo '</div>';
        }

        echo '<div class="linkix-short-card__target">';
        echo '<span class="linkix-short-card__label">' . esc_html__('Target:', 'arnsmart-url-manager') . '</span> ';
        if ($target_host) {
            echo '<span class="linkix-short-card__host">' . esc_html($target_host) . '</span>';
        }
        echo ' | ';
        echo '<span class="linkix-short-card__label">' . esc_html__('Link:', 'arnsmart-url-manager') . '</span> ';
        echo '<code class="linkix-short-card__url">' . esc_html($card_target) . '</code>';
        echo '</div>';

        // Unified bottom action row.
        echo '<div class="linkix-short-card__actions linkix-short-card__actions--toolbar">';
        echo '<button type="button" class="button button-secondary linkix-copy-direct" data-copy="' . esc_attr($short_url) . '">' . esc_html__('Copy', 'arnsmart-url-manager') . '</button>';
        echo '<a class="button button-secondary" target="_blank" href="' . esc_url($short_url) . '">' . esc_html__('Open', 'arnsmart-url-manager') . '</a>';
        echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-shortlinks&shortlink_id=' . $row_id)) . '">' . esc_html__('Edit', 'arnsmart-url-manager') . '</a>';

        if ($target_url) {
            echo '<a class="button button-secondary button-link" target="_blank" href="' . esc_url($target_url) . '">' . esc_html__('Target', 'arnsmart-url-manager') . '</a>';
        }

        if (!empty($qr_preview['enabled'])) {
            echo '<a class="button button-primary" href="' . esc_url(Linkix_Shortlinks_Qr_Engine::download_url($row_id, 'png', 512)) . '">' . esc_html__('Download PNG', 'arnsmart-url-manager') . '</a>';
        }
        echo '</div>';

        echo '</div>';
        echo '</div>';
        echo '</article>';
    }
}
