<?php
/**
 * Address Blacklist entry identity.
 *
 * @package WP_Buyer_Blacklist
 */

namespace WP_Buyer_Blacklist\Entries;

use InvalidArgumentException;

/**
 * Holds the canonical identity used by an address Blacklist entry.
 */
final class AddressEntry {

	/**
	 * Match type.
	 *
	 * @var string
	 */
	private string $match_type;

	/**
	 * Canonical address fields.
	 *
	 * @var array<string, string>
	 */
	private array $canonical_value;

	/**
	 * Creates an address entry from complete Buyer address fields.
	 *
	 * @param string                $match_type Address Match type.
	 * @param array<string, string> $fields     Address fields.
	 * @param array<string, string> $countries  WooCommerce country codes and names.
	 * @return self
	 * @throws InvalidArgumentException When the address is incomplete or invalid.
	 */
	public static function from_fields( string $match_type, array $fields, array $countries ): self {
		$entry = self::from_stored( $match_type, $fields );
		if ( ! array_key_exists( $entry->canonical_value['country'], $countries ) ) {
			throw new InvalidArgumentException( 'The country is not recognized by WooCommerce.' );
		}

		return $entry;
	}

	/**
	 * Rebuilds an address entry from fields already stored on an entry.
	 *
	 * The country was checked against WooCommerce when the entry was created,
	 * so it is not checked again. Use this to re-canonicalize stored entries.
	 *
	 * @param string                $match_type Address Match type.
	 * @param array<string, string> $fields     Address fields.
	 * @return self
	 * @throws InvalidArgumentException When the address is incomplete or invalid.
	 */
	public static function from_stored( string $match_type, array $fields ): self {
		if ( ! in_array( $match_type, array( 'billing_address', 'shipping_address' ), true ) ) {
			throw new InvalidArgumentException( 'The address Match type is invalid.' );
		}

		$canonical_value = array(
			'address_line_1' => self::canonicalize_field( $fields['address_line_1'] ?? '' ),
			'address_line_2' => self::canonicalize_field( $fields['address_line_2'] ?? '' ),
			'city'           => self::canonicalize_field( $fields['city'] ?? '' ),
			'state'          => self::canonicalize_field( $fields['state'] ?? '' ),
			'postcode'       => self::canonicalize_field( $fields['postcode'] ?? '' ),
			'country'        => strtoupper( self::canonicalize_field( $fields['country'] ?? '' ) ),
		);

		// State is optional because many countries, such as GB, FR and DE, have none.
		foreach ( array( 'address_line_1', 'city', 'postcode', 'country' ) as $required_field ) {
			if ( '' === $canonical_value[ $required_field ] ) {
				throw new InvalidArgumentException( 'The address is incomplete.' );
			}
		}

		$entry                  = new self();
		$entry->match_type      = $match_type;
		$entry->canonical_value = $canonical_value;

		return $entry;
	}

	/**
	 * Gets the Match type.
	 *
	 * @return string
	 */
	public function match_type(): string {
		return $this->match_type;
	}

	/**
	 * Gets canonical address fields.
	 *
	 * @return array<string, string>
	 */
	public function canonical_value(): array {
		return $this->canonical_value;
	}

	/**
	 * Gets the database-safe identity key.
	 *
	 * @return string
	 */
	public function canonical_hash(): string {
		return hash( 'sha256', wp_json_encode( $this->canonical_value ) );
	}

	/**
	 * Normalizes one structured address field.
	 *
	 * Lowercases with mbstring so that MÜNCHEN and münchen match. strtolower()
	 * only folds ASCII letters.
	 *
	 * @param string $value Field value.
	 * @return string
	 */
	private static function canonicalize_field( string $value ): string {
		$value = (string) preg_replace( '/\s+/', ' ', trim( $value ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}
}
