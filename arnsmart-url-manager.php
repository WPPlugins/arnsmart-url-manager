<?php
/**
 * Plugin Name: ARN Smart URL Manager
 * Description: Smart link management for WordPress. Manage short links, redirects, QR codes, URL health, bio pages, and analytics reporting.
 * Author: ARN Smart
 * Author URI: https://arnsmart.com
 * Plugin URI: https://arnsmart.com/linkix
 * Text Domain: arnsmart-url-manager
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Version: 1.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package ARNLinkix
 */

if (!defined('ABSPATH')) exit;

$linkix_same_plugin = defined('LINKIX_FILE') && realpath((string) LINKIX_FILE) === realpath(__FILE__);

if ((class_exists('Linkix_Admin', false) || class_exists('Linkix_Activator', false)) && !$linkix_same_plugin) return;
if (!defined('LINKIX_VERSION')) define('LINKIX_VERSION', '1.1.0');
if (!defined('LINKIX_FILE')) define('LINKIX_FILE', __FILE__);
if (!defined('LINKIX_PATH')) define('LINKIX_PATH', plugin_dir_path(__FILE__));
if (!defined('LINKIX_URL')) define('LINKIX_URL', plugin_dir_url(__FILE__));

require_once LINKIX_PATH . 'app/core/bootstrap.php';
Linkix_Bootstrap::load_files();

// ARN Free AI: the shared, licence-free AI settings screen of ARN Free plugins (Settings → ARN Free AI).
// Linkix itself sends no AI requests, so it registers no features. Registered only when this package
// defined the Linkix constants, that is when the Free runtime is the one running.
if (LINKIX_FILE === __FILE__) {
    require_once LINKIX_PATH . 'includes/arn-free-ai/loader.php';
    arn_free_ai_register('linkix', [
        'label'        => 'ARN Smart URL Manager',
        'version'      => LINKIX_VERSION,
        'features'     => [],
        'capabilities' => [],
    ]);
}

register_activation_hook(__FILE__, ['Linkix_Activator', 'activate']);
add_action('wpmu_new_blog', ['Linkix_Activator', 'install_for_new_blog']);

register_deactivation_hook(__FILE__, function(){
    if (wp_next_scheduled('linkix_analytics_cleanup')) {
        wp_clear_scheduled_hook('linkix_analytics_cleanup');
    }
    Linkix_Scan_Jobs::clear();
    flush_rewrite_rules();
});

Linkix_Bootstrap::init();
