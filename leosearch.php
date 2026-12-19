<?php
/**
 * Plugin Name: CartMuse - Product Search for WooCommerce
 * Description: Lightweight live WooCommerce product search with responsive results and simple styling.
 * Version: 1.2.0
 * Author: Iconotick AI Solutions
 * Author URI: https://iconotick.com
 * Text Domain: leosearch-ai-search-shopping-assistant-for-woocommerce
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * Requires PHP: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package CartMuseFree
 */

defined( 'ABSPATH' ) || exit;
define( 'CARTMUSE_FREE_VERSION', '1.2.0' );
define( 'CARTMUSE_FREE_FILE', __FILE__ );
define( 'CARTMUSE_FREE_URL', plugin_dir_url( __FILE__ ) );
require_once __DIR__ . '/includes/class-cartmuse-free.php';
add_action( 'plugins_loaded', array( 'CartMuse_Free', 'boot' ), 30 );
add_action( 'before_woocommerce_init', array( 'CartMuse_Free', 'compatibility' ) );
