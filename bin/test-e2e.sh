#!/usr/bin/env bash
# Runs the Playwright E2E checkout suite against real WordPress and WooCommerce.
#
# Needs only a reachable MySQL server and Chromium installed via
# `npx playwright install chromium`. Downloads WordPress core and WooCommerce
# into .cache/test-env/, provisions a fresh site, starts PHP's built-in server,
# runs Playwright, and cleans up the server on exit.
#
# Settings, all optional:
#   DB_NAME       E2E database, wiped on every run (default wordpress_e2e)
#   DB_USER       (default root)
#   DB_PASSWORD   (default root)
#   DB_HOST       host:port (default 127.0.0.1:3306)
#   E2E_PORT      port for PHP built-in server (default 8889)
#   WC_VERSION    WooCommerce version to download, or latest-stable (default 10.8.0)
#   WC_PLUGIN_DIR use this WooCommerce checkout instead of downloading one
set -euo pipefail

plugin_dir="$(cd "$(dirname "$0")/.." && pwd)"
cd "$plugin_dir"

db_name="${DB_NAME:-wordpress_e2e}"
db_user="${DB_USER:-root}"
db_password="${DB_PASSWORD:-root}"
db_host="${DB_HOST:-127.0.0.1:3306}"
e2e_port="${E2E_PORT:-8889}"
wc_version="${WC_VERSION:-10.8.0}"
cache_dir="$plugin_dir/.cache/test-env"
mkdir -p "$cache_dir"

if [ ! -f vendor/composer/installed.json ]; then
	echo "Run composer install first." >&2
	exit 1
fi

if [ ! -f build/index.js ]; then
	npm run build
fi

# WordPress core matching wp-phpunit in vendor/.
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
	if [ "$wc_version" = "latest-stable" ] || [ ! -f "$wc_dir/woocommerce.php" ]; then
		echo "Downloading WooCommerce $wc_version"
		rm -rf "$wc_dir" "$cache_dir/woocommerce"
		curl -sSfL "https://downloads.wordpress.org/plugin/woocommerce.$wc_version.zip" -o "$cache_dir/woocommerce.zip"
		php -r '$z = new ZipArchive(); if ( true !== $z->open( $argv[1] ) || ! $z->extractTo( $argv[2] ) ) { exit( 1 ); }' "$cache_dir/woocommerce.zip" "$cache_dir"
		rm "$cache_dir/woocommerce.zip"
		mv "$cache_dir/woocommerce" "$wc_dir"
	fi
	WC_PLUGIN_DIR="$wc_dir"
fi

# Fresh E2E WordPress site directory.
site_dir="$cache_dir/e2e-site"
rm -rf "$site_dir"
cp -R "$wp_core_dir" "$site_dir"
ln -s "$WC_PLUGIN_DIR" "$site_dir/wp-content/plugins/woocommerce"
ln -s "$plugin_dir" "$site_dir/wp-content/plugins/wp-buyer-blacklist"
mkdir -p "$site_dir/wp-content/mu-plugins"
cat > "$site_dir/wp-content/mu-plugins/e2e-disable-mail.php" <<'PHP'
<?php
add_filter( 'pre_wp_mail', '__return_true' );
PHP

# Fresh database on every run.
php -r '
	[ $host, $port ] = array_pad( explode( ":", $argv[1], 2 ), 2, "3306" );
	mysqli_report( MYSQLI_REPORT_OFF );
	$db = @new mysqli( $host, $argv[2], $argv[3], "", (int) $port );
	if ( $db->connect_errno ) {
		fwrite( STDERR, "Cannot connect to MySQL at {$argv[1]}: {$db->connect_error}\n" );
		exit( 1 );
	}
	$escaped = str_replace( "`", "``", $argv[4] );
	$db->query( "DROP DATABASE IF EXISTS `{$escaped}`" ) || exit( 1 );
	$db->query( "CREATE DATABASE `{$escaped}`" ) || exit( 1 );
' "$db_host" "$db_user" "$db_password" "$db_name"

base_url="http://127.0.0.1:${e2e_port}"

cat > "$site_dir/wp-config.php" <<PHP
<?php
define( 'DB_NAME', '$db_name' );
define( 'DB_USER', '$db_user' );
define( 'DB_PASSWORD', '$db_password' );
define( 'DB_HOST', '$db_host' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'wp_';
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HOME', '$base_url' );
define( 'WP_SITEURL', '$base_url' );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHP

# Install WordPress core tables first in a clean WP_INSTALLING process.
php -r '
	$_SERVER["HTTP_HOST"] = "127.0.0.1:" . $argv[2];
	$_SERVER["SERVER_NAME"] = "127.0.0.1";
	$_SERVER["SERVER_PORT"] = $argv[2];
	$_SERVER["REQUEST_URI"] = "/";
	define( "WP_INSTALLING", true );
	require_once $argv[1] . "/wp-load.php";
	require_once ABSPATH . "wp-admin/includes/upgrade.php";
	wp_install( "WP Buyer Blacklist E2E", "admin", "admin@example.test", true, "", "password" );
' "$site_dir" "$e2e_port"

# Provision WooCommerce, pages, product, and blacklist entry in a normal WP boot.
fixture_json="$(WP_E2E_SITE_DIR="$site_dir" WP_E2E_BASE_URL="$base_url" php "$plugin_dir/tests/e2e/setup-site.php" | tail -n 1)"

# Start PHP built-in server for the duration of the Playwright run.
php -S "127.0.0.1:${e2e_port}" -t "$site_dir" "$plugin_dir/tests/e2e/router.php" >/tmp/wpbb-e2e-server.log 2>&1 &
server_pid=$!
cleanup() {
	status=$?
	kill "$server_pid" 2>/dev/null || true
	if [ "$status" -ne 0 ] && [ -f "$site_dir/wp-content/debug.log" ]; then
		echo "--- wp-content/debug.log ---" >&2
		tail -n 60 "$site_dir/wp-content/debug.log" >&2
	fi
}
trap cleanup EXIT

for _ in $(seq 1 30); do
	if curl -sf "${base_url}/" >/dev/null 2>&1; then
		break
	fi
	sleep 0.5
done

export E2E_BASE_URL="$base_url"
export E2E_SITE_DIR="$site_dir"
export E2E_FIXTURE="$fixture_json"

npx playwright test "$@"
