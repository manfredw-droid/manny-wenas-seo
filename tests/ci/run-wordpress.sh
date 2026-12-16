#!/usr/bin/env bash
# Runs the WordPress integration tests against a throwaway WordPress.
#
# Usage: tests/ci/run-wordpress.sh /path/to/wordpress
#
# Expects an empty database (MWSEO_DB_* variables, see wp-config.php) and the plugin
# reachable at wp-content/plugins/manny-wenas-seo. Every group gets its own table
# prefix, because each test only runs on the disposable prefix it asks for.
# NEVER point this at a real site.
set -uo pipefail

WP="$(cd "$1" && pwd)"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export MWSEO_DEBUG_LOG="${MWSEO_DEBUG_LOG:-$WP/debug-ci.log}"
cp "$ROOT/tests/ci/wp-config.php" "$WP/wp-config.php"
: > "$MWSEO_DEBUG_LOG"

failed=()
passed=0

run() {
	local name="$1"; shift
	echo "::group::$name"
	if "$@"; then
		passed=$((passed + 1))
		echo "::endgroup::"
	else
		echo "::endgroup::"
		echo "::error::$name failed"
		failed+=("$name")
	fi
}

site() {
	export MWSEO_PREFIX="$1"
	run "install $1" php "$ROOT/tests/ci/install.php" "$WP"
}

# A test passes only when it exits 0, prints something, reports no failure and
# reports at least one passed check: WordPress can exit 0 without running the test
# at all (for example when the site is not installed).
check() {
	local out code
	out="$(mktemp)"
	"$@" > "$out" 2>&1
	code=$?
	cat "$out"
	if [ "$code" -ne 0 ]; then
		echo "exit code $code"
	elif [ ! -s "$out" ]; then
		echo "no output: the test did not run"; code=1
	elif grep -qE '^(FAIL|not ok)|\b[1-9][0-9]* (failed|failures)|Fatal error' "$out"; then
		echo "failure reported in the output"; code=1
	elif ! grep -qiE '\bpass|passed|checks|\bok\b' "$out"; then
		echo "no passed checks reported"; code=1
	fi
	rm -f "$out"
	return "$code"
}

# t <test file> [extra args]: the test receives wp-load.php.
t() {
	local file="$1"; shift
	run "$file $*" check php "$ROOT/tests/$file" "$WP/wp-load.php" "$@"
}

# td <test file> [extra args]: the test receives the WordPress directory.
td() {
	local file="$1"; shift
	run "$file $*" check php "$ROOT/tests/$file" "$WP" "$@"
}

# The built-in PHP web server, for tests that fetch pages over HTTP. It inherits
# MWSEO_PREFIX, so start it after site() and stop it before the next site().
server_pid=""
start_server() {
	php -S 127.0.0.1:8080 -t "$WP" "$ROOT/tests/ci/router.php" > "$WP/server-ci.log" 2>&1 &
	server_pid=$!
	for _ in $(seq 1 50); do
		curl -s -o /dev/null http://127.0.0.1:8080/ && return 0
		sleep 0.2
	done
	echo "::error::the PHP web server did not start"
	return 1
}
stop_server() {
	[ -n "$server_pid" ] && kill "$server_pid" 2>/dev/null && wait "$server_pid" 2>/dev/null
	server_pid=""
}
trap stop_server EXIT

wp_version="$(php -r 'include $argv[1]; echo $wp_version;' "$WP/wp-includes/version.php")"
echo "WordPress $wp_version, $(php -r 'echo "PHP ", PHP_VERSION;')"

# Overview, Hive (cornerstone) and abilities: solstice_.
site solstice_
export MWSEO_DISPOSABLE_SITE=1
for mode in none rank yoast both; do t overview-sql-wordpress.php "$mode"; done
t overview-date-filter-wordpress.php
t cornerstone-sql-wordpress.php
t cornerstone-list-wordpress.php
t cornerstone-editor-wordpress.php
# This test shims the Abilities API, so it only applies before WordPress 6.9.
if php -r 'exit( version_compare( $argv[1], "6.9-alpha", "<" ) ? 0 : 1 );' "$wp_version"; then
	t abilities-low-scoring-threshold-wordpress.php
fi
unset MWSEO_DISPOSABLE_SITE

site solstice_scorefix_
t rest-score-snapshot-wordpress.php

site solstice_schema22_
t schema-repeated-build-wordpress.php

site solstice_dry_
td importer-dry-run-wordpress.php

# Editor and front end: equinox_.
site equinox_
t editor-custom-fields-wordpress.php
t native-editor-wordpress.php
t robots-location-wordpress.php
if start_server; then
	# The editor's snippet preview against the tags the site serves.
	t snippet-preview-wordpress.php
	# Needs the Twenty Twenty-Five theme, which ships with WordPress 6.7 and later.
	if [ -d "$WP/wp-content/themes/twentytwentyfive" ]; then
		t native-frontend-wordpress.php
	else
		echo "::notice::native-frontend-wordpress.php skipped: Twenty Twenty-Five is not installed (WordPress $wp_version)."
	fi
fi
stop_server

# PHP notices, warnings or deprecations raised from the plugin's own files.
if grep -n "plugins/manny-wenas-seo/" "$MWSEO_DEBUG_LOG"; then
	echo "::error::The debug log has entries from Manny Wenas SEO (above)."
	failed+=("debug log")
fi

echo
echo "$passed steps passed, ${#failed[@]} failed."
if [ "${#failed[@]}" -gt 0 ]; then
	printf ' - %s\n' "${failed[@]}"
	exit 1
fi
