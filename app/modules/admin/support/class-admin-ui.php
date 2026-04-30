<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Shared UI primitives used across Linkix admin pages.
 */
class Linkix_Admin_UI {

public static function render_cards(array $cards) {
        echo '<div class="linkix-cards">';
        
        foreach ($cards as $label => $value) {
            echo '<div class="linkix-card">';
            echo '<h2>' . esc_html($label) . '</h2>';
            echo '<strong>' . esc_html((string) $value) . '</strong>';
            echo '</div>';
        }
        
        echo '</div>';
    }

public static function build_table(array $rows, array $columns) {
        if (empty($rows)) {
            return '<p>' . esc_html__('No records yet.', 'arnsmart-url-manager') . '</p>';
        }
        
        ob_start();
        
        echo '<div class="linkix-table-wrap"><table class="widefat striped">';
        echo '<thead><tr>';
        
        foreach ($columns as $column => $label) {
            echo '<th>' . esc_html($label) . '</th>';
        }
        
        echo '</tr></thead><tbody>';
        
        foreach ($rows as $row) {
            $row = (array) $row;
            echo '<tr>';
            
            foreach ($columns as $column => $label) {
                $value = isset($row[$column]) ? (string) $row[$column] : '';
                
                // Special handling for slug column
                if ($column === 'slug' && $value !== '') {
                    $short = Linkix_Shortlinks_Service::short_url($value);
                    echo '<td><a href="' . esc_url($short) . '" target="_blank"><code>' . esc_html($value) . '</code></a></td>';
                } 
                // Special handling for URL columns
                elseif (strpos($column, 'url') !== false) {
                    echo '<td>' . ($value !== '' ? '<code>' . esc_html($value) . '</code>' : '&mdash;') . '</td>';
                } 
                // Default handling
                else {
                    echo '<td>' . ($value !== '' ? esc_html($value) : '&mdash;') . '</td>';
                }
            }
            
            echo '</tr>';
        }
        
        echo '</tbody></table></div>';
        
        return (string) ob_get_clean();
    }
}
