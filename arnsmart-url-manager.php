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
 * Version: 1.1.8
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package ARNLinkix
 */

if (!defined('ABSPATH')) exit;

$linkix_same_plugin = defined('LINKIX_FILE') && realpath((string) LINKIX_FILE) === realpath(__FILE__);

// ARN Smart Linkix (Pro) loads before this plugin. When Pro can run (files verified, licence active)
// it defines LINKIX_FILE first, so the Linkix constants point to the Pro files and this copy stays
// idle, and Pro deactivates this plugin on admin_init. While Pro cannot run (no active licence, or
// its files failed verification) it leaves the Linkix constants to this plugin, which keeps the
// site's links working.
if (defined('LINKIX_FILE') && !$linkix_same_plugin) return;
if (!defined('LINKIX_VERSION')) define('LINKIX_VERSION', '1.1.8');
if (!defined('LINKIX_FILE')) define('LINKIX_FILE', __FILE__);
if (!defined('LINKIX_PATH')) define('LINKIX_PATH', plugin_dir_path(__FILE__));
if (!defined('LINKIX_URL')) define('LINKIX_URL', plugin_dir_url(__FILE__));

require_once LINKIX_PATH . 'app/core/bootstrap.php';
Linkix_Bootstrap::load_files();

register_activation_hook(__FILE__, ['Linkix_Activator', 'activate']);
// WordPress creates the new site's tables at priority 10; Linkix installs into them afterwards.
add_action('wp_initialize_site', ['Linkix_Activator', 'install_for_new_site'], 100, 1);

register_deactivation_hook(__FILE__, ['Linkix_Activator', 'deactivate']);

Linkix_Bootstrap::init();
