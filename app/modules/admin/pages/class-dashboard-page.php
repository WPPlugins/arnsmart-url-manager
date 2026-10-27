<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) {
    exit;
}

class Linkix_Admin_Dashboard_Page {
    public static function render() {
        global $wpdb;

        $redirect_table   = $wpdb->prefix . 'linkix_redirects';
        $shortlink_table  = $wpdb->prefix . 'linkix_shortlinks';
        $qrMetrics        = Linkix_Admin_Custom_QR_Store::metrics();

        // All-time clicks come from the per-link counters (short links, redirects, bio pages);
        // the raw click log only keeps the analytics retention period.
        $bio_clicks   = array_sum(array_map(static function ($row) {
            return (int) ($row['click_count'] ?? 0);
        }, Linkix_Bio_Pages_Repository::all()));
        $total_clicks = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(click_count), 0) FROM {$shortlink_table} WHERE %d=%d", 1, 1))
            + (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(hits), 0) FROM {$redirect_table} WHERE %d=%d", 1, 1))
            + $bio_clicks;
        $recentShortlinks = Linkix_Shortlinks_Repository::recent(6);
        $recentRedirects  = class_exists('Linkix_Redirects_Repository') ? Linkix_Redirects_Repository::recent(5) : [];

        Linkix_Admin_Layout::page_header(
            __('Dashboard', 'arnsmart-url-manager'),
            __('Linkix command center for smart links, QR assets, redirects, and recent platform activity.', 'arnsmart-url-manager')
        );

        Linkix_Admin_UI::render_cards([
            __('Short Links', 'arnsmart-url-manager')   => (int) Linkix_Shortlinks_Repository::count_all(),
            __('Redirects', 'arnsmart-url-manager')     => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$redirect_table} WHERE %d=%d", 1, 1)),
            __('QR Studio Items', 'arnsmart-url-manager') => (int) $qrMetrics['count'],
            __('Clicks', 'arnsmart-url-manager')        => $total_clicks,
        ]);

        echo '<div class="linkix-grid linkix-dashboard-grid linkix-dashboard-grid--two">';

        echo '<div class="linkix-panel linkix-panel-accent">';
        echo '<h2>' . esc_html__('ARN Smart Linkix', 'arnsmart-url-manager') . '</h2>';
        echo '<p>' . esc_html__('Advanced QR templates, more Google Fonts, enhanced bio preview devices, deeper customization options, and extended analytics tools are available in the standalone Pro version.', 'arnsmart-url-manager') . '</p>';
        echo '<div class="linkix-dashboard-actions">';
        echo '<a class="button button-primary" href="' . esc_url('https://arnsmart.com/linkix') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Learn More', 'arnsmart-url-manager') . '</a>';
        echo '</div>';
        echo '</div>';

        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html__('QR and routing status', 'arnsmart-url-manager') . '</h2>';
        echo '<div class="linkix-mini-stats">';
        echo '<div><span>' . esc_html__('Saved custom QR', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string) $qrMetrics['count']) . '</strong></div>';
        echo '<div><span>' . esc_html__('Share-ready assets', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string) $qrMetrics['share_ready']) . '</strong></div>';
        echo '<div><span>' . esc_html__('Latest QR update', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string) ($qrMetrics['last_updated'] ?? '—')) . '</strong></div>';
        echo '<div><span>' . esc_html__('Resolver mode', 'arnsmart-url-manager') . '</span><strong>' . esc_html__('Active', 'arnsmart-url-manager') . '</strong></div>';
        echo '</div>';
        echo '</div>';

        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html__('Quick actions', 'arnsmart-url-manager') . '</h2>';
        echo '<div class="linkix-dashboard-actions">';
        echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-shortlinks')) . '">' . esc_html__('Manage Short Links', 'arnsmart-url-manager') . '</a> ';
        echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-bio-pages')) . '">' . esc_html__('Edit Bio Page', 'arnsmart-url-manager') . '</a> ';
        echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-url-health')) . '">' . esc_html__('Run URL Health', 'arnsmart-url-manager') . '</a> ';
        echo '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=linkix-qr-studio')) . '">' . esc_html__('Open QR Studio', 'arnsmart-url-manager') . '</a>';
        echo '</div>';
        echo '<p>' . esc_html__('Free-safe shortcuts for the main workflow.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';

        echo '</div>';

        echo '<div class="linkix-grid linkix-dashboard-lists linkix-dashboard-lists--two">';
        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html__('Latest short links', 'arnsmart-url-manager') . '</h2>';

        if (!empty($recentShortlinks)) {
            echo '<div class="linkix-stacked-list">';
            foreach ($recentShortlinks as $row) {
                $row = (array) $row;
                $short = Linkix_Shortlinks_Service::short_url((string) ($row['slug'] ?? ''));
                echo '<article class="linkix-list-card">';
                echo '<div class="linkix-list-card__head">';
                echo '<strong><a target="_blank" href="' . esc_url($short) . '"><code>' . esc_html((string) ($row['slug'] ?? '')) . '</code></a></strong>';
                echo '<span>' . esc_html((string) ($row['status'] ?? 'active')) . '</span>';
                echo '</div>';
                echo '<p>' . esc_html((string) ($row['target_url'] ?? '')) . '</p>';
                echo '<div class="linkix-list-card__meta">';
                echo '<span>' . esc_html__('Hits', 'arnsmart-url-manager') . ': ' . esc_html((string) ((int) ($row['click_count'] ?? 0))) . '</span>';
                echo '<span>' . esc_html__('Type', 'arnsmart-url-manager') . ': ' . esc_html((string) ($row['object_type'] ?? '')) . '</span>';
                echo '<span>' . esc_html__('Updated', 'arnsmart-url-manager') . ': ' . esc_html((string) ($row['updated_at'] ?? $row['created_at'] ?? '')) . '</span>';
                echo '</div>';
                echo '</article>';
            }
            echo '</div>';
        } else {
            echo '<p>' . esc_html__('No short links yet.', 'arnsmart-url-manager') . '</p>';
        }

        echo '</div>';

        echo '<div class="linkix-dashboard-side-stack">';

        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html__('QR quick workspace', 'arnsmart-url-manager') . '</h2>';
        echo '<div class="linkix-mini-stats">';
        echo '<div><span>' . esc_html__('Short links ready', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string) count($recentShortlinks)) . '</strong></div>';
        echo '<div><span>' . esc_html__('Missing QR', 'arnsmart-url-manager') . '</span><strong>' . esc_html((string) ($qrMetrics['count'] >= 0 ? max(0, count($recentShortlinks) - (int) $qrMetrics['share_ready']) : 0)) . '</strong></div>';
        echo '<div><span>' . esc_html__('Bio page', 'arnsmart-url-manager') . '</span><strong>' . esc_html(Linkix_Bio_Pages_Repository::count_all() > 0 ? __('Ready', 'arnsmart-url-manager') : __('Empty', 'arnsmart-url-manager')) . '</strong></div>';
        echo '<div><span>' . esc_html__('Next step', 'arnsmart-url-manager') . '</span><strong>' . esc_html__('Generate or review assets', 'arnsmart-url-manager') . '</strong></div>';
        echo '</div>';
        echo '<div class="linkix-dashboard-actions">';
        echo '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=linkix-shortlinks')) . '">' . esc_html__('Generate QR from Short Links', 'arnsmart-url-manager') . '</a> ';
        echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-qr-studio')) . '">' . esc_html__('Open QR Studio', 'arnsmart-url-manager') . '</a>';
        echo '</div>';
        echo '<p>' . esc_html__('This fills the right side with a real workflow block instead of leaving the dashboard visually empty.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';

        echo '<div class="linkix-panel">';
        echo '<h2>' . esc_html__('Recent redirects', 'arnsmart-url-manager') . '</h2>';
        if (!empty($recentRedirects)) {
            echo '<div class="linkix-stacked-list">';
            foreach ($recentRedirects as $redirect) {
                $redirect = (array) $redirect;
                $target_host = (string) wp_parse_url((string) ($redirect['target_url'] ?? ''), PHP_URL_HOST);
                if ($target_host === '') {
                    $target_host = (string) ($redirect['target_url'] ?? '');
                }
                echo '<article class="linkix-list-card">';
                echo '<div class="linkix-list-card__head">';
                echo '<strong><code>' . esc_html((string) ($redirect['source_path'] ?? '')) . '</code></strong>';
                echo '<span>' . esc_html((string) ($redirect['redirect_code'] ?? '301')) . '</span>';
                echo '</div>';
                echo '<p>' . esc_html($target_host) . '</p>';
                echo '<div class="linkix-list-card__meta">';
                echo '<span>' . esc_html__('Hits', 'arnsmart-url-manager') . ': ' . esc_html((string) ((int) ($redirect['hits'] ?? 0))) . '</span>';
                echo '<span>' . esc_html__('Origin', 'arnsmart-url-manager') . ': ' . esc_html((string) ($redirect['origin_type'] ?? 'manual')) . '</span>';
                echo '<span>' . esc_html__('Created', 'arnsmart-url-manager') . ': ' . esc_html((string) ($redirect['created_at'] ?? '')) . '</span>';
                echo '</div>';
                echo '</article>';
            }
            echo '</div>';
        } else {
            echo '<p>' . esc_html__('No redirects yet.', 'arnsmart-url-manager') . '</p>';
        }
        echo '</div>';

        echo '</div>';

        Linkix_Admin_Layout::page_footer();
    }
}
