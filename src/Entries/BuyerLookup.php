<?php
/**
 * Current registered Buyer for a Blacklist entry.
 *
 * @package WP_Buyer_Blacklist
 */

namespace WP_Buyer_Blacklist\Entries;

use InvalidArgumentException;

/**
 * Finds the one registered Buyer a Blacklist entry identifies and reads their current details.
 */
final class BuyerLookup {

	/**
	 * WooCommerce customer address prefix for each address Match type.
	 */
	private const ADDRESS_PREFIXES = array(
		'billing_address'  => 'billing',
		'shipping_address' => 'shipping',
	);

	/**
	 * Finds the registered Buyer an entry identifies.
	 *
	 * @param array<string, mixed> $entry Entry with match_type and its canonical value.
	 * @return \WP_User|false The Buyer, or false when none or several match.
	 */
	public function find( array $entry ): \WP_User|false {
		return match ( $entry['match_type'] ) {
			'customer_id'                         => get_userdata( absint( $entry['value'] ) ),
			'email'                               => get_user_by( 'email', $entry['value'] ),
			'billing_address', 'shipping_address' => $this->only_customer_with_address( $entry['match_type'], (array) $entry['value'] ),
			default                               => false,
		};
	}

	/**
	 * Reads a registered Buyer's current name, email and addresses.
	 *
	 * @param \WP_User $user Registered Buyer.
	 * @return array<string, mixed> Buyer details.
	 */
	public function details( \WP_User $user ): array {
		$customer = new \WC_Customer( $user->ID );
		return array(
			'id'               => $user->ID,
			'name'             => trim( $user->first_name . ' ' . $user->last_name ),
			'email'            => $user->user_email,
			'billing_address'  => $this->address( $customer, 'billing_address' ),
			'shipping_address' => $this->address( $customer, 'shipping_address' ),
		);
	}

	/**
	 * Most Customers sharing one postcode that the lookup checks. Past this, the
	 * address cannot be tied to one Buyer cheaply, so the lookup gives up.
	 */
	private const MAX_POSTCODE_CANDIDATES = 100;

	/**
	 * Finds the one Customer whose current address of the entry's type matches it.
	 *
	 * @param string                $match_type      Address Match type.
	 * @param array<string, string> $canonical_value Entry address, already canonical.
	 * @return \WP_User|false The Customer, or false when none, several or too many to check match.
	 */
	private function only_customer_with_address( string $match_type, array $canonical_value ): \WP_User|false {
		$postcode = $canonical_value['postcode'] ?? '';
		if ( '' === $postcode ) {
			return false;
		}

		// The postcode narrows the candidates. The stored meta may have other
		// spacing than the canonical value, so match any run of whitespace.
		// The database collation ignores case. Every field is compared
		// canonically below.
		$pattern       = '^[[:space:]]*' . implode( '[[:space:]]+', array_map( static fn( string $part ): string => preg_quote( $part, '' ), explode( ' ', $postcode ) ) ) . '[[:space:]]*$';
		$candidate_ids = get_users(
			array(
				'fields'       => 'ID',
				'number'       => self::MAX_POSTCODE_CANDIDATES + 1,
				'meta_key'     => self::ADDRESS_PREFIXES[ $match_type ] . '_postcode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only runs when an operator opens one address entry, and is capped.
				'meta_value'   => $pattern, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Only runs when an operator opens one address entry, and is capped.
				'meta_compare' => 'REGEXP',
			)
		);
		if ( count( $candidate_ids ) > self::MAX_POSTCODE_CANDIDATES ) {
			return false;
		}

		$countries = WC()->countries->get_countries();
		$matches   = array();
		// Load every candidate's meta in one query instead of one per Customer.
		update_meta_cache( 'user', array_map( 'intval', $candidate_ids ) );
		foreach ( $candidate_ids as $candidate_id ) {
			try {
				$address = AddressEntry::from_fields( $match_type, $this->meta_address( (int) $candidate_id, $match_type ), $countries );
			} catch ( InvalidArgumentException $exception ) {
				continue;
			}
			if ( $address->canonical_value() === $canonical_value ) {
				$matches[] = (int) $candidate_id;
			}
		}

		return 1 === count( $matches ) ? get_userdata( $matches[0] ) : false;
	}

	/**
	 * Reads a user's stored address for an address Match type from user meta.
	 *
	 * WooCommerce keeps Customer addresses in user meta under these keys, and
	 * the meta is already cached, so this skips building a WC_Customer.
	 *
	 * @param int    $user_id    WordPress user ID.
	 * @param string $match_type Address Match type.
	 * @return array<string, string> Address fields.
	 */
	private function meta_address( int $user_id, string $match_type ): array {
		$prefix = self::ADDRESS_PREFIXES[ $match_type ];
		$read   = static fn( string $key ): string => (string) get_user_meta( $user_id, "{$prefix}_{$key}", true );

		return array(
			'address_line_1' => $read( 'address_1' ),
			'address_line_2' => $read( 'address_2' ),
			'city'           => $read( 'city' ),
			'state'          => $read( 'state' ),
			'postcode'       => $read( 'postcode' ),
			'country'        => $read( 'country' ),
		);
	}

	/**
	 * Reads a customer's current address for an address Match type.
	 *
	 * @param \WC_Customer $customer   Customer.
	 * @param string       $match_type Address Match type.
	 * @return array<string, string> Address fields.
	 */
	private function address( \WC_Customer $customer, string $match_type ): array {
		$prefix = self::ADDRESS_PREFIXES[ $match_type ];
		return array(
			'address_line_1' => $customer->{"get_{$prefix}_address_1"}(),
			'address_line_2' => $customer->{"get_{$prefix}_address_2"}(),
			'city'           => $customer->{"get_{$prefix}_city"}(),
			'state'          => $customer->{"get_{$prefix}_state"}(),
			'postcode'       => $customer->{"get_{$prefix}_postcode"}(),
			'country'        => $customer->{"get_{$prefix}_country"}(),
		);
	}
}
