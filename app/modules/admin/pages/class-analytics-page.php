<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Admin page renderer.
 */
class Linkix_Admin_Analytics_Page {

public static function render() {
        if (!current_user_can('manage_options')) return;
        
        $data = class_exists('Linkix_Analytics_Reporter') 
            ? Linkix_Analytics_Reporter::dashboard_data() 
            : [];
            
        Linkix_Admin_Layout::page_header(
            __('Analytics', 'arnsmart-url-manager'), 
            __('Reporting & Analytics shows usage and technical activity across short links, redirects, blocked conflicts, and unresolved requests.', 'arnsmart-url-manager')
        );
        
        // Summary cards
        if (!empty($data['summary'])) {
            Linkix_Admin_UI::render_cards([
                __('Total Events', 'arnsmart-url-manager') => (int) ($data['summary']['total_events'] ?? 0),
                __('Total Clicks', 'arnsmart-url-manager') => (int) ($data['summary']['total_clicks'] ?? 0),
                __('Unique Clicks', 'arnsmart-url-manager') => (int) ($data['summary']['unique_clicks'] ?? 0),
                __('Unresolved Requests', 'arnsmart-url-manager') => (int) ($data['summary']['unresolved_requests'] ?? 0),
            ]);
        }

        // Helper function for rendering lists
        $render_list = static function(array $rows, array $labels) {
            if (empty($rows)) {
                return '<p>' . esc_html__('No records yet.', 'arnsmart-url-manager') . '</p>';
            }
            
            $html = '<div class="linkix-stacked-list">';
            
            foreach ($rows as $row) {
                $html .= '<article class="linkix-list-card">';
                $first = true;
                
                foreach ($labels as $key => $label) {
                    $value = isset($row[$key]) ? (string) $row[$key] : '—';
                    
                    if ($first) {
                        $html .= '<div class="linkix-list-card__head"><strong>' . esc_html($value) . '</strong></div>';
                        $first = false;
                    } else {
                        $html .= '<div class="linkix-list-card__meta">';
                        $html .= '<span><strong>' . esc_html($label) . '</strong><em>' . esc_html($value) . '</em></span>';
                        $html .= '</div>';
                    }
                }
                
                $html .= '</article>';
            }
            
            $html .= '</div>';
            return $html;
        };

        // Top sections
        echo '<div class="linkix-grid linkix-analytics-sections">';
        
        // Top shortlinks
        echo '<div class="linkix-panel"><h2>' . esc_html__('Top short links', 'arnsmart-url-manager') . '</h2>';
        $short_rows = array_map(static function($row){ return [
            'group_key' => $row['group_key'],
            'total_hits' => $row['total_hits'],
            'unique_hits' => $row['unique_hits'],
            'last_seen_at' => $row['last_seen_at'],
            'last_source_type' => $row['last_source_type'],
            'last_device_type' => $row['last_device_type'],
        ]; }, (array) ($data['top_shortlinks'] ?? []));
        
        echo wp_kses_post($render_list($short_rows, [
            'group_key' => __('Slug', 'arnsmart-url-manager'),
            'total_hits' => __('Hits', 'arnsmart-url-manager'),
            'unique_hits' => __('Unique', 'arnsmart-url-manager'),
            'last_seen_at' => __('Last hit', 'arnsmart-url-manager'),
            'last_source_type' => __('Source', 'arnsmart-url-manager'),
            'last_device_type' => __('Device', 'arnsmart-url-manager'),
        ]));
        echo '</div>';
        
        // Top redirects
        echo '<div class="linkix-panel"><h2>' . esc_html__('Top redirects', 'arnsmart-url-manager') . '</h2>';
        $redirect_rows = array_map(static function($row){ return [
            'group_key' => $row['group_key'],
            'total_hits' => $row['total_hits'],
            'unique_hits' => $row['unique_hits'],
            'last_seen_at' => $row['last_seen_at'],
            'last_source_type' => $row['last_source_type'],
            'last_device_type' => $row['last_device_type'],
        ]; }, (array) ($data['top_redirects'] ?? []));
        
        echo wp_kses_post($render_list($redirect_rows, [
            'group_key' => __('Source path', 'arnsmart-url-manager'),
            'total_hits' => __('Hits', 'arnsmart-url-manager'),
            'unique_hits' => __('Unique', 'arnsmart-url-manager'),
            'last_seen_at' => __('Last hit', 'arnsmart-url-manager'),
            'last_source_type' => __('Source', 'arnsmart-url-manager'),
            'last_device_type' => __('Device', 'arnsmart-url-manager'),
        ]));
        echo '</div>';
        echo '</div>';

        // More analytics sections
        echo '<div class="linkix-grid linkix-analytics-sections">';
        
        // Recent activity
        echo '<div class="linkix-panel"><h2>' . esc_html__('Recent activity', 'arnsmart-url-manager') . '</h2>';
        $activity_rows = array_map(static function($row){ return [
            'event_type' => $row['event_type'],
            'group_type' => $row['group_type'],
            'group_key' => $row['group_key'],
            'source_type' => $row['source_type'],
            'device_type' => $row['device_type'],
            'created_at' => $row['created_at'],
        ]; }, (array) ($data['recent_activity'] ?? []));
        
        echo wp_kses_post($render_list($activity_rows, [
            'event_type' => __('Event', 'arnsmart-url-manager'),
            'group_type' => __('Group', 'arnsmart-url-manager'),
            'group_key' => __('Target', 'arnsmart-url-manager'),
            'source_type' => __('Source', 'arnsmart-url-manager'),
            'device_type' => __('Device', 'arnsmart-url-manager'),
            'created_at' => __('Time', 'arnsmart-url-manager'),
        ]));
        echo '</div>';
        
        // Breakdowns
        echo '<div class="linkix-panel"><h2>' . esc_html__('Breakdowns', 'arnsmart-url-manager') . '</h2>';
        echo '<div class="linkix-breakdown-block">';
        echo '<h3>' . esc_html__('Source breakdown', 'arnsmart-url-manager') . '</h3>';
        echo wp_kses_post(Linkix_Admin_UI::build_table((array) ($data['source_breakdown'] ?? []), ['label' => __('Source', 'arnsmart-url-manager'), 'total' => __('Events', 'arnsmart-url-manager')]));
        echo '</div>';
        
        echo '<div class="linkix-breakdown-block">';
        echo '<h3>' . esc_html__('Device breakdown', 'arnsmart-url-manager') . '</h3>';
        echo wp_kses_post(Linkix_Admin_UI::build_table((array) ($data['device_breakdown'] ?? []), ['label' => __('Device', 'arnsmart-url-manager'), 'total' => __('Events', 'arnsmart-url-manager')]));
        echo '</div>';
        
        echo '<div class="linkix-breakdown-block">';
        echo '<h3>' . esc_html__('Last 14 days', 'arnsmart-url-manager') . '</h3>';
        echo wp_kses_post(Linkix_Admin_UI::build_table((array) ($data['activity_trend'] ?? []), ['day' => __('Day', 'arnsmart-url-manager'), 'total' => __('Events', 'arnsmart-url-manager')]));
        echo '</div>';
        echo '</div>';
        echo '</div>';
        
        Linkix_Admin_Layout::page_footer();
    }
}
