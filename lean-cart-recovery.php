<?php
/**
 * Plugin Name:          Lean Cart Recovery
 * Plugin URI:           https://github.com/erikkubica/lean-cart-recovery
 * Description:          Lightweight abandoned cart recovery for WooCommerce: captures checkout carts, sends reminder emails through WooCommerce, restores carts with one click.
 * Version:              1.1.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Author:               Erik Kubica NetLime
 * Author URI:           https://erik-kubica.dev
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          lean-cart-recovery
 * Domain Path:          /languages
 *
 * @package LeanCartRecovery
 */

defined( 'ABSPATH' ) || exit;

define( 'LEAN_CART_RECOVERY_VERSION', '1.1.0' );
define( 'LEAN_CART_RECOVERY_FILE', __FILE__ );
define( 'LEAN_CART_RECOVERY_DIR', plugin_dir_path( __FILE__ ) );

require_once LEAN_CART_RECOVERY_DIR . 'includes/class-plugin.php';
require_once LEAN_CART_RECOVERY_DIR . 'includes/class-capture.php';
require_once LEAN_CART_RECOVERY_DIR . 'includes/class-privacy.php';

register_activation_hook( __FILE__, array( 'LeanCartRecovery\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LeanCartRecovery\Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		LeanCartRecovery\Plugin::init();
		LeanCartRecovery\Capture::init();
		LeanCartRecovery\Privacy::init();
		if ( is_admin() ) {
			require_once LEAN_CART_RECOVERY_DIR . 'includes/class-admin.php';
			LeanCartRecovery\Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once LEAN_CART_RECOVERY_DIR . 'includes/class-cli.php';
			WP_CLI::add_command( 'lean-cart-recovery', 'LeanCartRecovery\CLI' );
		}
	}
);
