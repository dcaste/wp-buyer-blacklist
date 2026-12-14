<?php
/**
 * Tests address canonicalization at checkout and on upgrade.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Entries\AddressEntry;
use WP_Buyer_Blacklist\Entries\AuditLog;
use WP_Buyer_Blacklist\Entries\EntryRepository;
use WP_Buyer_Blacklist\Storage\Schema;

/**
 * Covers non-ASCII case folding, addresses without a state and the version 5 upgrade.
 */
class AddressCanonicalizationIntegrationTest extends WP_UnitTestCase {

	/**
	 * Entry storage.
	 *
	 * @var EntryRepository
	 */
	private EntryRepository $entries;

	/**
	 * Sets up entry storage.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->entries = new EntryRepository( $GLOBALS['wpdb'], new AuditLog( $GLOBALS['wpdb'] ), new BlockedAttemptLog( $GLOBALS['wpdb'] ) );
	}

	/**
	 * Blocks a checkout that changes only the case of non-ASCII letters.
	 *
	 * @return void
	 */
	public function test_checkout_blocks_an_address_with_different_non_ascii_case(): void {
		$this->assertTrue( $this->entries->create_address( AddressEntry::from_fields( 'billing_address', $this->address( 'Münchner Straße 1', 'München' ), WC()->countries->get_countries() ), 'Fraud' ) );

		$this->assertTrue( $this->checkout_is_blocked( $this->address( 'MÜNCHNER STRAẞE 1', 'MÜNCHEN' ) ) );
	}

	/**
	 * Enrolls and blocks an address from a country without states.
	 *
	 * @return void
	 */
	public function test_checkout_blocks_an_address_without_a_state(): void {
		$this->assertTrue( $this->entries->create_address( AddressEntry::from_fields( 'billing_address', $this->address( 'Marienplatz 1', 'München' ), WC()->countries->get_countries() ), 'Fraud' ) );

		$this->assertTrue( $this->checkout_is_blocked( $this->address( 'Marienplatz 1', 'München' ) ) );
	}

	/**
	 * Rewrites address entries stored with the earlier ASCII-only lowercasing.
	 *
	 * @return void
	 */
	public function test_upgrade_recanonicalizes_stored_address_entries(): void {
		global $wpdb;

		$table = $wpdb->prefix . Schema::ENTRIES_TABLE;
		$this->insert_legacy_entry( 'Münchner Straße 1', 'MÜNCHEN' );
		$this->insert_legacy_entry( 'Marienplatz 1', 'MüNCHEN' );
		// Same Buyer as the row above once lowercased, so the upgrade must leave it alone.
		$this->insert_legacy_entry( 'Marienplatz 1', 'mÜNCHEN' );
		update_option( 'wp_buyer_blacklist_database_version', '4' );

		( new Schema( $wpdb ) )->install();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test fixture over the plugin table.
		$cities = $wpdb->get_col( "SELECT canonical_value FROM {$table} ORDER BY id" );
		$this->assertSame( array( 'münchen', 'münchen', 'mÜnchen' ), array_map( static fn( string $value ): string => json_decode( $value, true )['city'], $cities ) );
		$this->assertTrue( $this->checkout_is_blocked( $this->address( 'Münchner Straße 1', 'München' ) ) );
		$this->assertTrue( $this->checkout_is_blocked( $this->address( 'Marienplatz 1', 'München' ) ) );
		$this->assertSame( Schema::DATABASE_VERSION, get_option( 'wp_buyer_blacklist_database_version' ) );
	}

	/**
	 * Stores an entry the way version 4 canonicalized it: strtolower() leaves non-ASCII capitals.
	 *
	 * @param string $street Address line 1.
	 * @param string $city   City.
	 * @return void
	 */
	private function insert_legacy_entry( string $street, string $city ): void {
		global $wpdb;

		$fields            = array_map( 'strtolower', $this->address( $street, $city ) );
		$fields['country'] = 'DE';
		$value             = (string) wp_json_encode( $fields );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test fixture over the plugin table.
		$wpdb->insert(
			$wpdb->prefix . Schema::ENTRIES_TABLE,
			array(
				'match_type'      => 'billing_address',
				'value'           => $value,
				'canonical_value' => $value,
				'canonical_hash'  => hash( 'sha256', $value ),
				'reason'          => 'Fraud',
				'is_active'       => 1,
				'created_at'      => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Runs Store API pre-payment validation for a billing address.
	 *
	 * @param array<string, string> $address Billing address fields.
	 * @return bool Whether checkout was blocked.
	 */
	private function checkout_is_blocked( array $address ): bool {
		$order = new WC_Order();
		$order->set_billing_email( 'buyer@example.com' );
		$order->set_billing_address_1( $address['address_line_1'] );
		$order->set_billing_city( $address['city'] );
		$order->set_billing_state( $address['state'] );
		$order->set_billing_postcode( $address['postcode'] );
		$order->set_billing_country( $address['country'] );
		$errors = new WP_Error();

		do_action( 'woocommerce_checkout_validate_order_before_payment', $order, $errors );

		return $errors->has_errors();
	}

	/**
	 * Builds a German address, which has no state.
	 *
	 * @param string $street Address line 1.
	 * @param string $city   City.
	 * @return array<string, string> Address fields.
	 */
	private function address( string $street, string $city ): array {
		return array(
			'address_line_1' => $street,
			'address_line_2' => '',
			'city'           => $city,
			'state'          => '',
			'postcode'       => '80331',
			'country'        => 'DE',
		);
	}
}
