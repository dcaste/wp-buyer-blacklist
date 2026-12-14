<?php
/**
 * Tests schema indexing, REST list pagination, and batched CSV existence lookups.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Entries\AuditLog;
use WP_Buyer_Blacklist\Entries\EmailEntry;
use WP_Buyer_Blacklist\Entries\EntryRepository;
use WP_Buyer_Blacklist\ImportExport\ImportHistory;
use WP_Buyer_Blacklist\Storage\Schema;

/**
 * Covers the created_at index, bounded REST list queries, and batched existence lookups.
 */
class QueryBoundsIntegrationTest extends WP_UnitTestCase {

	/**
	 * Creates a created_at index on the blocked attempts table.
	 *
	 * @return void
	 */
	public function test_blocked_attempts_table_has_created_at_index(): void {
		global $wpdb;

		delete_option( 'wp_buyer_blacklist_database_version' );
		( new Schema( $wpdb ) )->install();

		$table   = $wpdb->prefix . Schema::BLOCKED_ATTEMPTS_TABLE;
		$indexes = $wpdb->get_col( "SHOW INDEX FROM {$table} WHERE Key_name = 'created_at'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name uses only the WordPress prefix.

		$this->assertNotEmpty( $indexes );
	}

	/**
	 * Paginates entries, audit events, blocked attempts, and import history via REST.
	 *
	 * @return void
	 */
	public function test_rest_list_endpoints_respect_page_and_per_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;

		$audit_log        = new AuditLog( $wpdb );
		$blocked_attempts = new BlockedAttemptLog( $wpdb );
		$entries          = new EntryRepository( $wpdb, $audit_log, $blocked_attempts );
		$import_history   = new ImportHistory( $wpdb );

		for ( $i = 1; $i <= 3; $i++ ) {
			$entries->create( EmailEntry::from_email( "buyer{$i}@example.com" ), "Reason {$i}" );
			$import_history->record_import( "file-{$i}.csv", 1, 1, 0, 0 );
		}

		$all      = $entries->all();
		$entry_id = (int) $all[0]['id'];
		$entries->update_reason( $entry_id, 'Updated reason 1' );
		$entries->update_reason( $entry_id, 'Updated reason 2' );
		for ( $i = 1; $i <= 3; $i++ ) {
			$blocked_attempts->record_blocked_attempt( $entry_id, "buyer{$i}@example.com" );
		}

		$entries_request = new WP_REST_Request( 'GET', '/wp-buyer-blacklist/v1/email-entries' );
		$entries_request->set_param( 'per_page', 2 );
		$entries_request->set_param( 'page', 2 );
		$entries_response = rest_do_request( $entries_request );
		$this->assertSame( 200, $entries_response->get_status() );
		$this->assertCount( 1, $entries_response->get_data() );

		$audit_request = new WP_REST_Request( 'GET', "/wp-buyer-blacklist/v1/email-entries/{$entry_id}" );
		$audit_request->set_param( 'per_page', 2 );
		$audit_request->set_param( 'page', 1 );
		$audit_response = rest_do_request( $audit_request );
		$this->assertSame( 200, $audit_response->get_status() );
		$this->assertCount( 2, $audit_response->get_data() );

		$attempts_request = new WP_REST_Request( 'GET', "/wp-buyer-blacklist/v1/email-entries/{$entry_id}/blocked-attempts" );
		$attempts_request->set_param( 'per_page', 2 );
		$attempts_request->set_param( 'page', 2 );
		$attempts_response = rest_do_request( $attempts_request );
		$this->assertSame( 200, $attempts_response->get_status() );
		$this->assertCount( 1, $attempts_response->get_data() );

		$history_request = new WP_REST_Request( 'GET', '/wp-buyer-blacklist/v1/import-history' );
		$history_request->set_param( 'per_page', 2 );
		$history_request->set_param( 'page', 2 );
		$history_response = rest_do_request( $history_request );
		$this->assertSame( 200, $history_response->get_status() );
		$this->assertCount( 1, $history_response->get_data() );
	}

	/**
	 * Checks multiple identities in a batched lookup.
	 *
	 * @return void
	 */
	public function test_existing_identity_keys_batches_existence_checks(): void {
		global $wpdb;

		$entries = new EntryRepository( $wpdb, new AuditLog( $wpdb ), new BlockedAttemptLog( $wpdb ) );
		$first   = EmailEntry::from_email( 'existing@example.com' );
		$second  = EmailEntry::from_email( 'missing@example.com' );
		$entries->create( $first, 'Fraud' );

		$keys = $entries->existing_identity_keys(
			array(
				array( 'email', $first->canonical_hash() ),
				array( 'email', $second->canonical_hash() ),
			)
		);

		$this->assertSame( array( 'email:' . $first->canonical_hash() => true ), $keys );
	}
}
