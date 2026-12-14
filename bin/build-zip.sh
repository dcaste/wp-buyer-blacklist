#!/usr/bin/env bash
# Builds dist/wp-buyer-blacklist-<version>.zip from the working tree.
# The ZIP holds the plugin files only: no sources, tests, docs or vendor/.
set -euo pipefail

cd "$(dirname "$0")/.."

slug="wp-buyer-blacklist"
version="$(sed -n 's/^ \* Version: *//p' "${slug}.php")"
if [ -z "$version" ]; then
	echo "Could not read the version from ${slug}.php" >&2
	exit 1
fi

# Make sure frontend sources are clean, then build a fresh admin bundle for the ZIP.
if [ -n "$(git status --porcelain assets/admin 2>/dev/null)" ]; then
	echo "assets/admin/ has uncommitted changes. Commit them before building a release ZIP." >&2
	exit 1
fi

npm run build

if [ ! -f build/index.js ] || [ ! -f build/index.asset.php ] || [ ! -f build/customer-dialogs.js ] || [ ! -f build/customer-dialogs.asset.php ]; then
	echo "build/ output is missing after npm run build." >&2
	exit 1
fi

rm -rf dist
mkdir -p "dist/${slug}"
rsync -a --exclude-from=.distignore ./ "dist/${slug}/"
(cd dist && zip -qr "${slug}-${version}.zip" "${slug}")

echo "Built dist/${slug}-${version}.zip"
