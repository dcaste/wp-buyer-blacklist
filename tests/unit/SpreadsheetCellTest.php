<?php
/**
 * Tests spreadsheet formula protection.
 *
 * @package WP_Buyer_Blacklist
 */

use PHPUnit\Framework\TestCase;
use WP_Buyer_Blacklist\ImportExport\SpreadsheetCell;

/**
 * Covers escaping CSV cells for spreadsheets and reversing it.
 */
class SpreadsheetCellTest extends TestCase {

	/**
	 * Prefixes every formula trigger and reverses it.
	 *
	 * @dataProvider formula_values
	 *
	 * @param string $value Value that starts a formula.
	 * @return void
	 */
	public function test_escapes_formula_values_and_reverses_them( string $value ): void {
		$escaped = SpreadsheetCell::escape( $value );

		$this->assertSame( "'" . $value, $escaped );
		$this->assertSame( $value, SpreadsheetCell::unescape( $escaped ) );
	}

	/**
	 * Provides values a spreadsheet would run as formulas.
	 *
	 * @return array<string, array{string}>
	 */
	public function formula_values(): array {
		return array(
			'equals'          => array( '=SUM(A1:A2)' ),
			'plus'            => array( '+1' ),
			'minus'           => array( '-1' ),
			'at'              => array( '@SUM(A1)' ),
			'tab'             => array( "\t=1" ),
			'carriage return' => array( "\r=1" ),
		);
	}

	/**
	 * Leaves ordinary values alone in both directions.
	 *
	 * @dataProvider plain_values
	 *
	 * @param string $value Ordinary value.
	 * @return void
	 */
	public function test_leaves_plain_values_unchanged( string $value ): void {
		$this->assertSame( $value, SpreadsheetCell::escape( $value ) );
		$this->assertSame( $value, SpreadsheetCell::unescape( $value ) );
	}

	/**
	 * Provides values that need no escaping.
	 *
	 * @return array<string, array{string}>
	 */
	public function plain_values(): array {
		return array(
			'empty'                 => array( '' ),
			'text'                  => array( 'buyer@example.com' ),
			'inner formula char'    => array( 'a=b' ),
			'quote without formula' => array( "'quoted" ),
		);
	}
}
