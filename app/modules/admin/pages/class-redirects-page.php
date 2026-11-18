<?php
if (!defined('ABSPATH')) {
    exit;
}

class Linkix_Admin_Redirects_Page {
    const PER_PAGE = 50;
    /**
     * Register redirect form handlers before admin page output starts.
     *
     * @return void
     */
    public static function init() {
        add_action('admin_post_linkix_redirect_manage', [__CLASS__, 'handle_post']);
        add_action('admin_init', [__CLASS__, 'handle_legacy_post'], 1);
    }

    /**
     * Catch legacy admin.php redirect form submissions early to avoid headers-already-sent warnings.
     *
     * @return void
     */
    public static function handle_legacy_post() {
        if (!is_admin() || wp_doing_ajax()) {
            return;
        }

        if (empty($_POST['linkix_redirect_action'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in handle_post().
            return;
        }

        self::handle_post();
    }

    public static function render() {

        $edit_id = absint( class_exists('Linkix_Security') ? Linkix_Security::safe_get('redirect_id', 0) : 0 );
        $editing = $edit_id > 0 ? Linkix_Redirects_Repository::get($edit_id) : null;
        // Every rule can be reached: the list is paged and searched on the server (it showed only the latest 100).
        $search = sanitize_text_field(Linkix_Security::scalar(Linkix_Security::safe_get('s', '')));
        $total = Linkix_Redirects_Repository::count_matching($search);
        $total_pages = max(1, (int) ceil($total / self::PER_PAGE));
        $paged = min(max(1, absint(Linkix_Security::safe_get('paged', 1))), $total_pages);
        $rows = Linkix_Redirects_Repository::search($search, self::PER_PAGE, $paged);
        $summary = Linkix_Redirects_Repository::summary();

        Linkix_Admin_Layout::page_header(
            __('Redirects', 'arnsmart-url-manager'),
            __('Manage manual redirects from one place.', 'arnsmart-url-manager')
        );

        self::render_notice();

        echo '<div class="linkix-grid">';
        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html($editing ? __('Edit Redirect', 'arnsmart-url-manager') : __('Add Redirect', 'arnsmart-url-manager')) . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-redirect-form">';
        echo '<input type="hidden" name="action" value="linkix_redirect_manage" />';
        wp_nonce_field('linkix_redirect_save', 'linkix_redirect_nonce');
        echo '<input type="hidden" name="linkix_redirect_action" value="save" />';
        echo '<input type="hidden" name="redirect_id" value="' . esc_attr((string) ($editing->id ?? 0)) . '" />';

        echo '<p><label for="linkix_source_path"><strong>' . esc_html__('Source Path', 'arnsmart-url-manager') . '</strong></label><br />';
        echo '<input type="text" class="regular-text" id="linkix_source_path" name="source_path" placeholder="/old-page" value="' . esc_attr((string) ($editing->source_path ?? '')) . '" required /></p>';

        echo '<p><label for="linkix_target_url"><strong>' . esc_html__('Target URL', 'arnsmart-url-manager') . '</strong></label><br />';
        echo '<input type="url" class="regular-text" id="linkix_target_url" name="target_url" placeholder="https://example.com/new-page" value="' . esc_attr((string) ($editing->target_url ?? '')) . '" required /></p>';

        $current_code = (string) ($editing->redirect_code ?? '301');
        echo '<p><label for="linkix_redirect_code"><strong>' . esc_html__('Redirect Type', 'arnsmart-url-manager') . '</strong></label><br />';
        echo '<select id="linkix_redirect_code" name="redirect_code">';
        echo '<option value="301"' . selected($current_code, '301', false) . '>' . esc_html__('301 Permanent', 'arnsmart-url-manager') . '</option>';
        echo '<option value="302"' . selected($current_code, '302', false) . '>' . esc_html__('302 Temporary', 'arnsmart-url-manager') . '</option>';
        echo '</select></p>';

        echo '<p>';
        echo '<button class="button button-primary" type="submit">' . esc_html($editing ? __('Update Redirect', 'arnsmart-url-manager') : __('Save Redirect', 'arnsmart-url-manager')) . '</button> ';
        if ($editing) {
            echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=linkix-redirects')) . '">' . esc_html__('Add New', 'arnsmart-url-manager') . '</a>';
        }
        echo '</p>';
        echo '</form>';
        echo '</div>';

        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html__('Redirect Overview', 'arnsmart-url-manager') . '</h2>';
        echo '<ul class="linkix-list">';
        /* translators: %d: total number of redirects. */
        echo '<li>' . esc_html(sprintf(__('Total redirects: %d', 'arnsmart-url-manager'), (int) $summary['total'])) . '</li>';
        /* translators: %d: number of manually created redirects. */
        echo '<li>' . esc_html(sprintf(__('Manual redirects: %d', 'arnsmart-url-manager'), (int) $summary['manual'])) . '</li>';
        /* translators: %d: total number of redirect hits. */
        echo '<li>' . esc_html(sprintf(__('Total hits: %d', 'arnsmart-url-manager'), (int) $summary['hits'])) . '</li>';
        echo '</ul>';
        echo '</div>';
        echo '</div>';

        echo '<div class="linkix-panel linkix-panel--spaced">';
        echo '<h2>' . esc_html__('Redirect Records', 'arnsmart-url-manager') . '</h2>';
        Linkix_Admin_Layout::list_search('linkix-redirects', $search, __('Search source path or target…', 'arnsmart-url-manager'));
        if (!$rows) {
            echo '<p>' . esc_html__('No redirect records found yet.', 'arnsmart-url-manager') . '</p>';
        } else {
            echo '<div class="table-responsive"><table class="widefat striped"><thead><tr>';
            $headers = [
                __('Source', 'arnsmart-url-manager'),
                __('Target', 'arnsmart-url-manager'),
                __('Type', 'arnsmart-url-manager'),
                __('Origin', 'arnsmart-url-manager'),
                __('Hits', 'arnsmart-url-manager'),
                __('Created', 'arnsmart-url-manager'),
                __('Actions', 'arnsmart-url-manager'),
            ];
            foreach ($headers as $header) {
                echo '<th>' . esc_html($header) . '</th>';
            }
            echo '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $code = isset($row->redirect_code) ? (string) $row->redirect_code : '301';
                $origin = isset($row->origin_type) && (string) $row->origin_type === 'auto' ? __('Auto', 'arnsmart-url-manager') : __('Manual', 'arnsmart-url-manager');
                echo '<tr>';
                echo '<td><code>' . esc_html((string) $row->source_path) . '</code></td>';
                echo '<td><a href="' . esc_url((string) $row->target_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html((string) $row->target_url) . '</a></td>';
                echo '<td>' . esc_html($code) . '</td>';
                echo '<td>' . esc_html($origin) . '</td>';
                echo '<td>' . esc_html((string) ((int) $row->hits)) . '</td>';
                echo '<td>' . esc_html((string) $row->created_at) . '</td>';
                echo '<td>';
                echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-redirects&redirect_id=' . (int) $row->id)) . '">' . esc_html__('Edit', 'arnsmart-url-manager') . '</a> ';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-form-inline">';
                echo '<input type="hidden" name="action" value="linkix_redirect_manage" />';
                // Delete takes a nonce bound to its row: the page's save nonce no longer deletes any rule.
                wp_nonce_field('linkix_redirect_delete_' . (int) $row->id, 'linkix_redirect_nonce');
                echo '<input type="hidden" name="linkix_redirect_action" value="delete" />';
                echo '<input type="hidden" name="redirect_id" value="' . esc_attr((string) $row->id) . '" />';
                echo '<button class="button button-link-delete" type="submit">' . esc_html__('Delete', 'arnsmart-url-manager') . '</button>';
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
            Linkix_Admin_Layout::list_pagination('linkix-redirects', $search, $paged, $total_pages, $total);
        }
        echo '</div>';

        Linkix_Admin_Layout::page_footer();
    }

    public static function handle_post() {
        if ( 'POST' !== strtoupper( (string) Linkix_Security::server_value( 'REQUEST_METHOD', '' ) ) ) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        // Only the exact button values run an action; Delete takes the nonce of its own row.
        $action = Linkix_Security::allowed_action(Linkix_Security::safe_post('linkix_redirect_action', ''), ['save', 'delete'], '');
        if ($action === '') {
            return;
        }
        $id = absint(Linkix_Security::safe_post('redirect_id', 0));
        check_admin_referer($action === 'delete' ? 'linkix_redirect_delete_' . $id : 'linkix_redirect_save', 'linkix_redirect_nonce');

        if (class_exists('Linkix_Schema')) {
            Linkix_Schema::maybe_install();
        }

        if ($action === 'delete') {
            if ($id > 0) {
                Linkix_Redirects_Repository::delete($id);
                self::set_notice('success', __('Redirect deleted.', 'arnsmart-url-manager'));
            }
            wp_safe_redirect(admin_url('admin.php?page=linkix-redirects'));
            exit;
        }

        if ($action === 'save') {
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- The redirect write nonce was checked above.
            $source_path = is_string($_POST['source_path'] ?? null) ? Linkix_Security::redirect_path(wp_unslash($_POST['source_path'])) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- redirect_path() sanitizes the path while preserving escapes.
            $target_url = is_string($_POST['target_url'] ?? null) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '';
            // phpcs:enable WordPress.Security.NonceVerification.Missing
            $redirect_code = class_exists('Linkix_Admin_Request') ? Linkix_Admin_Request::text('redirect_code', '301') : '301';

            if ($source_path === '' || !in_array($redirect_code, ['301', '302'], true) || Linkix_Security::validate_redirect_url($target_url) === '') {
                self::set_notice('error', __('Please provide a valid source path, target URL, and redirect type.', 'arnsmart-url-manager'));
                wp_safe_redirect(admin_url('admin.php?page=linkix-redirects'));
                exit;
            }

            $result = Linkix_Redirects_Repository::save([
                'id' => $id,
                'source_path' => $source_path,
                'target_url' => $target_url,
                'redirect_code' => $redirect_code,
                'status' => 'active',
                'origin_type' => 'manual',
            ]);

            if (is_wp_error($result)) {
                self::set_notice('error', $result->get_error_message());
                wp_safe_redirect(admin_url('admin.php?page=linkix-redirects'));
                exit;
            }

            self::set_notice('success', $id > 0 ? __('Redirect updated.', 'arnsmart-url-manager') : __('Redirect saved.', 'arnsmart-url-manager'));
            wp_safe_redirect(admin_url('admin.php?page=linkix-redirects'));
            exit;
        }
    }

    private static function set_notice($type, $message) {
        set_transient('linkix_redirect_notice', [
            'type' => sanitize_key($type),
            'message' => sanitize_text_field($message),
        ], 60);
    }

    private static function render_notice() {
        $notice = get_transient('linkix_redirect_notice');
        if (!is_array($notice) || empty($notice['message'])) {
            return;
        }
        delete_transient('linkix_redirect_notice');
        $class = !empty($notice['type']) && $notice['type'] === 'error' ? 'notice notice-error' : 'notice notice-success';
        echo '<div class="' . esc_attr($class) . ' is-dismissible"><p>' . esc_html((string) $notice['message']) . '</p></div>';
    }
}
