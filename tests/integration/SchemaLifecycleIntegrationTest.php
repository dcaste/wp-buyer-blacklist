<?php
/**
 * Tests schema install locking and plugin lifecycle hooks.
 *
 * @package WP_Buyer_Blacklist
 */

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptRetention;
use WP_Buyer_Blacklist\Storage\Schema;

/**
 * Covers the schema install lock and network-wide activation/deactivation parameters.
 */
class SchemaLifecycleIntegrationTest extends WP_UnitTestCase {

	/**
	 * Skips dbDelta when another request already holds a live install lock.
	 *
	 * @return void
	 */
	public function test_skips_install_when_live_lock_is_held(): void {
		global $wpdb;

		update_option( 'wp_buyer_blacklist_database_version', '1' );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => Schema::INSTALL_LOCK_OPTION,
				'option_value' => (string) ( time() + 60 ),
				'autoload'     => 'no',
			),
			array( '%s', '%s', '%s' )
		);

		( new Schema( $wpdb ) )->install();

		$this->assertSame( '1', get_option( 'wp_buyer_blacklist_database_version' ) );
	}

	/**
	 * Reclaims an expired install lock, runs the upgrade, and removes the lock afterward.
	 *
	 * @return void
	 */
	public function test_reclaims_expired_lock_and_completes_install(): void {
		global $wpdb;

		update_option( 'wp_buyer_blacklist_database_version', '1' );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => Schema::INSTALL_LOCK_OPTION,
				'option_value' => (string) ( time() - 10 ),
				'autoload'     => 'no',
			),
			array( '%s', '%s', '%s' )
		);

		( new Schema( $wpdb ) )->install();

		$this->assertNotSame( '1', get_option( 'wp_buyer_blacklist_database_version' ) );
		$remaining = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
				Schema::INSTALL_LOCK_OPTION
			)
		);
		$this->assertNull( $remaining );
	}

	/**
	 * Removes the install lock after a normal schema upgrade.
	 *
	 * @return void
	 */
	public function test_releases_lock_after_install(): void {
		global $wpdb;

		delete_option( 'wp_buyer_blacklist_database_version' );

		( new Schema( $wpdb ) )->install();

		$remaining = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
				Schema::INSTALL_LOCK_OPTION
			)
		);
		$this->assertNull( $remaining );
	}

	/**
	 * Accepts the network-wide flag on activation and deactivation.
	 *
	 * @return void
	 */
	public function test_activation_and_deactivation_accept_network_wide_flag(): void {
		wp_buyer_blacklist_deactivate( true );
		$this->assertFalse( wp_next_scheduled( BlockedAttemptRetention::HOOK ) );

		wp_buyer_blacklist_activate( true );
		$this->assertNotFalse( wp_next_scheduled( BlockedAttemptRetention::HOOK ) );

		wp_buyer_blacklist_deactivate( true );
		$this->assertFalse( wp_next_scheduled( BlockedAttemptRetention::HOOK ) );
	}
}
