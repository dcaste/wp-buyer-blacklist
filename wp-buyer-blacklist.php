<?php
/**
 * Plugin Name: WP Buyer Blacklist
 * Plugin URI: https://github.com/dcaste/wp-buyer-blacklist
 * Description: Blocks specified Buyers from completing WooCommerce checkout.
 * Version: 1.1.0
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Requires Plugins: woocommerce
 * WC requires at least: 10.8
 * Author: Dax Castellón
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: wp-buyer-blacklist
 * Domain Path: /languages
 *
 * @package WP_Buyer_Blacklist
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_BUYER_BLACKLIST_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_BUYER_BLACKLIST_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/autoload.php';

/**
 * Creates plugin database tables for the current site when WooCommerce is available.
 *
 * @return void
 */
function wp_buyer_blacklist_activate_site(): void {
	global $wpdb;

	( new \WP_Buyer_Blacklist\Storage\Schema( $wpdb ) )->install();
	\WP_Buyer_Blacklist\Enforcement\BlockedAttemptRetention::schedule();
}

/**
 * Creates plugin database tables when WooCommerce is available.
 *
 * @param bool $network_wide Whether the plugin is being network-activated on multisite.
 * @return void
 */
function wp_buyer_blacklist_activate( bool $network_wide = false ): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	if ( $network_wide && is_multisite() ) {
		\WP_Buyer_Blacklist\Storage\Schema::for_each_site( 'wp_buyer_blacklist_activate_site' );
		return;
	}

	wp_buyer_blacklist_activate_site();
}
register_activation_hook( __FILE__, 'wp_buyer_blacklist_activate' );

/**
 * Stops scheduled work. Deactivation keeps all plugin data.
 *
 * @param bool $network_wide Whether the plugin is being network-deactivated on multisite.
 * @return void
 */
function wp_buyer_blacklist_deactivate( bool $network_wide = false ): void {
	if ( $network_wide && is_multisite() ) {
		\WP_Buyer_Blacklist\Storage\Schema::for_each_site(
			array( \WP_Buyer_Blacklist\Enforcement\BlockedAttemptRetention::class, 'unschedule' )
		);
		return;
	}

	\WP_Buyer_Blacklist\Enforcement\BlockedAttemptRetention::unschedule();
}
register_deactivation_hook( __FILE__, 'wp_buyer_blacklist_deactivate' );

/**
 * Registers WooCommerce compatibility before initialization.
 *
 * @return void
 */
function wp_buyer_blacklist_declare_woocommerce_compatibility(): void {
	if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'wp_buyer_blacklist_declare_woocommerce_compatibility' );

/**
 * Starts the plugin once other plugins have loaded.
 *
 * @return void
 */
function wp_buyer_blacklist_boot(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wp_buyer_blacklist_missing_woocommerce_notice' );
		return;
	}

	global $wpdb;

	( new \WP_Buyer_Blacklist\Storage\Schema( $wpdb ) )->install();
	$plugin = new \WP_Buyer_Blacklist\Plugin( $wpdb );
	$plugin->register();
}
add_action( 'plugins_loaded', 'wp_buyer_blacklist_boot' );

/**
 * Shows the administrator-only WooCommerce dependency notice.
 *
 * @return void
 */
function wp_buyer_blacklist_missing_woocommerce_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'WP Buyer Blacklist requires WooCommerce. Blacklist operations are unavailable until WooCommerce is active.', 'wp-buyer-blacklist' )
	);
}
