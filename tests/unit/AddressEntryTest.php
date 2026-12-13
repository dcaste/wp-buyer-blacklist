<?php
/**
 * Tests address Blacklist entry identities.
 *
 * @package WP_Buyer_Blacklist
 */

use PHPUnit\Framework\TestCase;
use WP_Buyer_Blacklist\Entries\AddressEntry;

/**
 * Covers address validation and canonicalization.
 */
class AddressEntryTest extends TestCase {

	/**
	 * Canonicalizes complete address fields without inferring equivalence.
	 *
	 * @return void
	 */
	public function test_canonicalizes_complete_address_fields(): void {
		$entry = AddressEntry::from_fields(
			'billing_address',
			array(
				'address_line_1' => '  1   Test Street ',
				'address_line_2' => ' Apt  2 ',
				'city'           => ' Testville ',
				'state'          => ' ca ',
				'postcode'       => ' 90210 ',
				'country'        => 'us',
			),
			array( 'US' => 'United States' )
		);

		$this->assertSame(
			array(
				'address_line_1' => '1 test street',
				'address_line_2' => 'apt 2',
				'city'           => 'testville',
				'state'          => 'ca',
				'postcode'       => '90210',
				'country'        => 'US',
			),
			$entry->canonical_value()
		);
	}

	/**
	 * Rejects incomplete addresses and unrecognized countries.
	 *
	 * @return void
	 */
	public function test_rejects_incomplete_addresses_and_unrecognized_countries(): void {
		$this->expectException( InvalidArgumentException::class );

		AddressEntry::from_fields(
			'shipping_address',
			array(
				'address_line_1' => '1 Test Street',
				'city'           => 'Testville',
				'state'          => 'CA',
				'postcode'       => '',
				'country'        => 'ZZ',
			),
			array( 'US' => 'United States' )
		);
	}

	/**
	 * Lowercases non-ASCII letters so their case cannot bypass a match.
	 *
	 * @return void
	 */
	public function test_ignores_the_case_of_non_ascii_letters(): void {
		$countries = array( 'DE' => 'Germany' );
		$upper     = AddressEntry::from_fields( 'billing_address', $this->german_address( 'STRAẞE 1', 'MÜNCHEN' ), $countries );
		$lower     = AddressEntry::from_fields( 'billing_address', $this->german_address( 'straße 1', 'münchen' ), $countries );

		$this->assertSame( 'münchen', $upper->canonical_value()['city'] );
		$this->assertSame( $lower->canonical_hash(), $upper->canonical_hash() );
	}

	/**
	 * Accepts an address without a state, as in countries that have none.
	 *
	 * @return void
	 */
	public function test_accepts_an_address_without_a_state(): void {
		$entry = AddressEntry::from_fields( 'shipping_address', $this->german_address( 'Marienplatz 1', 'München' ), array( 'DE' => 'Germany' ) );

		$this->assertSame( '', $entry->canonical_value()['state'] );
	}

	/**
	 * Still rejects an address with an empty required field.
	 *
	 * @dataProvider required_fields
	 *
	 * @param string $field Required field left empty.
	 * @return void
	 */
	public function test_rejects_an_address_missing_a_required_field( string $field ): void {
		$fields           = $this->german_address( 'Marienplatz 1', 'München' );
		$fields[ $field ] = ' ';

		$this->expectException( InvalidArgumentException::class );

		AddressEntry::from_fields( 'billing_address', $fields, array( 'DE' => 'Germany' ) );
	}

	/**
	 * Provides the required address fields.
	 *
	 * @return array<string, array{string}>
	 */
	public function required_fields(): array {
		return array(
			'address line 1' => array( 'address_line_1' ),
			'city'           => array( 'city' ),
			'postcode'       => array( 'postcode' ),
			'country'        => array( 'country' ),
		);
	}

	/**
	 * Builds a German address, which has no state.
	 *
	 * @param string $street Address line 1.
	 * @param string $city   City.
	 * @return array<string, string> Address fields.
	 */
	private function german_address( string $street, string $city ): array {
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
