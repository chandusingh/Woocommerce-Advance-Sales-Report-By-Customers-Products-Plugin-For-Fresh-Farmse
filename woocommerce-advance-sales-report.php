<?php
/**
 * Plugin Name:       WooCommerce Advance Sales Report By Customers & Products
 * Plugin URI:        https://ashawebtechitsolutions.com/
 * Description:       Advance sales reports for Fresh Farmse: date-wise customer reports, product-wise customer lists, product sales and order details with CSV and Excel (.xlsx) export. Supports simple and variable products and shared/attribute stock units (500 g, 1 kg…).
 * Version:           1.0.0
 * Author:            Asha Webtech IT Solution Private Limited (Chandrabhan Singh Dhakad)
 * Author URI:        https://ashawebtechitsolutions.com/
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 6.0
 * WC tested up to:   9.5
 * Text Domain:       wcscr
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Designed & developed by Asha Webtech IT Solution Private Limited
 * Chandrabhan Singh Dhakad · info@chandrabhansingh.in · +91 7024315567 · +91 9755121478
 * Office No. 69 Ratan Colony, New Jail Road, Huzur, Bhopal - 462038, India
 */

defined( 'ABSPATH' ) || exit;

define( 'WCSCR_VERSION', '1.0.0' );
define( 'WCSCR_FILE', __FILE__ );
define( 'WCSCR_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCSCR_URL', plugin_dir_url( __FILE__ ) );

// Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p><strong>WooCommerce Advance Sales Report</strong> needs WooCommerce to be installed and active.</p></div>';
				}
			);
			return;
		}

		require_once WCSCR_DIR . 'includes/class-wcscr-settings.php';
		require_once WCSCR_DIR . 'includes/class-wcscr-date-range.php';
		require_once WCSCR_DIR . 'includes/class-wcscr-stock-units.php';
		require_once WCSCR_DIR . 'includes/class-wcscr-reports.php';
		require_once WCSCR_DIR . 'includes/class-wcscr-exporter.php';
		require_once WCSCR_DIR . 'includes/class-wcscr-product-fields.php';
		require_once WCSCR_DIR . 'includes/class-wcscr-admin.php';

		WCSCR_Product_Fields::init();
		WCSCR_Admin::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wcscr' ) ) . '">Reports</a>' );
		return $links;
	}
);
