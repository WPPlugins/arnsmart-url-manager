<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * URL Health admin page and scan helpers.
 */
class Linkix_Admin_Url_Health_Page {
    protected static function sql_table(): string {
        return esc_sql( self::table() );
    }


public static function url_health_table() {
        global $wpdb;
        return $wpdb->prefix . 'linkix_url_health';
    }

public static function run_url_health_scan($limit = 500) {
        global $wpdb;
        $table = self::url_health_table();
        $rows = Linkix_Advisor_Service::scan_posts($limit);
        $now = current_time('mysql');
        
        foreach ($rows as $row) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->replace(
                $table, 
                [
                    'post_id' => (int) $row['post_id'],
                    'post_type' => (string) $row['post_type'],
                    'intent' => (string) $row['intent'],
                    'title' => (string) $row['title'],
                    'url' => (string) $row['url'],
                    'routing_safety' => (int) $row['routing_safety'],
                    'routing_label' => (string) $row['routing_label'],
                    'readability_score' => (int) $row['readability_score'],
                    'readability_label' => (string) $row['readability_label'],
                    'alignment_label' => (string) $row['alignment_label'],
                    'risk' => (string) $row['risk'],
                    'conflict_status' => (string) $row['conflict_status'],
                    'depth' => (int) $row['depth'],
                    'issues' => maybe_serialize((array) $row['issues']),
                    'scanned_at' => $now,
                ], 
                ['%d','%s','%s','%s','%s','%d','%s','%d','%s','%s','%s','%s','%d','%s','%s']
            );
        }
        
        update_option('linkix_url_health_last_scan', $now, false);
        
        return count($rows);
    }

public static function get_url_health_rows($filters = []) {
        global $wpdb;
        $table = self::url_health_table();

        $post_type = (!empty($filters['post_type']) && $filters['post_type'] !== 'all') ? sanitize_key($filters['post_type']) : '';
        $risk      = (!empty($filters['risk']) && $filters['risk'] !== 'all') ? sanitize_text_field($filters['risk']) : '';
        $issue     = (!empty($filters['issue']) && $filters['issue'] !== 'all') ? '%' . $wpdb->esc_like(sanitize_text_field($filters['issue'])) . '%' : '';
        $score     = (!empty($filters['score']) && in_array($filters['score'], ['readable', 'heavy'], true)) ? $filters['score'] : '';

        $is_readable = ('readable' === $score) ? 1 : 0;
        $is_heavy    = ('heavy' === $score) ? 1 : 0;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                WHERE (%s = '' OR post_type = %s)
                AND (%s = '' OR risk = %s)
                AND (%s = '' OR issues LIKE %s)
                AND (
                    (%d = 0 AND %d = 0)
                    OR (%d = 1 AND readability_score >= 72)
                    OR (%d = 1 AND readability_score < 72)
                )
                ORDER BY conflict_status DESC, readability_score ASC, scanned_at DESC, post_id DESC",
                $post_type,
                $post_type,
                $risk,
                $risk,
                $issue,
                $issue,
                $is_readable,
                $is_heavy,
                $is_readable,
                $is_heavy
            ),
            ARRAY_A
        ) ?: [];

        // Unserialize issues
        foreach ($rows as &$row) {
            $row['issues'] = maybe_unserialize($row['issues']);
            if (!is_array($row['issues'])) {
                $row['issues'] = [];
            }
        }

        return $rows;
    }

public static function get_url_health_summary() {
        global $wpdb;
        $table = self::url_health_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results("SELECT routing_safety, readability_score, risk, conflict_status FROM {$table}", ARRAY_A) ?: [];
        
        $summary = [
            'total' => count($rows),
            'safe' => 0,
            'readable' => 0,
            'long_valid' => 0,
            'conflicts' => 0,
            'duplicates' => 0,
        ];
        
        foreach ($rows as $row) {
            if ((string) $row['conflict_status'] === 'No hard conflict') {
                $summary['safe']++;
            }
            
            if ((int) $row['readability_score'] >= 72) {
                $summary['readable']++;
            } else {
                $summary['long_valid']++;
            }
            
            if ((string) $row['conflict_status'] !== 'No hard conflict') {
                $summary['conflicts']++;
            }
            
            if (in_array((string) $row['risk'], ['Medium', 'High'], true)) {
                $summary['duplicates']++;
            }
        }
        
        return $summary;
    }

public static function get_url_health_post_types() {
        $post_types = get_post_types(['public' => true], 'objects');
        $items = ['all' => 'All post types'];
        
        foreach ($post_types as $key => $object) {
            $items[$key] = $object->labels->singular_name ?: $key;
        }
        
        return $items;
    }

public static function render() {
        if (!current_user_can('manage_options')) return;

        $post = class_exists('Linkix_Security') ? Linkix_Security::post_array() : [];
        $get = class_exists('Linkix_Security') ? Linkix_Security::get_array() : [];

        // Handle scan submission
        if (!empty($post['linkix_run_url_health_scan']) && check_admin_referer('linkix_url_health_scan')) {
            $count = self::run_url_health_scan(500);
            echo '<div class="notice notice-success inline"><p>' . 
                 esc_html(sprintf('URL Health scan completed. %d URLs were refreshed.', $count)) . 
                 '</p></div>';
        }

        $filters = [
            'post_type' => sanitize_key((string) ($get['post_type_filter'] ?? 'all')),
            'risk' => sanitize_text_field((string) ($get['risk_filter'] ?? 'all')),
            'score' => sanitize_text_field((string) ($get['score_filter'] ?? 'all')),
            'issue' => sanitize_text_field((string) ($get['issue_filter'] ?? 'all')),
        ];

        $last_scan = get_option('linkix_url_health_last_scan', '');
        $summary = self::get_url_health_summary();
        $rows = self::get_url_health_rows($filters);

        Linkix_Admin_Layout::page_header(
            'URL Health', 
            'Intent-aware URL Health keeps routing safety separate from readability, avoids false duplicate alarms, and presents snapshots in a more compact card layout.'
        );
        
        // Toolbar
        echo '<div class="linkix-toolbar">';
        echo '<form method="post" class="linkix-inline-form">';
        wp_nonce_field('linkix_url_health_scan');
        submit_button('Run URL Health Scan', 'secondary', 'linkix_run_url_health_scan', false);
        echo '</form>';
        echo '<div class="linkix-scan-meta"><strong>Last Scan:</strong> ' . ($last_scan ? esc_html($last_scan) : 'Never') . '</div>';
        echo '</div>';

        // Stats cards
        Linkix_Admin_UI::render_cards([
            'Total URLs' => $summary['total'],
            'Safe URLs' => $summary['safe'],
            'Readable URLs' => $summary['readable'],
        ]);

        // Filters form
        echo '<form method="get" class="linkix-panel linkix-filters">';
        echo '<input type="hidden" name="page" value="linkix-url-health" />';
        echo '<div class="linkix-filter-grid">';
        
        // Post type filter
        echo '<label><span>Post Type</span><select name="post_type_filter">';
        foreach (self::get_url_health_post_types() as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($filters['post_type'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        
        // Risk filter
        echo '<label><span>Risk</span><select name="risk_filter">';
        foreach (['all' => 'All risks', 'Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'] as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($filters['risk'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        
        // Score filter
        echo '<label><span>Score</span><select name="score_filter">';
        foreach (['all' => 'All readability', 'readable' => 'Readable / Compact', 'heavy' => 'Long but valid'] as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($filters['score'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        
        // Issue filter
        echo '<label><span>Issue</span><select name="issue_filter">';
        foreach ([
            'all' => 'All issues', 
            'hard_conflict' => 'Hard conflict', 
            'duplicate_candidate' => 'Duplicate candidate', 
            'long_but_valid' => 'Long but valid', 
            'weak_alignment' => 'Weak alignment'
        ] as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($filters['issue'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        submit_button('Apply Filters', 'primary', '', false);
        echo '</div>';
        echo '</form>';

        // Results panel
        echo '<div class="linkix-panel"><h2>Latest snapshot</h2>';
        
        if (!empty($rows)) {
            echo '<div class="linkix-snapshot-list">';
            
            foreach ($rows as $row) {
                $issues = !empty($row['issues']) 
                    ? implode(', ', array_map(
                        static function($issue){ 
                            return str_replace('_', ' ', (string) $issue); 
                        }, 
                        (array) $row['issues']
                      )) 
                    : '—';
                



$issues = !empty($row['issues'])
    ? implode(', ', array_map(
        static function ($issue) {
            return str_replace('_', ' ', (string) $issue);
        },
        (array) $row['issues']
    ))
    : '—';

$risk = (string) ($row['risk'] ?? 'Low');
$risk_class = 'is-low';
if ($risk === 'High') {
    $risk_class = 'is-high';
} elseif ($risk === 'Medium') {
    $risk_class = 'is-medium';
}

$safety_score = isset($row['routing_safety']) ? (int) $row['routing_safety'] : null;
$safety_label = (string) ($row['routing_label'] ?? '—');
$safety_class = 'is-neutral';

if ($safety_score !== null) {
    if ($safety_score >= 90) {
        $safety_class = 'is-excellent';
    } elseif ($safety_score >= 75) {
        $safety_class = 'is-good';
    } elseif ($safety_score >= 60) {
        $safety_class = 'is-fair';
    } elseif ($safety_score >= 40) {
        $safety_class = 'is-weak';
    } else {
        $safety_class = 'is-critical';
    }
}

$read_score = isset($row['readability_score']) ? (int) $row['readability_score'] : null;
$read_label = (string) ($row['readability_label'] ?? '—');
$read_class = 'is-neutral';

if ($read_score !== null) {
    if ($read_score >= 90) {
        $read_class = 'is-compact';
    } elseif ($read_score >= 75) {
        $read_class = 'is-readable';
    } elseif ($read_score >= 60) {
        $read_class = 'is-acceptable';
    } elseif ($read_score >= 40) {
        $read_class = 'is-heavy';
    } else {
        $read_class = 'is-poor';
    }
}

$conflict = (string) ($row['conflict_status'] ?? '—');
$conflict_class = 'is-ok';
if ($conflict !== 'No hard conflict') {
    $conflict_class = 'is-problem';
}

echo '<article class="linkix-snapshot-card">';
echo '<div class="linkix-snapshot-card__head">';

echo '<div class="linkix-snapshot-card__title">';
echo '<h3>' . esc_html((string) ($row['title'] ?? __('Untitled', 'arnsmart-url-manager'))) . '</h3>';
echo '<p><code>' . esc_html((string) ($row['url'] ?? '')) . '</code></p>';
echo '</div>';

echo '<div class="linkix-snapshot-card__scores">';

echo '<span class="linkix-status-badge ' . esc_attr($risk_class) . '">';
echo esc_html($risk);
echo '</span>';

echo '<span class="linkix-status-badge ' . esc_attr($safety_class) . '">';
echo esc_html__('Safety', 'arnsmart-url-manager') . ': '
    . ($safety_score !== null ? esc_html((string) $safety_score) . ' / ' : '')
    . esc_html($safety_label);
echo '</span>';

echo '<span class="linkix-status-badge ' . esc_attr($read_class) . '">';
echo esc_html__('Readability', 'arnsmart-url-manager') . ': '
    . ($read_score !== null ? esc_html((string) $read_score) . ' / ' : '')
    . esc_html($read_label);
echo '</span>';

echo '</div>';
echo '</div>';

// Meta grid
echo '<div class="linkix-snapshot-card__meta">';

$meta = [
    __('Type / Intent', 'arnsmart-url-manager') => trim(
        (string) ($row['post_type'] ?? '—') . ' / ' . (string) ($row['intent'] ?? '—')
    ),
    __('Title Alignment', 'arnsmart-url-manager') => (string) ($row['alignment_label'] ?? '—'),
    __('Conflict Status', 'arnsmart-url-manager') => '<span class="linkix-inline-status ' . esc_attr($conflict_class) . '">' . esc_html($conflict) . '</span>',
    __('Depth', 'arnsmart-url-manager') => (string) ($row['depth'] ?? '—'),
    __('Issues', 'arnsmart-url-manager') => $issues,
];

foreach ($meta as $label => $value) {
    echo '<span>';
    echo '<strong>' . esc_html($label) . '</strong>';
    if ($label === __('Conflict Status', 'arnsmart-url-manager')) {
        echo '<em>' . wp_kses($value, ['span' => ['class' => true]]) . '</em>';
    } else {
        echo '<em>' . esc_html($value) . '</em>';
    }
    echo '</span>';
}

echo '</div>';
echo '</article>';




            }
            
            echo '</div>';
        } else {
            echo '<p>' . esc_html__('No records yet.', 'arnsmart-url-manager') . '</p>';
        }
        
        echo '</div>';
        Linkix_Admin_Layout::page_footer();
    }
}
