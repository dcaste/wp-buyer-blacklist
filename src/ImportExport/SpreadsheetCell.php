<?php
/**
 * Spreadsheet formula protection for CSV cells.
 *
 * @package WP_Buyer_Blacklist
 */

namespace WP_Buyer_Blacklist\ImportExport;

/**
 * Stops spreadsheets from running a CSV value as a formula, and undoes that on import.
 *
 * Excel, Calc and Sheets treat a cell that starts with =, +, -, @, a tab or a
 * carriage return as a formula. Export prefixes such a value with a single
 * quote, which spreadsheets show as plain text. Import removes the quote again,
 * so an exported file imports back to the same values.
 */
final class SpreadsheetCell {

	/**
	 * Characters that make a spreadsheet read a cell as a formula.
	 */
	private const FORMULA_TRIGGERS = array( '=', '+', '-', '@', "\t", "\r" );

	/**
	 * Prefixes a value that would start a formula.
	 *
	 * @param string $value Cell value.
	 * @return string Value safe to open in a spreadsheet.
	 */
	public static function escape( string $value ): string {
		return self::starts_formula( $value ) ? "'" . $value : $value;
	}

	/**
	 * Removes the prefix that escape() added.
	 *
	 * A value that starts with a quote followed by a formula character loses
	 * the quote, whoever wrote it.
	 *
	 * @param string $value Cell value from a CSV file.
	 * @return string Original value.
	 */
	public static function unescape( string $value ): string {
		return str_starts_with( $value, "'" ) && self::starts_formula( substr( $value, 1 ) ) ? substr( $value, 1 ) : $value;
	}

	/**
	 * Checks whether a value starts with a formula trigger.
	 *
	 * @param string $value Cell value.
	 * @return bool
	 */
	private static function starts_formula( string $value ): bool {
		return '' !== $value && in_array( $value[0], self::FORMULA_TRIGGERS, true );
	}
}
