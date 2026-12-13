#!/usr/bin/env bash
# Runs the integration suite against real WordPress and WooCommerce.
#
# Needs only a reachable MySQL server. The script downloads WordPress core
# (matching wp-phpunit in vendor/) and WooCommerce into .cache/test-env/,
# writes the test config, creates the test database if it is missing, then
# runs PHPUnit. Extra arguments go to PHPUnit, for example --filter.
#
# Settings, all optional:
#   DB_NAME       test database, wiped on every run (default wordpress_test)
#   DB_USER       (default root)
#   DB_PASSWORD   (default root)
#   DB_HOST       host:port (default 127.0.0.1:3306)
#   WC_VERSION    WooCommerce version to download, or latest-stable (default 10.8.0)
#   WC_PLUGIN_DIR use this WooCommerce checkout instead of downloading one
set -euo pipefail

plugin_dir="$(cd "$(dirname "$0")/.." && pwd)"
cd "$plugin_dir"

db_name="${DB_NAME:-wordpress_test}"
db_user="${DB_USER:-root}"
db_password="${DB_PASSWORD:-root}"
db_host="${DB_HOST:-127.0.0.1:3306}"
wc_version="${WC_VERSION:-10.8.0}"
cache_dir="$plugin_dir/.cache/test-env"
mkdir -p "$cache_dir"

if [ ! -f vendor/wp-phpunit/wp-phpunit/includes/bootstrap.php ]; then
	echo "Run composer install first." >&2
	exit 1
fi

# WordPress core, matching the test library version. wordpress.org names
# major releases without a trailing .0 (7.2, not 7.2.0).
wp_version="$(php -r '$p = json_decode( file_get_contents( "vendor/composer/installed.json" ), true ); foreach ( $p["packages"] ?? $p as $x ) { if ( "wp-phpunit/wp-phpunit" === $x["name"] ) { echo ltrim( $x["version"], "v" ); } }')"
wp_version="${wp_version%.0}"
wp_core_dir="$cache_dir/wordpress-$wp_version"
if [ ! -f "$wp_core_dir/wp-settings.php" ]; then
	echo "Downloading WordPress $wp_version"
	rm -rf "$wp_core_dir" "$cache_dir/wordpress"
	curl -sSfL "https://wordpress.org/wordpress-$wp_version.tar.gz" | tar -xz -C "$cache_dir"
	mv "$cache_dir/wordpress" "$wp_core_dir"
fi

# WooCommerce.
if [ -z "${WC_PLUGIN_DIR:-}" ]; then
	wc_dir="$cache_dir/woocommerce-$wc_version"
	# latest-stable changes over time, so fetch it again on every run.
	if [ "$wc_version" = "latest-stable" ] || [ ! -f "$wc_dir/woocommerce.php" ]; then
		echo "Downloading WooCommerce $wc_version"
		rm -rf "$wc_dir" "$cache_dir/woocommerce"
		curl -sSfL "https://downloads.wordpress.org/plugin/woocommerce.$wc_version.zip" -o "$cache_dir/woocommerce.zip"
		php -r '$z = new ZipArchive(); if ( true !== $z->open( $argv[1] ) || ! $z->extractTo( $argv[2] ) ) { exit( 1 ); }' "$cache_dir/woocommerce.zip" "$cache_dir"
		rm "$cache_dir/woocommerce.zip"
		mv "$cache_dir/woocommerce" "$wc_dir"
	fi
	export WC_PLUGIN_DIR="$wc_dir"
fi

# Test config read by wp-phpunit.
config="$cache_dir/wp-tests-config.php"
cat > "$config" <<PHP
<?php
define( 'ABSPATH', '$wp_core_dir/' );
define( 'DB_NAME', '$db_name' );
define( 'DB_USER', '$db_user' );
define( 'DB_PASSWORD', '$db_password' );
define( 'DB_HOST', '$db_host' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
PHP

# Test database. The WordPress test library empties it on every run.
php -r '
	[ $host, $port ] = array_pad( explode( ":", $argv[1], 2 ), 2, "3306" );
	mysqli_report( MYSQLI_REPORT_OFF );
	$db = @new mysqli( $host, $argv[2], $argv[3], "", (int) $port );
	if ( $db->connect_errno ) {
		fwrite( STDERR, "Cannot connect to MySQL at {$argv[1]}: {$db->connect_error}\n" );
		exit( 1 );
	}
	$db->query( "CREATE DATABASE IF NOT EXISTS `" . str_replace( "`", "``", $argv[4] ) . "`" ) || exit( 1 );
' "$db_host" "$db_user" "$db_password" "$db_name"

export WP_TESTS_DIR="$plugin_dir/vendor/wp-phpunit/wp-phpunit"
export WP_PHPUNIT__TESTS_CONFIG="$config"

echo "WordPress $wp_version, WooCommerce from $WC_PLUGIN_DIR"
exec php vendor/phpunit/phpunit/phpunit --configuration phpunit.integration.xml.dist "$@"
