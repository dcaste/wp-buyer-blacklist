<?php
/**
 * Tests immutable Blacklist entry identities.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Entries\AuditLog;
use WP_Buyer_Blacklist\Entries\EmailEntry;
use WP_Buyer_Blacklist\Entries\EntryRepository;

/**
 * Covers the entry update REST boundary.
 */
class EntryUpdateIntegrationTest extends WP_UnitTestCase {

	/**
	 * Signs in a Blacklist operator.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Reports real entry and Blocked attempt totals for the admin summary.
	 *
	 * @return void
	 */
	public function test_summary_counts_entries_by_status_and_blocked_attempts(): void {
		global $wpdb;
		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$this->assertTrue( $entries->create( EmailEntry::from_email( 'active@example.com' ), 'Fraud' ) );
		$this->assertTrue( $entries->create( EmailEntry::from_email( 'inactive@example.com' ), 'Fraud' ) );
		$all = $entries->all();
		$this->assertTrue( $entries->set_active( (int) $all[0]['id'], false ) );
		$this->assertTrue( ( new BlockedAttemptLog( $wpdb ) )->record_blocked_attempt( (int) $all[1]['id'], 'active@example.com' ) );

		$this->assertSame(
			array(
				'total_entries'    => 2,
				'active_entries'   => 1,
				'inactive_entries' => 1,
				'blocked_attempts' => 1,
			),
			$entries->summary()
		);
	}

	/**
	 * Rejects an attempt to change an entry identity.
	 *
	 * @return void
	 */
	public function test_rejects_identity_fields_when_updating_an_entry(): void {
		global $wpdb;
		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$this->assertTrue( $entries->create( EmailEntry::from_email( 'buyer@example.com' ), 'Fraud' ) );
		$entry_id = (int) $entries->all()[0]['id'];
		$request  = new WP_REST_Request( 'PATCH', '/wp-buyer-blacklist/v1/email-entries/' . $entry_id );
		foreach ( array(
			'email'      => 'replacement@example.com',
			'match_type' => 'customer_id',
		) as $field => $value ) {
			$request->set_param( $field, $value );
			$response = rest_do_request( $request );

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'wp_buyer_blacklist_identity_immutable', $response->get_data()['code'] );
			$request->set_param( $field, null );
		}
		$this->assertSame( 'buyer@example.com', $entries->all()[0]['value'] );
	}

	/**
	 * Allows reason and status changes without changing the identity.
	 *
	 * @return void
	 */
	public function test_allows_reason_and_status_updates(): void {
		global $wpdb;
		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$this->assertTrue( $entries->create( EmailEntry::from_email( 'buyer@example.com' ), 'Fraud' ) );
		$entry_id = (int) $entries->all()[0]['id'];

		$reason_request = new WP_REST_Request( 'PATCH', '/wp-buyer-blacklist/v1/email-entries/' . $entry_id );
		$reason_request->set_param( 'reason', 'Confirmed fraud' );
		$status_request = new WP_REST_Request( 'PATCH', '/wp-buyer-blacklist/v1/email-entries/' . $entry_id );
		$status_request->set_param( 'is_active', false );

		$this->assertSame( 200, rest_do_request( $reason_request )->get_status() );
		$this->assertSame( 200, rest_do_request( $status_request )->get_status() );
		$this->assertSame( 'Confirmed fraud', $entries->all()[0]['reason'] );
		$this->assertSame( '0', $entries->all()[0]['is_active'] );
		$this->assertSame( array( 'deactivated', 'reason_changed', 'created' ), wp_list_pluck( ( new AuditLog( $wpdb ) )->audit_events( $entry_id ), 'action' ) );
	}

	/**
	 * Saving the reason or status an entry already has succeeds without an Audit event.
	 *
	 * @return void
	 */
	public function test_unchanged_updates_succeed_without_an_audit_event(): void {
		global $wpdb;
		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$this->assertTrue( $entries->create( EmailEntry::from_email( 'buyer@example.com' ), 'Fraud' ) );
		$entry_id = (int) $entries->all()[0]['id'];

		$reason_request = new WP_REST_Request( 'PATCH', '/wp-buyer-blacklist/v1/email-entries/' . $entry_id );
		$reason_request->set_param( 'reason', 'Fraud' );
		$status_request = new WP_REST_Request( 'PATCH', '/wp-buyer-blacklist/v1/email-entries/' . $entry_id );
		$status_request->set_param( 'is_active', true );

		$this->assertSame( 200, rest_do_request( $reason_request )->get_status() );
		$this->assertSame( 200, rest_do_request( $status_request )->get_status() );
		$this->assertSame( array( 'created' ), wp_list_pluck( ( new AuditLog( $wpdb ) )->audit_events( $entry_id ), 'action' ) );
	}

	/**
	 * Updating an entry that does not exist is still not found.
	 *
	 * @return void
	 */
	public function test_updating_a_missing_entry_is_not_found(): void {
		global $wpdb;
		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );

		$request = new WP_REST_Request( 'PATCH', '/wp-buyer-blacklist/v1/email-entries/999999' );
		$request->set_param( 'reason', 'Fraud' );

		$this->assertSame( 404, rest_do_request( $request )->get_status() );
		$this->assertFalse( $entries->set_active( 999999, false ) );
	}

	/**
	 * Rolls back a new entry whose Audit event cannot be saved, and reports it as a failure, not a duplicate.
	 *
	 * @return void
	 */
	public function test_entry_is_not_created_when_its_audit_event_fails(): void {
		global $wpdb;
		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$break   = static function ( string $query ) use ( $wpdb ): string {
			return str_starts_with( $query, 'INSERT INTO `' . $wpdb->prefix . 'buyer_blacklist_audit_events`' ) ? 'SELECT broken FROM nowhere' : $query;
		};
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors( true );

		$request = new WP_REST_Request( 'POST', '/wp-buyer-blacklist/v1/email-entries' );
		$request->set_param( 'email', 'buyer@example.com' );
		$request->set_param( 'reason', 'Fraud' );
		$response = rest_do_request( $request );

		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $break );

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( 'wp_buyer_blacklist_create_failed', $response->as_error()->get_error_code() );
		$this->assertSame( array(), $entries->all() );
	}
}
