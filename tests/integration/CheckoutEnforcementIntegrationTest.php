<?php
/**
 * Tests checkout enforcement through the WooCommerce validation hooks.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Entries\AddressEntry;
use WP_Buyer_Blacklist\Entries\AuditLog;
use WP_Buyer_Blacklist\Entries\CustomerIdEntry;
use WP_Buyer_Blacklist\Entries\EmailEntry;
use WP_Buyer_Blacklist\Entries\EntryRepository;

/**
 * Covers classic checkout and Store API validation for every Match type.
 */
class CheckoutEnforcementIntegrationTest extends WP_UnitTestCase {

	/**
	 * Default Buyer block message.
	 */
	private const DEFAULT_MESSAGE = 'We’re unable to process your order. Please contact us for assistance.';

	/**
	 * Entry storage used to seed entries.
	 *
	 * @var EntryRepository
	 */
	private EntryRepository $entries;

	/**
	 * Registered Buyer placing the order.
	 *
	 * @var int
	 */
	private int $buyer_id;

	/**
	 * Signs in a registered Buyer.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->entries  = new EntryRepository( $GLOBALS['wpdb'], new AuditLog( $GLOBALS['wpdb'] ), new BlockedAttemptLog( $GLOBALS['wpdb'] ) );
		$this->buyer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $this->buyer_id );
	}

	/**
	 * Blocks classic checkout for every Match type.
	 *
	 * @dataProvider blocking_match_types
	 *
	 * @param string $match_type Match type of the seeded entry.
	 * @return void
	 */
	public function test_classic_checkout_blocks_a_matching_entry( string $match_type ): void {
		$this->seed_entry( $match_type );

		$errors = $this->validate_classic_checkout();

		$this->assertSame( array( self::DEFAULT_MESSAGE ), $errors->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
	}

	/**
	 * Blocks Store API checkout for every Match type.
	 *
	 * @dataProvider blocking_match_types
	 *
	 * @param string $match_type Match type of the seeded entry.
	 * @return void
	 */
	public function test_store_api_checkout_blocks_a_matching_entry( string $match_type ): void {
		$this->seed_entry( $match_type );

		$errors = $this->validate_store_api_checkout();

		$this->assertSame( array( self::DEFAULT_MESSAGE ), $errors->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
	}

	/**
	 * Blocks payment of an existing order on the pay-for-order page for every Match type.
	 *
	 * @dataProvider blocking_match_types
	 *
	 * @param string $match_type Match type of the seeded entry.
	 * @return void
	 */
	public function test_order_pay_blocks_a_matching_entry( string $match_type ): void {
		$this->seed_entry( $match_type );

		$this->assertSame( array( self::DEFAULT_MESSAGE ), $this->validate_order_pay() );
	}

	/**
	 * Stops the classic pay-for-order form before WooCommerce calls the gateway.
	 *
	 * @return void
	 */
	public function test_order_pay_form_does_not_take_payment_from_a_blocked_buyer(): void {
		global $wp;

		$this->seed_entry( 'email' );
		$entry_id = (int) $this->entries->all()[0]['id'];
		$order    = $this->order();
		$order->set_status( 'pending' );
		$order->set_total( '10.00' );
		$order->save();
		$processed = false;
		$gateway   = static function () use ( &$processed ): void {
			$processed = true;
		};
		add_action( 'woocommerce_before_pay_action', $gateway, 20 );

		$wp->query_vars['order-pay'] = $order->get_id();
		$_GET['key']                 = $order->get_order_key();
		$_POST['woocommerce_pay']    = '1';
		$_POST['payment_method']     = 'cod';
		$_REQUEST['_wpnonce']        = wp_create_nonce( 'woocommerce-pay' );
		wc_clear_notices();

		WC_Form_Handler::pay_action();
		ob_end_clean();
		unset( $wp->query_vars['order-pay'], $_GET['key'], $_POST['woocommerce_pay'], $_POST['payment_method'], $_REQUEST['_wpnonce'] );
		remove_action( 'woocommerce_before_pay_action', $gateway, 20 );

		$this->assertTrue( $processed, 'The pay-for-order form reached woocommerce_before_pay_action.' );
		$this->assertContains( self::DEFAULT_MESSAGE, wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) );
		$this->assertTrue( wc_get_order( $order->get_id() )->needs_payment() );
		$this->assertCount( 1, ( new BlockedAttemptLog( $GLOBALS['wpdb'] ) )->blocked_attempts( $entry_id ) );
		wc_clear_notices();
	}

	/**
	 * Lets a permitted Buyer pay an existing order.
	 *
	 * @return void
	 */
	public function test_order_pay_passes_without_a_matching_entry(): void {
		$this->assertTrue( $this->entries->create( EmailEntry::from_email( 'someone-else@example.com' ), 'Fraud' ) );

		$this->assertSame( array(), $this->validate_order_pay() );
	}

	/**
	 * Provides the Match types checkout enforces.
	 *
	 * @return array<string, array{string}>
	 */
	public function blocking_match_types(): array {
		return array(
			'email'            => array( 'email' ),
			'customer ID'      => array( 'customer_id' ),
			'billing address'  => array( 'billing_address' ),
			'shipping address' => array( 'shipping_address' ),
		);
	}

	/**
	 * Records a Blocked attempt against a matching customer-ID entry.
	 *
	 * @return void
	 */
	public function test_customer_id_block_records_a_blocked_attempt(): void {
		$this->seed_entry( 'customer_id' );
		$entry_id = (int) $this->entries->all()[0]['id'];

		$this->validate_classic_checkout();
		$this->validate_store_api_checkout();

		$this->assertSame( array( (string) $this->buyer_id, (string) $this->buyer_id ), array_column( ( new BlockedAttemptLog( $GLOBALS['wpdb'] ) )->blocked_attempts( $entry_id ), 'identity_value' ) );
	}

	/**
	 * Records one Blocked attempt for each entry that matches one checkout.
	 *
	 * @return void
	 */
	public function test_checkout_records_an_attempt_for_every_matching_entry(): void {
		foreach ( array( 'email', 'customer_id', 'billing_address', 'shipping_address' ) as $match_type ) {
			$this->seed_entry( $match_type );
		}

		$this->assertSame( array( self::DEFAULT_MESSAGE ), $this->validate_classic_checkout()->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
		$this->assertSame( array( self::DEFAULT_MESSAGE ), $this->validate_store_api_checkout()->get_error_messages( 'wp_buyer_blacklist_blocked' ) );

		$this->assertCount( 4, $this->entries->all() );
		foreach ( $this->entries->all() as $entry ) {
			$this->assertCount( 2, ( new BlockedAttemptLog( $GLOBALS['wpdb'] ) )->blocked_attempts( (int) $entry['id'] ), $entry['match_type'] );
		}
	}

	/**
	 * Lets a guest through a customer-ID entry when nothing else matches.
	 *
	 * @return void
	 */
	public function test_guest_checkout_ignores_customer_id_entries(): void {
		$this->seed_entry( 'customer_id' );
		wp_set_current_user( 0 );
		$order = new WC_Order();
		$order->set_billing_email( 'guest@example.com' );
		$store_api_errors = new WP_Error();
		$classic_errors   = new WP_Error();

		do_action( 'woocommerce_checkout_validate_order_before_payment', $order, $store_api_errors );
		do_action( 'woocommerce_after_checkout_validation', array( 'billing_email' => 'guest@example.com' ), $classic_errors );

		$this->assertFalse( $store_api_errors->has_errors() );
		$this->assertFalse( $classic_errors->has_errors() );
	}

	/**
	 * Lets checkout through when no entry matches.
	 *
	 * @return void
	 */
	public function test_checkout_passes_without_a_matching_entry(): void {
		$this->assertTrue( $this->entries->create( EmailEntry::from_email( 'someone-else@example.com' ), 'Fraud' ) );

		$this->assertFalse( $this->validate_classic_checkout()->has_errors() );
		$this->assertFalse( $this->validate_store_api_checkout()->has_errors() );
	}

	/**
	 * Lets checkout through when the matching entry is inactive.
	 *
	 * @return void
	 */
	public function test_checkout_passes_for_an_inactive_entry(): void {
		$this->seed_entry( 'email' );
		$this->assertTrue( $this->entries->set_active( (int) $this->entries->all()[0]['id'], false ) );

		$this->assertFalse( $this->validate_classic_checkout()->has_errors() );
		$this->assertFalse( $this->validate_store_api_checkout()->has_errors() );
	}

	/**
	 * Shows the configured Buyer block message on both checkout paths.
	 *
	 * @return void
	 */
	public function test_checkout_uses_the_configured_buyer_message(): void {
		update_option( 'wp_buyer_blacklist_buyer_message', 'Configured buyer message' );
		$this->seed_entry( 'email' );

		$this->assertSame( array( 'Configured buyer message' ), $this->validate_classic_checkout()->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
		$this->assertSame( array( 'Configured buyer message' ), $this->validate_store_api_checkout()->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
	}

	/**
	 * Falls back to the default message when the stored message is empty.
	 *
	 * @return void
	 */
	public function test_checkout_falls_back_to_the_default_buyer_message(): void {
		update_option( 'wp_buyer_blacklist_buyer_message', '' );
		$this->seed_entry( 'email' );

		$this->assertSame( array( self::DEFAULT_MESSAGE ), $this->validate_classic_checkout()->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
		$this->assertSame( array( self::DEFAULT_MESSAGE ), $this->validate_store_api_checkout()->get_error_messages( 'wp_buyer_blacklist_blocked' ) );
	}

	/**
	 * Adds one entry of the given Match type for the checkout Buyer.
	 *
	 * @param string $match_type Match type.
	 * @return void
	 */
	private function seed_entry( string $match_type ): void {
		if ( 'email' === $match_type ) {
			$created = $this->entries->create( EmailEntry::from_email( 'buyer@example.com' ), 'Fraud' );
		} elseif ( 'customer_id' === $match_type ) {
			$created = $this->entries->create_customer_id( CustomerIdEntry::from_customer_id( $this->buyer_id ), 'Fraud' );
		} else {
			$created = $this->entries->create_address( AddressEntry::from_fields( $match_type, $this->address( $match_type ), WC()->countries->get_countries() ), 'Fraud' );
		}

		$this->assertTrue( $created );
	}

	/**
	 * Gets the checkout address for one Match type.
	 *
	 * @param string $match_type billing_address or shipping_address.
	 * @return array<string, string> Address fields.
	 */
	private function address( string $match_type ): array {
		return array(
			'address_line_1' => 'billing_address' === $match_type ? '1 Billing Street' : '2 Shipping Street',
			'address_line_2' => '',
			'city'           => 'billing_address' === $match_type ? 'Billville' : 'Shipville',
			'state'          => 'CA',
			'postcode'       => '90210',
			'country'        => 'US',
		);
	}

	/**
	 * Runs classic checkout validation for the Buyer.
	 *
	 * @return WP_Error Validation errors.
	 */
	private function validate_classic_checkout(): WP_Error {
		$data = array( 'billing_email' => 'buyer@example.com' );
		foreach ( array(
			'billing_'  => $this->address( 'billing_address' ),
			'shipping_' => $this->address( 'shipping_address' ),
		) as $prefix => $address ) {
			$data[ $prefix . 'address_1' ] = $address['address_line_1'];
			$data[ $prefix . 'address_2' ] = $address['address_line_2'];
			$data[ $prefix . 'city' ]      = $address['city'];
			$data[ $prefix . 'state' ]     = $address['state'];
			$data[ $prefix . 'postcode' ]  = $address['postcode'];
			$data[ $prefix . 'country' ]   = $address['country'];
		}
		$errors = new WP_Error();

		do_action( 'woocommerce_after_checkout_validation', $data, $errors );

		return $errors;
	}

	/**
	 * Runs Store API pre-payment validation for the Buyer.
	 *
	 * @return WP_Error Validation errors.
	 */
	private function validate_store_api_checkout(): WP_Error {
		$errors = new WP_Error();

		do_action( 'woocommerce_checkout_validate_order_before_payment', $this->order(), $errors );

		return $errors;
	}

	/**
	 * Runs pay-for-order validation for the Buyer.
	 *
	 * @return string[] Error notices added during validation.
	 */
	private function validate_order_pay(): array {
		wc_clear_notices();

		do_action( 'woocommerce_before_pay_action', $this->order() );

		$notices = wp_list_pluck( wc_get_notices( 'error' ), 'notice' );
		wc_clear_notices();

		return $notices;
	}

	/**
	 * Builds an unsaved order placed by the Buyer.
	 *
	 * @return WC_Order Order with the Buyer's email, customer ID and addresses.
	 */
	private function order(): WC_Order {
		$order    = new WC_Order();
		$billing  = $this->address( 'billing_address' );
		$shipping = $this->address( 'shipping_address' );
		$order->set_customer_id( $this->buyer_id );
		$order->set_billing_email( 'buyer@example.com' );
		$order->set_billing_address_1( $billing['address_line_1'] );
		$order->set_billing_city( $billing['city'] );
		$order->set_billing_state( $billing['state'] );
		$order->set_billing_postcode( $billing['postcode'] );
		$order->set_billing_country( $billing['country'] );
		$order->set_shipping_address_1( $shipping['address_line_1'] );
		$order->set_shipping_city( $shipping['city'] );
		$order->set_shipping_state( $shipping['state'] );
		$order->set_shipping_postcode( $shipping['postcode'] );
		$order->set_shipping_country( $shipping['country'] );

		return $order;
	}
}
