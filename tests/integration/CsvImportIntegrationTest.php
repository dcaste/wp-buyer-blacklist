<?php
/**
 * Tests CSV import REST actions.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Entries\AddressEntry;
use WP_Buyer_Blacklist\Entries\AuditLog;
use WP_Buyer_Blacklist\Entries\CustomerIdEntry;
use WP_Buyer_Blacklist\Entries\EmailEntry;
use WP_Buyer_Blacklist\Entries\EntryRepository;
use WP_Buyer_Blacklist\ImportExport\CsvExporter;

/**
 * Covers confirmation of validated imports.
 */
class CsvImportIntegrationTest extends WP_UnitTestCase {

	/**
	 * Imports validated rows as active entries and records imported audit events.
	 *
	 * @return void
	 */
	public function test_imports_a_validated_csv(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$repository = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$validation = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/validate' );
		$validation->set_param( 'csv', "match_type,email,reason\nemail,imported@example.com,CSV test\n" );
		$validation = rest_do_request( $validation );
		$this->assertSame( 200, $validation->get_status() );

		$this->assertSame( 1, $validation->get_data()['valid'] );
		$confirmation = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/confirm' );
		$confirmation->set_param( 'token', $validation->get_data()['token'] );
		$result = rest_do_request( $confirmation );
		$this->assertSame( 200, $result->get_status() );

		$this->assertSame( 1, $result->get_data()['created'] );
		$this->assertSame( 'imported@example.com', $repository->all()[0]['value'] );
		$this->assertSame( 'imported', ( new AuditLog( $wpdb ) )->audit_events( (int) $repository->all()[0]['id'] )[0]['action'] );
	}

	/**
	 * Rejects a Customer ID row whose Customer does not exist before confirmation.
	 *
	 * @return void
	 */
	public function test_rejects_customer_ids_without_a_customer(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$missing_id  = $customer_id + 1000;
		$validation  = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/validate' );
		$validation->set_param( 'csv', "match_type,customer_id\ncustomer_id,{$customer_id}\ncustomer_id,{$missing_id}\n" );

		$validation = rest_do_request( $validation );

		$this->assertSame( 200, $validation->get_status() );
		$this->assertSame( 1, $validation->get_data()['valid'] );
		$this->assertSame(
			array(
				array(
					'row'    => 3,
					'reason' => "No Customer exists with ID {$missing_id}.",
				),
			),
			$validation->get_data()['rejected']
		);
	}

	/**
	 * Round-trips every Match type and preserves active and inactive entries.
	 *
	 * @return void
	 */
	public function test_round_trips_all_entry_types_and_statuses(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$repository = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$address    = array(
			'address_line_1' => '1 Test Street',
			'address_line_2' => 'Apt 2',
			'city'           => 'Testville',
			'state'          => 'CA',
			'postcode'       => '90210',
			'country'        => 'US',
		);

		$this->assertTrue( $repository->create( EmailEntry::from_email( 'buyer@example.com' ), 'Email reason' ) );
		$this->assertTrue( $repository->create_customer_id( CustomerIdEntry::from_customer_id( self::factory()->user->create( array( 'role' => 'customer' ) ) ), 'Customer ID reason' ) );
		$this->assertTrue( $repository->create_address( AddressEntry::from_fields( 'billing_address', $address, WC()->countries->get_countries() ), 'Billing reason' ) );
		$this->assertTrue( $repository->create_address( AddressEntry::from_fields( 'shipping_address', $address, WC()->countries->get_countries() ), 'Shipping reason' ) );

		$entries = $repository->all();
		foreach ( $entries as $entry ) {
			if ( in_array( $entry['match_type'], array( 'customer_id', 'shipping_address' ), true ) ) {
				$this->assertTrue( $repository->set_active( (int) $entry['id'], false ) );
			}
		}
		$csv = ( new CsvExporter( $wpdb ) )->export_csv();
		$this->assertSame( array( 'match_type', 'email', 'customer_id', 'address_line_1', 'address_line_2', 'city', 'state', 'postcode', 'country', 'reason', 'status' ), str_getcsv( explode( "\n", $csv )[0] ) );

		foreach ( $entries as $entry ) {
			$this->assertTrue( $repository->delete( (int) $entry['id'] ) );
		}
		$validation = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/validate' );
		$validation->set_param( 'csv', $csv );
		$validation = rest_do_request( $validation );
		$this->assertSame( 200, $validation->get_status() );
		$this->assertSame( 4, $validation->get_data()['valid'] );
		$confirmation = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/confirm' );
		$confirmation->set_param( 'token', $validation->get_data()['token'] );
		$result = rest_do_request( $confirmation );
		$this->assertSame( 200, $result->get_status() );

		$this->assertSame( 4, $result->get_data()['created'] );
		$statuses = array_column( $repository->all(), 'is_active', 'match_type' );
		ksort( $statuses );
		$this->assertSame(
			array(
				'billing_address'  => '1',
				'customer_id'      => '0',
				'email'            => '1',
				'shipping_address' => '0',
			),
			$statuses
		);
	}

	/**
	 * Exports formula-like values as text and imports them back unchanged.
	 *
	 * @return void
	 */
	public function test_export_neutralizes_formulas_and_import_restores_them(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$repository = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$address    = array(
			'address_line_1' => '=HYPERLINK("https://example.com")',
			'address_line_2' => '-1',
			'city'           => '@Testville',
			'state'          => '+CA',
			'postcode'       => '90210',
			'country'        => 'US',
		);
		$this->assertTrue( $repository->create_address( AddressEntry::from_fields( 'billing_address', $address, WC()->countries->get_countries() ), '=1+1' ) );
		$before = $repository->all()[0];

		$csv = ( new CsvExporter( $wpdb ) )->export_csv();
		$row = str_getcsv( explode( "\n", trim( $csv ) )[1] );

		$this->assertSame( array( '\'=hyperlink("https://example.com")', '\'-1', '\'@testville', '\'+ca', '90210', 'US', '\'=1+1' ), array_slice( $row, 3, 7 ) );

		$this->assertTrue( $repository->delete( (int) $before['id'] ) );
		$validation = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/validate' );
		$validation->set_param( 'csv', $csv );
		$validation = rest_do_request( $validation );
		$this->assertSame( 1, $validation->get_data()['valid'] );
		$confirmation = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/confirm' );
		$confirmation->set_param( 'token', $validation->get_data()['token'] );
		$this->assertSame( 1, rest_do_request( $confirmation )->get_data()['created'] );

		$after = $repository->all()[0];
		$this->assertSame( $before['value'], $after['value'] );
		$this->assertSame( '=1+1', $after['reason'] );
	}

	/**
	 * Uses up the confirmation token before importing any row.
	 *
	 * @return void
	 */
	public function test_confirmation_token_is_used_up_before_rows_are_imported(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$token          = $this->validate_csv( "match_type,email,reason\nemail,imported@example.com,CSV test\n", 'buyers.csv' );
		$token_at_write = null;
		$watch          = static function ( string $query ) use ( $wpdb, $token, &$token_at_write ): string {
			if ( null === $token_at_write && str_starts_with( $query, 'INSERT INTO `' . $wpdb->prefix . 'buyer_blacklist_entries`' ) ) {
				$token_at_write = false !== get_transient( 'wp_buyer_blacklist_import_' . get_current_user_id() . '_' . $token );
			}
			return $query;
		};
		add_filter( 'query', $watch );

		$first = $this->confirm_csv( $token );
		remove_filter( 'query', $watch );
		$second = $this->confirm_csv( $token );

		$this->assertSame( 200, $first->get_status() );
		$this->assertFalse( $token_at_write, 'The token was still usable while rows were written.' );
		$this->assertSame( 400, $second->get_status() );
		$this->assertCount( 1, $this->import_history() );
	}

	/**
	 * Counts a row that became a duplicate after validation once, as a duplicate.
	 *
	 * @return void
	 */
	public function test_row_that_becomes_a_duplicate_is_counted_once(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$token = $this->validate_csv( "match_type,email,reason\nemail,imported@example.com,CSV test\nemail,other@example.com,CSV test\n", 'buyers.csv' );
		$this->assertTrue( ( new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) ) )->create( EmailEntry::from_email( 'imported@example.com' ), 'Added meanwhile' ) );

		// The duplicate insert is expected to fail; keep its database error out of the test output.
		$suppress = $wpdb->suppress_errors( true );
		$result   = $this->confirm_csv( $token )->get_data();
		$wpdb->suppress_errors( $suppress );

		$this->assertSame( 1, $result['created'] );
		$this->assertCount( 1, $result['duplicates'] );
		$history = $this->import_history()[0];
		$this->assertSame( array( '2', '1', '1' ), array( $history['entries_found'], $history['entries_created'], $history['duplicates'] ) );
	}

	/**
	 * Names an import without a file name in the history.
	 *
	 * @return void
	 */
	public function test_import_without_a_file_name_gets_a_default_name(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->confirm_csv( $this->validate_csv( "match_type,email,reason\nemail,imported@example.com,CSV test\n", null ) );

		$this->assertSame( 'CSV import', $this->import_history()[0]['file_name'] );
	}

	/**
	 * Validates CSV text through the REST API.
	 *
	 * @param string      $csv       CSV text.
	 * @param string|null $file_name Uploaded file name, or null for none.
	 * @return string Confirmation token.
	 */
	private function validate_csv( string $csv, ?string $file_name ): string {
		$request = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/validate' );
		$request->set_param( 'csv', $csv );
		if ( null !== $file_name ) {
			$request->set_param( 'filename', $file_name );
		}

		return rest_do_request( $request )->get_data()['token'];
	}

	/**
	 * Confirms a validated import through the REST API.
	 *
	 * @param string $token Confirmation token.
	 * @return WP_REST_Response
	 */
	private function confirm_csv( string $token ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/csv-import/confirm' );
		$request->set_param( 'token', $token );

		return rest_do_request( $request );
	}

	/**
	 * Gets the import history through the REST API.
	 *
	 * @return list<array<string, string>>
	 */
	private function import_history(): array {
		return rest_do_request( new WP_REST_Request( 'GET', '/wp-buyer-blacklist/v1/import-history' ) )->get_data();
	}
}
