<?php
/**
 * Router for PHP's built-in web server during E2E checkout tests.
 *
 * Serves existing static files directly and forwards WordPress pretty
 * permalinks (including REST and Store API routes) to index.php.
 *
 * @package WP_Buyer_Blacklist
 */

$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Runs before WordPress loads; used only to check static file existence.
$request_path = (string) parse_url( $request_uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Runs before WordPress loads.
$root         = isset( $_SERVER['DOCUMENT_ROOT'] ) ? (string) $_SERVER['DOCUMENT_ROOT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Server document root set by php -S.
$file         = $root . $request_path;

if ( '/' !== $request_path && '' !== $root && is_file( $file ) ) {
	return false;
}

$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';

require $root . '/index.php';
