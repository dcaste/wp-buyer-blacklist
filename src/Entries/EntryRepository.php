<?php
/**
 * Blacklist entry persistence.
 *
 * @package WP_Buyer_Blacklist
 */

namespace WP_Buyer_Blacklist\Entries;

use WP_Buyer_Blacklist\Enforcement\ActiveAddressEntryFinder;
use WP_Buyer_Blacklist\Enforcement\ActiveCustomerIdEntryFinder;
use WP_Buyer_Blacklist\Enforcement\ActiveEmailEntryFinder;
use WP_Buyer_Blacklist\Enforcement\BlockedAttemptLog;
use WP_Buyer_Blacklist\Storage\Schema;

/**
 * Stores and finds Blacklist entries of every Match type.
 */
final class EntryRepository implements ActiveAddressEntryFinder, ActiveCustomerIdEntryFinder, ActiveEmailEntryFinder {

	/**
	 * Default maximum number of entries returned by list queries.
	 */
	public const DEFAULT_LIST_LIMIT = 500;

	/**
	 * Hard upper bound on entries returned by a single list query.
	 */
	public const MAX_LIST_LIMIT = 1000;

	/**
	 * Batch size for chunked identity existence lookups.
	 */
	private const IDENTITY_LOOKUP_BATCH_SIZE = 100;

	/**
	 * WordPress database connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $database;

	/**
	 * Entries table name.
	 *
	 * @var string
	 */
	private string $table_name;

	/**
	 * Audit events for entry changes.
	 *
	 * @var AuditLog
	 */
	private AuditLog $audit_log;

	/**
	 * Blocked attempts removed with their entry.
	 *
	 * @var BlockedAttemptLog
	 */
	private BlockedAttemptLog $blocked_attempts;

	/**
	 * Creates the repository.
	 *
	 * @param \wpdb             $database         WordPress database connection.
	 * @param AuditLog          $audit_log        Audit events for entry changes.
	 * @param BlockedAttemptLog $blocked_attempts Blocked attempts removed with their entry.
	 */
	public function __construct( \wpdb $database, AuditLog $audit_log, BlockedAttemptLog $blocked_attempts ) {
		$this->database         = $database;
		$this->table_name       = $database->prefix . Schema::ENTRIES_TABLE;
		$this->audit_log        = $audit_log;
		$this->blocked_attempts = $blocked_attempts;
	}

	/**
	 * Creates an active email Blacklist entry.
	 *
	 * @param EmailEntry $entry  Email identity to store.
	 * @param string     $reason Operator-provided reason.
	 * @return bool Whether an entry was created.
	 */
	public function create( EmailEntry $entry, string $reason ): bool {
		return true === $this->insert( 'email', $entry->canonical_value(), $entry->canonical_hash(), $reason, true, 'created' );
	}

	/**
	 * Creates an active Customer-ID Blacklist entry.
	 *
	 * @param CustomerIdEntry $entry  Customer identity to store.
	 * @param string          $reason Operator-provided reason.
	 * @return bool Whether an entry was created.
	 */
	public function create_customer_id( CustomerIdEntry $entry, string $reason ): bool {
		return true === $this->insert( 'customer_id', $entry->canonical_value(), $entry->canonical_hash(), $reason, true, 'created' );
	}

	/**
	 * Creates an active address Blacklist entry.
	 *
	 * @param AddressEntry $entry  Address identity to store.
	 * @param string       $reason Operator-provided reason.
	 * @return bool Whether an entry was created.
	 */
	public function create_address( AddressEntry $entry, string $reason ): bool {
		return true === $this->insert( $entry->match_type(), (string) wp_json_encode( $entry->canonical_value() ), $entry->canonical_hash(), $reason, true, 'created' );
	}

	/**
	 * Checks whether a Blacklist entry already has this identity.
	 *
	 * @param string $match_type     Match type.
	 * @param string $canonical_hash Database-safe identity key.
	 * @return bool Whether the entry exists.
	 */
	public function exists( string $match_type, string $canonical_hash ): bool {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		$query = $this->database->prepare( "SELECT id FROM {$this->table_name} WHERE match_type = %s AND canonical_hash = %s", $match_type, $canonical_hash );

		return null !== $this->database->get_var( $query );
	}

	/**
	 * Creates an entry validated by the CSV importer.
	 *
	 * @param array{match_type: string, value: string|array<string, string>, canonical_hash: string, reason: string, is_active: bool, row: int} $entry Validated import entry.
	 * @return string created, duplicate, or failed.
	 */
	public function create_imported( array $entry ): string {
		$value    = is_array( $entry['value'] ) ? (string) wp_json_encode( $entry['value'] ) : $entry['value'];
		$recorded = $this->insert( $entry['match_type'], $value, $entry['canonical_hash'], $entry['reason'], $entry['is_active'], 'imported' );
		if ( null !== $recorded ) {
			return $recorded ? 'created' : 'failed';
		}

		return $this->exists( $entry['match_type'], $entry['canonical_hash'] ) ? 'duplicate' : 'failed';
	}

	/**
	 * Inserts one entry row and records its Audit event.
	 *
	 * The stored value is the Canonical value, so value and canonical_value
	 * hold the same text.
	 *
	 * @param string $match_type      Match type.
	 * @param string $canonical_value Canonical value, JSON-encoded for addresses.
	 * @param string $canonical_hash  Database-safe identity key.
	 * @param string $reason          Operator-provided reason.
	 * @param bool   $is_active       Whether the entry blocks checkout.
	 * @param string $audit_action    Audit event action, such as created or imported.
	 * @return bool|null Null when the row was not inserted, false when the Audit event failed and the row was rolled back, true when both were saved.
	 */
	private function insert( string $match_type, string $canonical_value, string $canonical_hash, string $reason, bool $is_active, string $audit_action ): ?bool {
		if ( false === $this->database->query( 'START TRANSACTION' ) ) {
			return false;
		}

		$result = $this->database->insert(
			$this->table_name,
			array(
				'match_type'      => $match_type,
				'value'           => $canonical_value,
				'canonical_value' => $canonical_value,
				'canonical_hash'  => $canonical_hash,
				'reason'          => $reason,
				'is_active'       => $is_active ? 1 : 0,
				'created_at'      => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( 1 !== $result ) {
			$this->database->query( 'ROLLBACK' );
			return null;
		}

		return $this->commit_if( $this->audit_log->record( (int) $this->database->insert_id, $audit_action ) );
	}

	/**
	 * Updates columns of one entry and records the Audit event in one transaction.
	 *
	 * Saving the value an entry already has succeeds without an Audit event,
	 * because nothing changed.
	 *
	 * @param int                  $entry_id     Entry identifier.
	 * @param array<string, mixed> $data         Columns to update.
	 * @param string[]             $format       Formats of the columns.
	 * @param string               $audit_action Audit event action.
	 * @return bool Whether the entry exists and now holds the data.
	 */
	private function update( int $entry_id, array $data, array $format, string $audit_action ): bool {
		if ( false === $this->database->query( 'START TRANSACTION' ) ) {
			return false;
		}

		$result = $this->database->update( $this->table_name, $data, array( 'id' => $entry_id ), $format, array( '%d' ) );
		if ( 0 === $result ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
			return $this->commit_if( null !== $this->database->get_var( $this->database->prepare( "SELECT id FROM {$this->table_name} WHERE id = %d", $entry_id ) ) );
		}

		return $this->commit_if( 1 === $result && $this->audit_log->record( $entry_id, $audit_action ) );
	}

	/**
	 * Ends the open transaction: commits on success, rolls back otherwise.
	 *
	 * @param bool $succeeded Whether every write in the transaction succeeded.
	 * @return bool Whether the transaction was committed.
	 */
	private function commit_if( bool $succeeded ): bool {
		if ( ! $succeeded ) {
			$this->database->query( 'ROLLBACK' );
			return false;
		}

		return false !== $this->database->query( 'COMMIT' );
	}

	/**
	 * Updates an entry reason.
	 *
	 * @param int    $entry_id Entry identifier.
	 * @param string $reason   New reason.
	 * @return bool Whether the entry exists and now has this reason.
	 */
	public function update_reason( int $entry_id, string $reason ): bool {
		return $this->update( $entry_id, array( 'reason' => $reason ), array( '%s' ), 'reason_changed' );
	}

	/**
	 * Activates or deactivates an entry.
	 *
	 * @param int  $entry_id Entry identifier.
	 * @param bool $active   Whether the entry is active.
	 * @return bool Whether the entry exists and now has this status.
	 */
	public function set_active( int $entry_id, bool $active ): bool {
		return $this->update( $entry_id, array( 'is_active' => $active ? 1 : 0 ), array( '%d' ), $active ? 'activated' : 'deactivated' );
	}

	/**
	 * Deletes an entry and retains only its deletion event.
	 *
	 * @param int $entry_id Entry identifier.
	 * @return bool Whether the entry was deleted.
	 */
	public function delete( int $entry_id ): bool {
		return $this->remove( $entry_id, 'deleted' );
	}

	/**
	 * Erases an identity and its personal data.
	 *
	 * @param int $entry_id Entry identifier.
	 * @return bool Whether the identity was erased.
	 */
	public function erase( int $entry_id ): bool {
		return $this->remove( $entry_id, 'erased' );
	}

	/**
	 * Removes an entry and its associated personal data.
	 *
	 * @param int    $entry_id Entry identifier.
	 * @param string $action   Minimal retained Audit event action.
	 * @return bool Whether the identity was removed.
	 */
	private function remove( int $entry_id, string $action ): bool {
		if ( false === $this->database->query( 'START TRANSACTION' ) ) {
			return false;
		}

		$events_deleted   = $this->audit_log->delete_for_entry( $entry_id );
		$attempts_deleted = $this->blocked_attempts->delete_for_entry( $entry_id );
		$entry_deleted    = $this->database->delete( $this->table_name, array( 'id' => $entry_id ), array( '%d' ) );
		$event_created    = 1 === $entry_deleted && $this->audit_log->record( null, $action );

		return $this->commit_if( false !== $events_deleted && false !== $attempts_deleted && $event_created );
	}

	/**
	 * Finds every active Blacklist entry matching a WooCommerce Customer ID.
	 *
	 * @param int $customer_id WooCommerce Customer ID.
	 * @return list<int> Matching entry identifiers.
	 */
	public function matching_active_customer_id_entry_ids( int $customer_id ): array {
		if ( $customer_id <= 0 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		$query = $this->database->prepare(
			"SELECT id FROM {$this->table_name} WHERE match_type = %s AND canonical_hash = %s AND is_active = %d",
			'customer_id',
			hash( 'sha256', (string) $customer_id ),
			1
		);

		return $this->active_entry_ids( $query, 'customer_id' );
	}

	/**
	 * Finds the entries for any of several identities in one query.
	 *
	 * Returns the same columns and order as all(), so callers can show the
	 * entries without loading the whole table.
	 *
	 * @param list<array{0: string, 1: string}> $identities Pairs of Match type and canonical hash.
	 * @return list<array<string, string>> Matching entries, newest first.
	 */
	public function entries_matching( array $identities ): array {
		if ( array() === $identities ) {
			return array();
		}

		$conditions = array();
		$values     = array();
		foreach ( $identities as [ $match_type, $canonical_hash ] ) {
			$conditions[] = '(match_type = %s AND canonical_hash = %s)';
			$values[]     = $match_type;
			$values[]     = $canonical_hash;
		}
		// Each condition uses the unique (match_type, canonical_hash) key.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The table name uses only the WordPress table prefix; the conditions hold only placeholders.
		$query   = $this->database->prepare( "SELECT id, match_type, value, reason, is_active, created_at FROM {$this->table_name} WHERE " . implode( ' OR ', $conditions ) . ' ORDER BY created_at DESC, id DESC', $values );
		$entries = $this->database->get_results( $query, ARRAY_A );

		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * Finds every active Blacklist entry matching a Buyer email.
	 *
	 * @param string $email Buyer email address.
	 * @return list<int> Matching entry identifiers.
	 */
	public function matching_active_email_entry_ids( string $email ): array {
		try {
			$entry = EmailEntry::from_email( $email );
		} catch ( \InvalidArgumentException $exception ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		$query = $this->database->prepare(
			"SELECT id FROM {$this->table_name} WHERE match_type = %s AND canonical_hash = %s AND is_active = %d",
			'email',
			$entry->canonical_hash(),
			1
		);

		return $this->active_entry_ids( $query, 'email' );
	}

	/**
	 * Finds every active entry matching a complete address.
	 *
	 * @param AddressEntry $entry Address identity.
	 * @return list<int> Matching entry identifiers.
	 */
	public function matching_active_address_entry_ids( AddressEntry $entry ): array {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		$query = $this->database->prepare(
			"SELECT id FROM {$this->table_name} WHERE match_type = %s AND canonical_hash = %s AND is_active = %d",
			$entry->match_type(),
			$entry->canonical_hash(),
			1
		);

		return $this->active_entry_ids( $query, $entry->match_type() );
	}

	/**
	 * Runs an active-entry lookup for checkout enforcement.
	 *
	 * A failed lookup counts as no match, so checkout proceeds (ADR 0004).
	 * The failure goes to the WooCommerce log so an operator can find it.
	 *
	 * @param string $query      Prepared SELECT of matching entry IDs.
	 * @param string $match_type Match type being checked.
	 * @return int[] Matching active entry IDs.
	 */
	private function active_entry_ids( string $query, string $match_type ): array {
		$entry_ids = $this->database->get_col( $query );
		if ( '' !== $this->database->last_error ) {
			wc_get_logger()->error(
				sprintf( 'Blacklist entry lookup failed for Match type %1$s, so checkout was not checked against it: %2$s', $match_type, $this->database->last_error ),
				array( 'source' => 'wp-buyer-blacklist' )
			);

			return array();
		}

		return array_map( 'intval', is_array( $entry_ids ) ? $entry_ids : array() );
	}

	/**
	 * Finds which of the given identities already exist in the blacklist table.
	 *
	 * Runs chunked queries over the unique (match_type, canonical_hash) key so
	 * CSV validation does not execute one query per row.
	 *
	 * @param list<array{0: string, 1: string}> $identities Pairs of Match type and canonical hash.
	 * @return array<string, true> Existing keys formatted as "{$match_type}:{$canonical_hash}".
	 */
	public function existing_identity_keys( array $identities ): array {
		if ( array() === $identities ) {
			return array();
		}

		$existing = array();
		foreach ( array_chunk( $identities, self::IDENTITY_LOOKUP_BATCH_SIZE ) as $batch ) {
			$conditions = array();
			$values     = array();
			foreach ( $batch as [ $match_type, $canonical_hash ] ) {
				$conditions[] = '(match_type = %s AND canonical_hash = %s)';
				$values[]     = $match_type;
				$values[]     = $canonical_hash;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name uses only the WordPress prefix; conditions hold only placeholders.
			$query = $this->database->prepare( "SELECT match_type, canonical_hash FROM {$this->table_name} WHERE " . implode( ' OR ', $conditions ), $values );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared above.
			$rows = $this->database->get_results( $query, ARRAY_A );
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				$existing[ $row['match_type'] . ':' . $row['canonical_hash'] ] = true;
			}
		}

		return $existing;
	}

	/**
	 * Gets Blacklist entries in reverse creation order.
	 *
	 * @param int $limit  Maximum number of rows to return.
	 * @param int $offset Number of rows to skip.
	 * @return list<array<string, string>>
	 */
	public function all( int $limit = self::DEFAULT_LIST_LIMIT, int $offset = 0 ): array {
		$limit  = max( 1, min( self::MAX_LIST_LIMIT, $limit ) );
		$offset = max( 0, $offset );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		$results = $this->database->get_results(
			$this->database->prepare(
				"SELECT id, match_type, value, reason, is_active, created_at FROM {$this->table_name} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				$limit,
				$offset
			),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Gets the entry and Blocked attempt totals for the admin summary.
	 *
	 * @return array{total_entries: int, active_entries: int, inactive_entries: int, blocked_attempts: int}
	 */
	public function summary(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use only the WordPress table prefix.
		$entries = $this->database->get_row( "SELECT COUNT(*) AS total_entries, SUM(is_active = 1) AS active_entries, SUM(is_active = 0) AS inactive_entries FROM {$this->table_name}", ARRAY_A );

		return array(
			'total_entries'    => (int) ( $entries['total_entries'] ?? 0 ),
			'active_entries'   => (int) ( $entries['active_entries'] ?? 0 ),
			'inactive_entries' => (int) ( $entries['inactive_entries'] ?? 0 ),
			'blocked_attempts' => $this->blocked_attempts->count(),
		);
	}
}
