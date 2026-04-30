<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Option-backed storage and file lifecycle helpers for custom QR items.
 */
class Linkix_Admin_Custom_QR_Store {

public static function option_key() {
        return 'linkix_custom_qr_items';
    }

public static function items() {
        $items = get_option(self::option_key(), []);
        
        if (!is_array($items)) {
            return [];
        }
        
        $normalized = [];
        
        foreach ($items as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            
            $id = sanitize_key((string) ($item['id'] ?? $key));
            
            if ($id === '') {
                continue;
            }
            
            $normalized[$id] = [
                'id' => $id,
                'label' => sanitize_text_field((string) ($item['label'] ?? '')),
                'content' => Linkix_Security::safe_text_blob((string) ($item['content'] ?? ''), 4000),
                'size' => 512,
                'scan_text' => sanitize_text_field((string) ($item['scan_text'] ?? '')),
                'created_at' => sanitize_text_field((string) ($item['created_at'] ?? '')),
                'updated_at' => sanitize_text_field((string) ($item['updated_at'] ?? '')),
                'share_url' => esc_url_raw((string) ($item['share_url'] ?? ''), ['http','https']),
            ];
        }
        
        return $normalized;
    }

public static function save_items(array $items) {
        update_option(self::option_key(), $items, false);
    }

public static function redirect($message = '') {
        $args = ['page' => 'linkix-qr-studio'];
        
        if ($message !== '') {
            $args['linkix_notice'] = rawurlencode((string) $message);
        }
        
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

public static function file_bundle($item_id, $size = null) {
        $size = class_exists('Linkix_Shortlinks_Qr_Engine') 
            ? 512 
            : 512;
            
        $safe = sanitize_title((string) $item_id);
        
        if ($safe === '') {
            $safe = 'custom-qr';
        }
        
        $png_dir = class_exists('Linkix_Shortlinks_Qr_Engine') 
            ? Linkix_Shortlinks_Qr_Engine::base_dir('custom/png') 
            : trailingslashit(wp_upload_dir()['basedir']) . 'linkix/qr/custom/png';
            
        $png_url = class_exists('Linkix_Shortlinks_Qr_Engine') 
            ? trailingslashit(Linkix_Shortlinks_Qr_Engine::base_url('custom/png')) . $safe . '-' . $size . '.png' 
            : '';
            
        return [
            'size' => $size,
            'png_file' => trailingslashit($png_dir) . $safe . '-' . $size . '.png',
            'png_url' => $png_url,
        ];
    }

public static function generate_files($item_id, $text, $size = null, $force = false) {
        if (!class_exists('Linkix_Shortlinks_Qr_Engine')) {
            return new WP_Error(
                'linkix_qr_engine_missing', 
                __('QR engine is not available.', 'arnsmart-url-manager')
            );
        }
        
        $bundle = self::file_bundle($item_id, $size);
        
        // Check if files already exist
        if (!$force) {
            $png_ok = file_exists($bundle['png_file']) && filesize($bundle['png_file']) > 32;
            if ($png_ok) {
                return $bundle;
            }
        }
        
        // Generate PNG
        $png = Linkix_Shortlinks_Qr_Engine::png_binary_for_text((string) $text, $bundle['size']);
        
        if (!is_wp_error($png) && is_string($png) && strlen($png) > 32) {
            Linkix_Shortlinks_Qr_Engine::persist_png_contents($bundle['png_file'], $png);
        }
        
        // Verify generation
        $png_ok = file_exists($bundle['png_file']) && filesize($bundle['png_file']) > 32;
        if (!$png_ok) {
            return new WP_Error(
                'linkix_custom_qr_failed', 
                __('Custom QR generation failed.', 'arnsmart-url-manager')
            );
        }
        
        return $bundle;
    }

public static function metrics() {
        $items = self::items();
        $count = count($items);
        $last = '—';
        $share_ready = 0;
        
        foreach ($items as $item) {
            // Find latest update
            if (!empty($item['updated_at']) && 
                ($last === '—' || strtotime((string) $item['updated_at']) > strtotime((string) $last))) {
                $last = (string) $item['updated_at'];
            }
            
            // Count share-ready items
            if (!empty($item['share_url'])) {
                $share_ready++;
            }
        }
        
        return [
            'count' => $count, 
            'last_updated' => $last, 
            'share_ready' => $share_ready
        ];
    }
}
