<?php
/**
 * Plugin Name:          OpenIzi Payments for WooCommerce
 * Plugin URI:           https://github.com/IvanBila/openizi-for-woocommerce
 * Description:          Accept M-Pesa, e-Mola, USSD IZI, SmartIZI and service payment references in Mozambique through the Millennium bim OpenIzi API.
 * Version:              1.0.0
 * Author:               Ivan Bila
 * Author URI:           https://github.com/IvanBila
 * License:              MIT
 * License URI:          https://opensource.org/license/mit
 * Text Domain:          openizi-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.3
 * WC tested up to:      11.4
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

define( 'OPENIZI_VERSION', '1.0.0' );
define( 'OPENIZI_FILE', __FILE__ );
define( 'OPENIZI_PATH', plugin_dir_path( __FILE__ ) );
define( 'OPENIZI_URL', plugin_dir_url( __FILE__ ) );

require_once OPENIZI_PATH . 'includes/class-openizi-exception.php';
require_once OPENIZI_PATH . 'includes/class-openizi-util.php';
require_once OPENIZI_PATH . 'includes/class-openizi-methods.php';
require_once OPENIZI_PATH . 'includes/class-openizi-client.php';
require_once OPENIZI_PATH . 'includes/class-openizi-store.php';
require_once OPENIZI_PATH . 'includes/class-openizi-payments.php';
require_once OPENIZI_PATH . 'includes/class-openizi-rest.php';
require_once OPENIZI_PATH . 'includes/class-openizi-admin.php';
require_once OPENIZI_PATH . 'includes/class-openizi-plugin.php';

register_activation_hook( __FILE__, array( 'OpenIzi_Store', 'install' ) );
register_deactivation_hook( __FILE__, array( 'OpenIzi_Plugin', 'deactivate' ) );

OpenIzi_Plugin::init();
