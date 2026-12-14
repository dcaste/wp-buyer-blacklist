#!/usr/bin/env bash
# Fails when the places that state the plugin version disagree.
#
# Compares the Version header, the asset version fallback in AdminPage.php,
# the readme Stable tag, the newest readme changelog entry and the newest
# version heading in CHANGELOG.md. An "Unreleased" heading is skipped.
set -euo pipefail
cd "$(dirname "$0")/.."

header="$(sed -n 's/^ \* Version: *//p' wp-buyer-blacklist.php | head -n 1)"
fallback="$(sed -n "s/.*'version' *=> *'\([^']*\)'.*/\1/p" src/Admin/AdminPage.php | head -n 1)"
stable_tag="$(sed -n 's/^Stable tag: *//p' readme.txt | head -n 1)"
readme_changelog="$(sed -n '/^== Changelog ==/,$s/^= *\([0-9][^ =]*\) *=$/\1/p' readme.txt | head -n 1)"
changelog="$(sed -n 's/^## *\[\{0,1\}\([0-9][0-9A-Za-z.+-]*\)\]\{0,1\}.*/\1/p' CHANGELOG.md | head -n 1)"

status=0
for pair in \
	"AdminPage.php asset fallback:$fallback" \
	"readme.txt Stable tag:$stable_tag" \
	"readme.txt changelog:$readme_changelog" \
	"CHANGELOG.md:$changelog"; do
	name="${pair%%:*}"
	value="${pair#*:}"
	if [ "$value" != "$header" ]; then
		echo "Version mismatch: plugin header says '$header', $name says '$value'." >&2
		status=1
	fi
done

if [ "$status" -eq 0 ]; then
	echo "Version $header is consistent."
fi
exit "$status"
