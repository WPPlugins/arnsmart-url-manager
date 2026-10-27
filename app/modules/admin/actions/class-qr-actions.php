<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * POST action handlers for QR workflows.
 */
class Linkix_Admin_QR_Actions {

    protected static function get_value(string $key, $default = null) {
        return Linkix_Security::safe_get($key, $default);
    }

    protected static function post_value(string $key, $default = null) {
        return Linkix_Security::safe_post($key, $default);
    }

    protected static function render_html_response(string $html): void {
        echo wp_kses_post($html);
        exit;
    }


public static function handle_qr_download() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized request.', 'arnsmart-url-manager'));
        }
        
        $shortlink_id = absint(self::get_value('shortlink_id', 0));
        $format = 'png';
        $size = 512;
        
        check_admin_referer('linkix_qr_download_' . $shortlink_id);
        
        $row = class_exists('Linkix_Shortlinks_Repository') 
            ? Linkix_Shortlinks_Repository::get($shortlink_id) 
            : null;
            
        if (!$row) {
            wp_die(esc_html__('Shortlink not found.', 'arnsmart-url-manager'));
        }
        
        $short_url = Linkix_Shortlinks_Service::short_url((string) $row->slug);
        $filename = 'linkix-qr-' . sanitize_file_name((string) $row->slug) . '.' . $format;

        // Try to get existing file
        $generated = Linkix_Shortlinks_Qr_Engine::generate_local(
            (int) $row->id, 
            (string) $row->slug, 
            $short_url, 
            $size, 
            false
        );
        
        $file = is_array($generated) ? ($generated['png_file'] ?? '') : '';
        
        if (is_string($file) && $file !== '' && file_exists($file)) {
            Linkix_Security::stream_local_file($file, 'image/png', $filename);
        }

        // Generate on the fly
        $png = Linkix_Shortlinks_Qr_Engine::png_binary_for_text((string) $short_url, $size);
        
        if (is_wp_error($png)) {
            wp_die(esc_html($png->get_error_message()));
        }
        
        Linkix_Security::output_png_download($filename, (string) $png);
    }




protected static function bulk_selected_rows() {
        // The selection is an array (shortlink_ids[]); Linkix_Security::safe_request() reads single text values only.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- handle_qr_bulk() verified the nonce.
        $ids = isset($_REQUEST['shortlink_ids']) ? array_map('absint', (array) wp_unslash($_REQUEST['shortlink_ids'])) : [];

        $ids = array_values(array_filter($ids));
        $rows = [];
        
        foreach ($ids as $id) {
            $row = Linkix_Shortlinks_Repository::get($id);
            if ($row) $rows[] = $row;
        }
        
        return $rows;
    }

protected static function redirect_notice($message) {
        $url = add_query_arg(
            ['page' => 'linkix-shortlinks', 'linkix_notice' => rawurlencode((string) $message)], 
            admin_url('admin.php')
        );
        
        wp_safe_redirect($url);
        exit;
    }

public static function handle_qr_bulk() {
        if (!current_user_can('manage_options') || !class_exists('Linkix_Shortlinks_Qr_Engine')) {
            wp_die( esc_html__( 'Forbidden.', 'arnsmart-url-manager' ) );
        }
        
        check_admin_referer('linkix_qr_bulk');
        
        $rows = self::bulk_selected_rows();
        
        if (empty($rows)) {
            self::redirect_notice(__('No shortlinks were selected.', 'arnsmart-url-manager'));
        }
        
        $action = Linkix_Security::allowed_action(
            self::post_value('bulk_action', 'generate'), 
            ['generate','regenerate','export_png'], 
            'generate'
        );
        
        $size = 512;
        
        // Handle print sheet
        
        // Check ZipArchive for exports
        if (!class_exists('ZipArchive') && $action === 'export_png') {
            self::redirect_notice(__('ZipArchive is not available on this server.', 'arnsmart-url-manager'));
        }
        
        $count = 0;
        
        // Generate/regenerate
        if (in_array($action, ['generate','regenerate','export_png'], true)) {
            foreach ($rows as $row) {
                $short_url = Linkix_Shortlinks_Service::short_url((string) $row->slug);
                $generated = Linkix_Shortlinks_Qr_Engine::generate_local(
                    (int) $row->id, 
                    (string) $row->slug, 
                    $short_url, 
                    $size, 
                    $action === 'regenerate'
                );
                
                if (!is_wp_error($generated)) $count++;
            }
        }
        
        // Handle exports
        if ($action === 'export_png') {
            $zip = new ZipArchive();
            $tmp = wp_tempnam('linkix-qr-bulk.zip');
            
            if (!$tmp || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                self::redirect_notice(__('Could not prepare the bulk export archive.', 'arnsmart-url-manager'));
            }
            
            $ext = 'png';
            
            foreach ($rows as $row) {
                $status = Linkix_Shortlinks_Qr_Engine::status_for_row($row, $size);
                $file = $status['paths']['png_file'];
                
                if (file_exists($file)) {
                    $zip->addFile($file, 'linkix-qr-' . sanitize_file_name((string) $row->slug) . '.' . $ext);
                }
            }
            
            $zip->close();
            
            Linkix_Security::send_download_headers(
                'application/zip', 
                'linkix-' . $ext . '-bulk-export.zip', 
                filesize($tmp)
            );
            
            Linkix_Security::output_file_download(
                'application/zip',
                'linkix-' . $ext . '-bulk-export.zip',
                $tmp
            );
        }
        
        /* translators: %d: number of processed shortlinks. */
        self::redirect_notice(sprintf(__('Bulk QR action completed for %d shortlinks.', 'arnsmart-url-manager'), $count));
    }

public static function handle_qr_maintenance() {
        if (!current_user_can('manage_options') || !class_exists('Linkix_Shortlinks_Qr_Engine')) {
            wp_die( esc_html__( 'Forbidden.', 'arnsmart-url-manager' ) );
        }
        
        check_admin_referer('linkix_qr_maintenance');
        
        $rows = Linkix_Shortlinks_Repository::recent(500);
        $action = Linkix_Security::allowed_action(
            self::post_value('maintenance_action', 'scan_missing'), 
            ['scan_missing','regenerate_missing','cleanup_orphans','rebuild_all'], 
            'scan_missing'
        );
        
        if ($action === 'scan_missing') {
            $missing = Linkix_Shortlinks_Qr_Engine::scan_missing_ids($rows);
            /* translators: %d: number of shortlinks missing QR assets. */
            self::redirect_notice(sprintf(__('Missing QR scan completed. %d shortlinks need regeneration.', 'arnsmart-url-manager'), count($missing)));
        }
        
        if ($action === 'regenerate_missing') {
            $done = Linkix_Shortlinks_Qr_Engine::regenerate_missing($rows);
            /* translators: %d: number of regenerated shortlinks. */
            self::redirect_notice(sprintf(__('Regenerated missing QR assets for %d shortlinks.', 'arnsmart-url-manager'), $done));
        }
        
        if ($action === 'cleanup_orphans') {
            $removed = Linkix_Shortlinks_Qr_Engine::cleanup_orphans($rows);
            /* translators: %d: number of removed files. */
            self::redirect_notice(sprintf(__('Removed %d orphan QR files.', 'arnsmart-url-manager'), $removed));
        }
        
        if ($action === 'rebuild_all') {
            $done = Linkix_Shortlinks_Qr_Engine::rebuild_all($rows);
            /* translators: %d: number of rebuilt shortlinks. */
            self::redirect_notice(sprintf(__('Rebuilt QR assets for %d shortlinks.', 'arnsmart-url-manager'), $done));
        }
        
        self::redirect_notice(__('No maintenance action was executed.', 'arnsmart-url-manager'));
    }

public static function handle_custom_qr_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized request.', 'arnsmart-url-manager'));
        }
        
        check_admin_referer('linkix_custom_qr_save');
        
        $label = sanitize_text_field((string) self::post_value('label', ''));
        $content = Linkix_Security::safe_text_blob(self::post_value('content', ''), 4000);
        $size = Linkix_Security::normalize_size(self::post_value('size', 320), 320);
        $scan_text = sanitize_text_field((string) self::post_value('scan_text', ''));
        
        if ($label === '' || $content === '') {
            Linkix_Admin_Custom_QR_Store::redirect(__('Label and content are required.', 'arnsmart-url-manager'));
        }

        $id = 'cqr-' . strtolower(wp_generate_password(10, false, false));
        $bundle = Linkix_Admin_Custom_QR_Store::generate_files($id, $content, $size, true);
        
        if (is_wp_error($bundle)) {
            Linkix_Admin_Custom_QR_Store::redirect($bundle->get_error_message());
        }
        
        $items = Linkix_Admin_Custom_QR_Store::items();
        
        $items[$id] = [
            'id' => $id,
            'label' => $label,
            'content' => $content,
            'size' => class_exists('Linkix_Shortlinks_Qr_Engine') 
                ? Linkix_Shortlinks_Qr_Engine::normalized_size($size) 
                : $size,
            'scan_text' => $scan_text,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
            'share_url' => (string) ($bundle['png_url'] ?? ''),
        ];
        
        Linkix_Admin_Custom_QR_Store::save_items($items);
        Linkix_Admin_Custom_QR_Store::redirect(__('Custom QR code created.', 'arnsmart-url-manager'));
    }

public static function handle_custom_qr_delete() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized request.', 'arnsmart-url-manager'));
        }
        
        $item_id = sanitize_key((string) self::post_value('item_id', ''));
        check_admin_referer('linkix_custom_qr_delete_' . $item_id);
        
        $items = Linkix_Admin_Custom_QR_Store::items();
        
        if (!isset($items[$item_id])) {
            Linkix_Admin_Custom_QR_Store::redirect(__('Saved QR item could not be found.', 'arnsmart-url-manager'));
        }
        
        $bundle = Linkix_Admin_Custom_QR_Store::file_bundle($item_id, (int) ($items[$item_id]['size'] ?? 320));
        
        // Delete files
        if (!empty($bundle['png_file']) && file_exists($bundle['png_file'])) {
            Linkix_Security::delete_file((string) $bundle['png_file']);
        }
        
        
        unset($items[$item_id]);
        Linkix_Admin_Custom_QR_Store::save_items($items);
        Linkix_Admin_Custom_QR_Store::redirect(__('Custom QR code deleted.', 'arnsmart-url-manager'));
    }


public static function handle_custom_qr_download() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized request.', 'arnsmart-url-manager'));
        }

        $item_id = sanitize_key((string) self::get_value('item_id', ''));
        check_admin_referer('linkix_custom_qr_download_' . $item_id);

        $items = Linkix_Admin_Custom_QR_Store::items();
        if (!isset($items[$item_id])) {
            wp_die(esc_html__('Saved QR item could not be found.', 'arnsmart-url-manager'));
        }

        $item = $items[$item_id];
        $label = (string) ($item['label'] ?? $item_id);
        $download_base = 'linkix-custom-qr-' . sanitize_file_name($label);
        $bundle = Linkix_Admin_Custom_QR_Store::generate_files(
            $item_id,
            (string) ($item['content'] ?? ''),
            512,
            false
        );

        if (is_wp_error($bundle)) {
            wp_die(esc_html($bundle->get_error_message()));
        }

        $file = (string) ($bundle['png_file'] ?? '');
        if ($file === '' || !file_exists($file)) {
            wp_die(esc_html__('QR asset file is missing.', 'arnsmart-url-manager'));
        }

        Linkix_Security::stream_local_file($file, 'image/png', $download_base . '.png');
    }
}
