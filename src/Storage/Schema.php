<?php
/**
 * Plugin database tables.
 *
 * @package WP_Buyer_Blacklist
 */

namespace WP_Buyer_Blacklist\Storage;

use InvalidArgumentException;
use WP_Buyer_Blacklist\Enforcement\BlockedAttemptRetention;
use WP_Buyer_Blacklist\Entries\AddressEntry;

/**
 * Names, creates and removes the plugin tables.
 */
final class Schema {

	/**
	 * Current database schema version.
	 */
	private const DATABASE_VERSION = '6';

	/**
	 * Blacklist entries table, without the WordPress prefix.
	 */
	public const ENTRIES_TABLE = 'buyer_blacklist_entries';

	/**
	 * Audit events table, without the WordPress prefix.
	 */
	public const AUDIT_EVENTS_TABLE = 'buyer_blacklist_audit_events';

	/**
	 * Blocked attempts table, without the WordPress prefix.
	 */
	public const BLOCKED_ATTEMPTS_TABLE = 'buyer_blacklist_blocked_attempts';

	/**
	 * Import history table, without the WordPress prefix.
	 */
	public const IMPORTS_TABLE = 'buyer_blacklist_imports';

	/**
	 * Option name used to prevent concurrent schema upgrades.
	 */
	public const INSTALL_LOCK_OPTION = 'wp_buyer_blacklist_schema_install_lock';

	/**
	 * Seconds before an abandoned schema install lock is treated as stale.
	 */
	private const INSTALL_LOCK_TTL = 60;

	/**
	 * Every option the plugin stores, including names used by earlier versions.
	 */
	private const OPTIONS = array(
		'wp_buyer_blacklist_database_version',
		'wp_buyer_blacklist_buyer_message',
		'wp_buyer_blacklist_allow_woocommerce_managers',
		'wp_buyer_blacklist_delete_data_on_uninstall',
		'wp_buyer_blacklist_block_message',
		BlockedAttemptRetention::OPTION,
		self::INSTALL_LOCK_OPTION,
	);

	/**
	 * WordPress database connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $database;

	/**
	 * Creates the schema.
	 *
	 * @param \wpdb $database WordPress database connection.
	 */
	public function __construct( \wpdb $database ) {
		$this->database = $database;
	}

	/**
	 * Creates or upgrades the plugin tables.
	 *
	 * @return void
	 */
	public function install(): void {
		if ( self::DATABASE_VERSION === get_option( 'wp_buyer_blacklist_database_version' ) ) {
			return;
		}

		if ( ! $this->acquire_install_lock() ) {
			return;
		}

		try {
			if ( self::DATABASE_VERSION === get_option( 'wp_buyer_blacklist_database_version' ) ) {
				return;
			}

			$this->run_install();
		} finally {
			$this->release_install_lock();
		}
	}

	/**
	 * Runs a callback for each site in a multisite network, or once on a single site.
	 *
	 * @param callable(): void $callback Action to run in each site context.
	 * @return void
	 */
	public static function for_each_site( callable $callback ): void {
		if ( ! is_multisite() ) {
			$callback();
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				$callback();
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Acquires a per-site lock in the options table so concurrent requests do not run dbDelta together.
	 *
	 * @return bool True when this request owns the lock.
	 */
	private function acquire_install_lock(): bool {
		$now     = time();
		$expires = (string) ( $now + self::INSTALL_LOCK_TTL );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock row in wp_options to serialize dbDelta runs.
		$inserted = $this->database->query(
			$this->database->prepare(
				"INSERT IGNORE INTO {$this->database->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )",
				self::INSTALL_LOCK_OPTION,
				$expires
			)
		);
		if ( 1 === $inserted ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the lock expiry directly from wp_options without object cache staleness.
		$existing = $this->database->get_var(
			$this->database->prepare(
				"SELECT option_value FROM {$this->database->options} WHERE option_name = %s",
				self::INSTALL_LOCK_OPTION
			)
		);
		if ( null === $existing || (int) $existing >= $now ) {
			return false;
		}

		// Reclaim a lock left behind by a crashed request using compare-and-swap on the previous expiry.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic stale-lock takeover in wp_options.
		$reclaimed = $this->database->query(
			$this->database->prepare(
				"UPDATE {$this->database->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				$expires,
				self::INSTALL_LOCK_OPTION,
				(string) $existing
			)
		);

		return 1 === $reclaimed;
	}

	/**
	 * Releases the per-site schema install lock.
	 *
	 * @return void
	 */
	private function release_install_lock(): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the atomic lock row directly in wp_options.
		$this->database->delete(
			$this->database->options,
			array( 'option_name' => self::INSTALL_LOCK_OPTION ),
			array( '%s' )
		);
	}

	/**
	 * Executes the schema creation and upgrade steps while holding the install lock.
	 *
	 * @return void
	 */
	private function run_install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $this->database->get_charset_collate();
		$entries_table   = $this->database->prefix . self::ENTRIES_TABLE;
		$sql             = "CREATE TABLE {$entries_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			match_type varchar(32) NOT NULL,
			value text NOT NULL,
			canonical_value text NOT NULL,
			canonical_hash char(64) NOT NULL,
			reason text NOT NULL,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY match_value (match_type,canonical_hash)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		dbDelta( $sql );
		$audit_table    = $this->database->prefix . self::AUDIT_EVENTS_TABLE;
		$attempts_table = $this->database->prefix . self::BLOCKED_ATTEMPTS_TABLE;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use only the WordPress table prefix.
		dbDelta(
			"CREATE TABLE {$audit_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_id bigint(20) unsigned NULL,
			action varchar(32) NOT NULL,
			actor_id bigint(20) unsigned NULL,
			actor_name varchar(255) NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY entry_id (entry_id)
		) {$charset_collate};"
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		dbDelta(
			"CREATE TABLE {$attempts_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_id bigint(20) unsigned NOT NULL,
			identity_value text NOT NULL,
			outcome varchar(32) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY entry_id (entry_id),
			KEY created_at (created_at)
		) {$charset_collate};"
		);
		$imports_table = $this->database->prefix . self::IMPORTS_TABLE;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name uses only the WordPress table prefix.
		dbDelta(
			"CREATE TABLE {$imports_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			file_name varchar(255) NOT NULL,
			entries_found int unsigned NOT NULL,
			entries_created int unsigned NOT NULL,
			duplicates int unsigned NOT NULL,
			rejected int unsigned NOT NULL,
			outcome varchar(16) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) {$charset_collate};"
		);
		$this->recanonicalize_address_entries();
		update_option( 'wp_buyer_blacklist_database_version', self::DATABASE_VERSION );
	}

	/**
	 * Recomputes the Canonical value of stored address entries.
	 *
	 * Version 5 lowercases non-ASCII letters, so an entry stored as MÜNCHEN
	 * would no longer match a checkout until it is rewritten. An entry whose
	 * new value already belongs to another entry is left as it is: that other
	 * entry blocks the same Buyer.
	 *
	 * @return void
	 */
	private function recanonicalize_address_entries(): void {
		$table = $this->database->prefix . self::ENTRIES_TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-off upgrade over the plugin's own table, whose name uses only the WordPress prefix.
		$rows = $this->database->get_results( "SELECT id, match_type, canonical_value, canonical_hash FROM {$table} WHERE match_type IN ('billing_address', 'shipping_address')", ARRAY_A );

		foreach ( $rows as $row ) {
			$fields = json_decode( (string) $row['canonical_value'], true );
			if ( ! is_array( $fields ) ) {
				continue;
			}
			try {
				$entry = AddressEntry::from_stored( (string) $row['match_type'], $fields );
			} catch ( InvalidArgumentException $exception ) {
				continue;
			}
			$hash = $entry->canonical_hash();
			if ( $hash === $row['canonical_hash'] ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-off upgrade over the plugin's own table, whose name uses only the WordPress prefix.
			$taken = $this->database->get_var( $this->database->prepare( "SELECT id FROM {$table} WHERE match_type = %s AND canonical_hash = %s", $row['match_type'], $hash ) );
			if ( null !== $taken ) {
				continue;
			}
			$value = (string) wp_json_encode( $entry->canonical_value() );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off upgrade over the plugin's own table.
			$this->database->update(
				$table,
				array(
					'value'           => $value,
					'canonical_value' => $value,
					'canonical_hash'  => $hash,
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Removes all plugin data during an explicitly configured uninstall.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		$entries_table  = $this->database->prefix . self::ENTRIES_TABLE;
		$audit_table    = $this->database->prefix . self::AUDIT_EVENTS_TABLE;
		$attempts_table = $this->database->prefix . self::BLOCKED_ATTEMPTS_TABLE;
		$imports_table  = $this->database->prefix . self::IMPORTS_TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use only the WordPress table prefix.
		$this->database->query( "DROP TABLE IF EXISTS {$entries_table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use only the WordPress table prefix.
		$this->database->query( "DROP TABLE IF EXISTS {$audit_table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use only the WordPress table prefix.
		$this->database->query( "DROP TABLE IF EXISTS {$attempts_table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use only the WordPress table prefix.
		$this->database->query( "DROP TABLE IF EXISTS {$imports_table}" );
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		BlockedAttemptRetention::unschedule();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of unconfirmed import transients, which have no delete-by-prefix API.
		$this->database->query(
			$this->database->prepare(
				"DELETE FROM {$this->database->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$this->database->esc_like( '_transient_wp_buyer_blacklist_import_' ) . '%',
				$this->database->esc_like( '_transient_timeout_wp_buyer_blacklist_import_' ) . '%'
			)
		);
	}
}
