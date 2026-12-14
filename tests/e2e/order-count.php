<?php
/**
 * Prints the number of non-draft WooCommerce orders for a billing email.
 *
 * Used by Playwright E2E tests to verify whether checkout created a final order.
 *
 * @package WP_Buyer_Blacklist
 */

$site_dir = getenv( 'WP_E2E_SITE_DIR' );
$email    = $argv[1] ?? '';
if ( ! is_string( $site_dir ) || '' === $site_dir || ! is_string( $email ) || '' === $email ) {
	fwrite( STDERR, "Usage: WP_E2E_SITE_DIR=... php tests/e2e/order-count.php <email>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI test helper.
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = '127.0.0.1';
$_SERVER['REQUEST_URI'] = '/';

require_once $site_dir . '/wp-load.php';

$statuses = array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) );
$orders   = wc_get_orders(
	array(
		'billing_email' => $email,
		'status'        => $statuses,
		'return'        => 'ids',
		'limit'         => -1,
	)
);

echo (string) count( is_array( $orders ) ? $orders : array() ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Integer stdout for CLI E2E runner.
