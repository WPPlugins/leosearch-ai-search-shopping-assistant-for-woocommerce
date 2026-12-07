<?php
/**
 * Plugin Name: CartMuse – AI Search & Shopping Assistant for WooCommerce
 * Description: AI-powered product discovery and shopping assistance for WooCommerce.
 * Version: 1.0.16
 * Author: Iconotick
 * Author URI: https://iconotick.com
 * Text Domain: leosearch-ai-search-shopping-assistant-for-woocommerce
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'LEOSEARCH_VERSION', '1.0.16' );
define( 'LEOSEARCH_FILE', __FILE__ );
define( 'LEOSEARCH_PATH', plugin_dir_path( __FILE__ ) );
define( 'LEOSEARCH_URL', plugin_dir_url( __FILE__ ) );

require_once LEOSEARCH_PATH . 'includes/class-leosearch-activator.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-indexer.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-search.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-providers.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-ai.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-assistant.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-analytics.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-frontend.php';
require_once LEOSEARCH_PATH . 'includes/class-leosearch-plugin.php';

register_activation_hook( __FILE__, array( 'LeoSearch_Activator', 'activate' ) );

function leosearch_boot(): void {
	LeoSearch_Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'leosearch_boot' );
