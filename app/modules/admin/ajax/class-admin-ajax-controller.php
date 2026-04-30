<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * AJAX endpoint controller for admin-side interactions.
 */
class Linkix_Admin_Ajax_Controller {

public static function ajax_create_shortlink() {
        check_ajax_referer('linkix_admin', 'nonce');
        
        $post_id = Linkix_Admin_Request::post_id();
        
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(['message'=>'Unauthorized']);
        }
        
        $row = Linkix_Shortlinks_Service::get_or_create_for_post($post_id);
        
        if (is_wp_error($row)) {
            wp_send_json_error(['message'=>$row->get_error_message()]);
        }
        
        wp_send_json_success(Linkix_Admin_Response::format_panel_response($post_id));
    }

public static function ajax_regenerate_shortlink() {
        check_ajax_referer('linkix_admin', 'nonce');
        
        $post_id = Linkix_Admin_Request::post_id();
        
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(['message'=>'Unauthorized']);
        }
        
        $row = Linkix_Shortlinks_Service::regenerate_for_post($post_id);
        
        if (is_wp_error($row)) {
            wp_send_json_error(['message'=>$row->get_error_message()]);
        }
        
        wp_send_json_success(Linkix_Admin_Response::format_panel_response($post_id));
    }


public static function ajax_analyze_advisor() {
        check_ajax_referer('linkix_admin', 'nonce');
        
        $post_id = Linkix_Admin_Request::post_id();
        $title = Linkix_Admin_Request::text('title', '');
        $custom_path = Linkix_Admin_Request::path('custom_path', '');
        
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }
        
        $post = get_post($post_id);
        
        if (!$post) {
            wp_send_json_error(['message' => 'Post not found']);
        }
        
        $result = Linkix_Advisor_Service::analyze([
            'post_id' => $post_id,
            'post_type' => $post->post_type,
            'title' => $title !== '' ? $title : $post->post_title,
            'path' => $custom_path,
        ]);
        
        wp_send_json_success($result);
    }

public static function ajax_run_url_health_scan() {
        check_ajax_referer('linkix_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }
        
        $count = Linkix_Admin_Url_Health_Page::run_url_health_scan(500);
        
        wp_send_json_success([
            'count' => $count,
            'last_scan' => get_option('linkix_url_health_last_scan', ''),
            'summary' => Linkix_Admin_Url_Health_Page::get_url_health_summary(),
        ]);
    }

}
