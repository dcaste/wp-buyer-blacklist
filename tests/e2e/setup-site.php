<?php
/**
 * Seeds a clean WordPress + WooCommerce site for E2E checkout tests.
 *
 * Expects WP_E2E_SITE_DIR and WP_E2E_BASE_URL in the environment.
 * Prints a JSON fixture summary to stdout.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Entries\AuditLog;
use WP_Buyer_Blacklist\Entries\EmailEntry;
use WP_Buyer_Blacklist\Entries\EntryRepository;
use WP_Buyer_Blacklist\Storage\Schema;

$site_dir = getenv( 'WP_E2E_SITE_DIR' );
$base_url = getenv( 'WP_E2E_BASE_URL' );
if ( ! is_string( $site_dir ) || '' === $site_dir || ! is_string( $base_url ) || '' === $base_url ) {
	fwrite( STDERR, "WP_E2E_SITE_DIR and WP_E2E_BASE_URL are required.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI setup script.
	exit( 1 );
}

$parsed_url                 = parse_url( $base_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Runs before WordPress loads.
$_SERVER['HTTP_HOST']       = ( $parsed_url['host'] ?? '127.0.0.1' ) . ( isset( $parsed_url['port'] ) ? ':' . $parsed_url['port'] : '' );
$_SERVER['SERVER_NAME']     = $parsed_url['host'] ?? '127.0.0.1';
$_SERVER['SERVER_PORT']     = (string) ( $parsed_url['port'] ?? 80 );
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'WP-Buyer-Blacklist-E2E';

require_once $site_dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

update_option( 'siteurl', rtrim( $base_url, '/' ) );
update_option( 'home', rtrim( $base_url, '/' ) );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'woocommerce_default_country', 'US:CA' );
update_option( 'woocommerce_currency', 'USD' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option(
	'woocommerce_cod_settings',
	array(
		'enabled'            => 'yes',
		'title'              => 'Cash on delivery',
		'description'        => 'Pay with cash upon delivery.',
		'instructions'       => 'Pay with cash upon delivery.',
		'enable_for_virtual' => 'yes',
	)
);

// Activate WooCommerce and WP Buyer Blacklist, then run WooCommerce installation.
activate_plugin( 'woocommerce/woocommerce.php', '', false, true );
activate_plugin( 'wp-buyer-blacklist/wp-buyer-blacklist.php', '', false, true );

if ( class_exists( 'WC_Install' ) ) {
	WC_Install::install();
	WC_Install::create_pages();
}
if ( class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class ) && function_exists( 'wc_get_container' ) ) {
	$sync = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class );
	if ( ! $sync->check_orders_table_exists() ) {
		$sync->create_database_tables();
	}
}
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// Create or update the Classic Checkout page.
$classic_page = get_page_by_path( 'classic-checkout' );
if ( $classic_page instanceof WP_Post ) {
	$classic_page_id = $classic_page->ID;
	wp_update_post(
		array(
			'ID'           => $classic_page_id,
			'post_content' => '[woocommerce_checkout]',
			'post_status'  => 'publish',
		)
	);
} else {
	$classic_page_id = wp_insert_post(
		array(
			'post_title'   => 'Classic Checkout',
			'post_name'    => 'classic-checkout',
			'post_content' => '[woocommerce_checkout]',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		)
	);
}

// Ensure the default /checkout/ page uses the Checkout Block.
$checkout_page_id = (int) get_option( 'woocommerce_checkout_page_id' );
if ( $checkout_page_id > 0 ) {
	$block_content = '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading"></div><!-- /wp:woocommerce/checkout -->';
	$current_post  = get_post( $checkout_page_id );
	if ( ! $current_post instanceof WP_Post || ! str_contains( $current_post->post_content, 'wp:woocommerce/checkout' ) ) {
		wp_update_post(
			array(
				'ID'           => $checkout_page_id,
				'post_content' => $block_content,
				'post_status'  => 'publish',
			)
		);
	}
}

// Create a simple virtual product so checkout needs no shipping zone setup.
$product = new WC_Product_Simple();
$product->set_name( 'E2E Test Widget' );
$product->set_regular_price( '25' );
$product->set_virtual( true );
$product->set_status( 'publish' );
$product_id = $product->save();

// Install blacklist schema, set custom block message, and add a blocked Buyer.
require_once WP_PLUGIN_DIR . '/wp-buyer-blacklist/autoload.php';
global $wpdb;
( new Schema( $wpdb ) )->install();

$block_message = 'Blocked by E2E blacklist test.';
$blocked_email = 'blocked@example.test';
update_option( 'wp_buyer_blacklist_buyer_message', $block_message );

$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
$entries->create( EmailEntry::from_email( $blocked_email ), 'E2E test block' );

// Flush rewrite rules so /checkout/, /classic-checkout/, and /wp-json/ resolve cleanly.
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
flush_rewrite_rules( true );

echo wp_json_encode(
	array(
		'productId'          => $product_id,
		'classicCheckoutUrl' => get_permalink( $classic_page_id ),
		'blockCheckoutUrl'   => get_permalink( $checkout_page_id ),
		'blockedEmail'       => $blocked_email,
		'blockMessage'       => $block_message,
	)
) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stdout for CLI E2E runner.
