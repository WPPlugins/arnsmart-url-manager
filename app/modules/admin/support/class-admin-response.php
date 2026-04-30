<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

class Linkix_Admin_Response {
    public static function format_panel_response($post_id) {
        $short = Linkix_Shortlinks_Service::panel_data($post_id);
        $row = $short['row'];

        return [
            'main_url' => $short['main_url'],
            'short_url' => $row ? Linkix_Shortlinks_Service::short_url($row->slug) : '',
            'slug' => $row ? $row->slug : '',
            'link_id' => $row ? (int) $row->id : 0,
            'status' => $row ? ucfirst($row->status) : 'Not created',
            'hits' => $row ? intval($row->click_count) : 0,
            'redirect_count' => intval($short['redirect_count']),
            'post_id' => intval($post_id),
        ];
    }
}
