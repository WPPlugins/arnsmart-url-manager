<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct file access.
}

/**
 * Admin page renderer.
 */
class Linkix_Admin_QR_Studio_Page {

public static function render() {
        $get = [
            'linkix_notice' => sanitize_text_field((string) Linkix_Security::safe_get('linkix_notice', '')),
        ];
        $items = array_values(Linkix_Admin_Custom_QR_Store::items());
        
        usort($items, static function($a, $b) {
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });
        
        $metrics = Linkix_Admin_Custom_QR_Store::metrics();
        $default_size = class_exists('Linkix_Shortlinks_Qr_Engine') 
            ? 512 
            : 512;
            
        Linkix_Admin_Layout::page_header(
            __('Create your own QR code', 'arnsmart-url-manager'), 
            __('Create standalone QR assets in one studio, keep them listed, then download or delete them without creating a smartlink record.', 'arnsmart-url-manager')
        );
        
        // Show notice if exists
        if (!empty($get['linkix_notice'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html((string) $get['linkix_notice']) . '</p></div>';
        }
        
        Linkix_Admin_UI::render_cards([
            __('Saved custom QR', 'arnsmart-url-manager') => (int) $metrics['count'],
            __('PNG assets', 'arnsmart-url-manager') => (int) $metrics['share_ready'],
            __('Default size', 'arnsmart-url-manager') => $default_size . 'px',
            __('Provider', 'arnsmart-url-manager') => __('Pure PHP', 'arnsmart-url-manager'),
        ]);

        // Tab navigation
        echo '<div class="linkix-tab-nav linkix-tab-nav--studio">';
        echo '<button type="button" class="linkix-tab-button is-active" data-linkix-tab="studio-compose">' . esc_html__('QR generate', 'arnsmart-url-manager') . '</button>';
        echo '<button type="button" class="linkix-tab-button" data-linkix-tab="studio-library">' . esc_html__('QR list', 'arnsmart-url-manager') . '</button>';
        echo '</div>';

        // Compose tab panel
        echo '<div class="linkix-tab-panel is-active" data-linkix-tab-panel="studio-compose">';
        echo '<div class="linkix-panel linkix-studio-composer-full">';
        echo '<div class="linkix-studio-composer__head">';
        echo '<div>';
        echo '<h2>' . esc_html__('QR Studio composer', 'arnsmart-url-manager') . '</h2>';
        echo '<p>' . esc_html__('Build one-off QR codes for URLs or plain text and generate a fixed 512px PNG output.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';
        echo '<a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=linkix-shortlinks')) . '">' . esc_html__('Back to Short Links', 'arnsmart-url-manager') . '</a>';
        echo '</div>';
        
        echo '<div class="linkix-studio-layout">';
        echo '<div class="linkix-studio-preview">';
        echo '<div class="linkix-studio-preview__box">';
        echo '<div class="linkix-studio-preview__qr"></div>';
        echo '<h3>' . esc_html__('Preview area', 'arnsmart-url-manager') . '</h3>';
        echo '<p>' . esc_html__('New QR items appear below after saving. Use this panel as a clean one-line workspace instead of a tall stacked layout.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';
        echo '</div>';
        
        // Create form
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-studio-form">';
        echo '<input type="hidden" name="action" value="linkix_custom_qr_save" />';
        wp_nonce_field('linkix_custom_qr_save');
        
        echo '<div class="linkix-settings-card__grid linkix-studio-fields">';
        echo '<label><span>' . esc_html__('Label', 'arnsmart-url-manager') . '</span><input type="text" name="label" maxlength="120" placeholder="' . esc_attr__('Summer menu QR', 'arnsmart-url-manager') . '" required></label>';
        echo '<label><span>' . esc_html__('QR Size', 'arnsmart-url-manager') . '</span><input type="number" name="size" value="512" readonly></label>';
        echo '<label><span>' . esc_html__('Text for scan', 'arnsmart-url-manager') . '</span><input type="text" name="scan_text" maxlength="80" placeholder="' . esc_attr__('Scan me', 'arnsmart-url-manager') . '"></label>';
        echo '</div>';
        
        echo '<label><span>' . esc_html__('Content to encode', 'arnsmart-url-manager') . '</span><textarea name="content" rows="8" placeholder="https://example.com/campaign or any plain text" required></textarea></label>';
        
        echo '<div class="linkix-studio-actions">';
        echo '<button type="submit" class="button button-primary">' . esc_html__('Create QR code', 'arnsmart-url-manager') . '</button>';
        echo '<p class="description">' . esc_html__('PNG output is generated at 512px.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';
        echo '</form>';
        echo '</div>';
        echo '</div>';
        echo '</div>';

        // Library tab panel
        echo '<div class="linkix-tab-panel" data-linkix-tab-panel="studio-library">';
        echo '<div class="linkix-panel">';
        echo '<div class="linkix-studio-composer__head">';
        echo '<div>';
        echo '<h2>' . esc_html__('Saved custom QR codes', 'arnsmart-url-manager') . '</h2>';
        echo '<p>' . esc_html__('Manage your standalone QR library from one place.', 'arnsmart-url-manager') . '</p>';
        echo '</div>';
        echo '</div>';
        
        if (!empty($items)) {
            echo '<div class="linkix-qr-library">';
            
            foreach ($items as $item) {
                $bundle = Linkix_Admin_Custom_QR_Store::generate_files(
                    (string) $item['id'], 
                    (string) $item['content'], 
                    (int) ($item['size'] ?? $default_size), 
                    false
                );
                
                $png_url = is_array($bundle) ? (string) ($bundle['png_url'] ?? '') : '';
                $preview = $png_url;
                
                echo '<article class="linkix-qr-library__item">';
                
                // Media
                echo '<div class="linkix-qr-library__media">';
                
                if ($preview !== '') {
                    echo '<img src="' . esc_url($preview) . '" alt="' . esc_attr__('Custom QR preview', 'arnsmart-url-manager') . '" loading="lazy" />';
                } else {
                    echo '<div class="linkix-studio-preview__qr"></div>';
                }
                
                echo '</div>';
                
                // Body
                echo '<div class="linkix-qr-library__body">';
                echo '<div class="linkix-list-card__head">';
                echo '<strong>' . esc_html((string) $item['label']) . '</strong>';
                echo '<span>' . esc_html((string) ($item['size'] ?? $default_size)) . 'px</span>';
                echo '</div>';
                
                echo '<p><code>' . esc_html((string) $item['content']) . '</code></p>';
                
                echo '<div class="linkix-list-card__meta">';
                echo '<span>' . esc_html__('Created', 'arnsmart-url-manager') . ': ' . esc_html((string) ($item['created_at'] ?? '—')) . '</span>';
                echo '<span>' . esc_html__('Updated', 'arnsmart-url-manager') . ': ' . esc_html((string) ($item['updated_at'] ?? '—')) . '</span>';
                echo '</div>';
                
                // Actions
                echo '<div class="linkix-short-card__actions">';
                echo '<button type="button" class="button button-secondary linkix-copy-direct" data-copy="' . esc_attr((string) $item['content']) . '">' . esc_html__('Copy content', 'arnsmart-url-manager') . '</button>';
                // Download form
                $download_nonce = wp_create_nonce('linkix_custom_qr_download_' . (string) $item['id']);
                echo '<form method="get" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-inline-download-form">';
                echo '<input type="hidden" name="action" value="linkix_custom_qr_download" />';
                echo '<input type="hidden" name="item_id" value="' . esc_attr((string) $item['id']) . '" />';
                echo '<input type="hidden" name="format" value="png" />';
                echo '<input type="hidden" name="_wpnonce" value="' . esc_attr($download_nonce) . '" />';
                echo '<button type="submit" class="button button-primary linkix-download-submit">' . esc_html__('Download PNG', 'arnsmart-url-manager') . '</button>';
                echo '</form>';

                if (!empty($item['scan_text'])) { echo '<p><strong>' . esc_html__('Scan text', 'arnsmart-url-manager') . ':</strong> ' . esc_html((string) $item['scan_text']) . '</p>'; }
                
                // Delete form
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="linkix-inline-form">';
                echo '<input type="hidden" name="action" value="linkix_custom_qr_delete" />';
                echo '<input type="hidden" name="item_id" value="' . esc_attr((string) $item['id']) . '" />';
                wp_nonce_field('linkix_custom_qr_delete_' . (string) $item['id']);
                echo '<button type="submit" class="button button-link-delete">' . esc_html__('Delete', 'arnsmart-url-manager') . '</button>';
                echo '</form>';
                echo '</div>';
                echo '</div>';
                echo '</article>';
            }
            
            echo '</div>';
        } else {
            echo '<p>' . esc_html__('No custom QR codes saved yet.', 'arnsmart-url-manager') . '</p>';
        }
        
        echo '</div>';
        echo '</div>';
        
        Linkix_Admin_Layout::page_footer();
    }
}
