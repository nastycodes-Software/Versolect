#!/usr/bin/env bash
# Runs Plugin Check, the test of WordPress.org, on the ZIP that bin/build.sh made.
#
# Usage: VERSOLECT_WP_PATH=<path to WordPress> bin/test-package.sh [--help]
#
# Leaves out the check for updaters: new versions come from GitHub (app/Infrastructure/WordPress/Updater.php),
# which WordPress.org does not allow in its directory.
#
# Ends with 1 if there is an error or a warning. Installs Plugin Check if it is
# missing. Use a site for tests; that is why its path has no default.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

case "${1:-}" in
    -h | --help) usage; exit ;;
    '') ;;
    *) die "Unknown option: $1" 'See bin/test-package.sh --help' ;;
esac
[[ -n "${VERSOLECT_WP_PATH:-}" ]] || die 'VERSOLECT_WP_PATH is missing.' 'Set it to the WordPress folder of a site for tests.'

version="$(sed -n 's/^ \* Version: *//p' "$ROOT/plugin/plugin.php")"
zip="$ROOT/build/versolect-$version.zip"
[[ -f "$zip" ]] || die "There is no build/versolect-$version.zip." 'Run bin/build.sh first.'

wp() { "$ROOT/bin/local-wp.sh" "$@"; }
unpack() { php -r '$zip = new ZipArchive(); exit($zip->open($argv[1]) === true && $zip->extractTo($argv[2]) ? 0 : 1);' "$zip" "$LOGS"; }
prepare() { wp plugin is-active plugin-check || wp plugin install plugin-check --activate; }
examine() {
    local found
    found="$(wp plugin check "$LOGS/versolect" --exclude-checks=plugin_updater --format=csv --fields=line,type,code,message 2> "$LOGS/errors")" \
        || { cat "$LOGS/errors"; return 1; }
    # Only this line says that the check has come to its end.
    [[ "$found" != *'Checks complete. No errors found.'* ]] || return 0
    printf '%s\n' "${found:-Plugin Check has answered nothing.}"
    return 1
}

heading "Checking build/versolect-$version.zip"
step 'Unpack' unpack
step 'Plugin Check is there' prepare
step 'No errors, no warnings' examine
finish 'Done'
