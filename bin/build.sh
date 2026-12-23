#!/usr/bin/env bash
# Builds the plugin as an installable ZIP: build/versolect-<version>.zip
#
# Usage: bin/build.sh [--verbose] [--help]
#
#   --verbose   Show the output of npm, Vite and Composer.
#
# Needs PHP with the zip extension, Composer, and Node 20 or later. Set
# COMPOSER_BIN if Composer is not in the PATH, e.g. "php /path/to/composer.phar".
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

for argument in "$@"; do
    case "$argument" in
        --verbose) VERBOSE=1 ;;
        -h | --help) usage; exit ;;
        *) die "Unknown option: $argument" 'See bin/build.sh --help' ;;
    esac
done

need php 'Install PHP 8.1 or later.'
need npm 'Install Node 20 or later.'
php -r 'exit(class_exists("ZipArchive") ? 0 : 1);' || die 'PHP has no zip extension.' 'Install it, for example with "apt install php-zip".'
find_composer

ui="$ROOT/plugin/resources/react"
package="$LOGS/versolect"
version="$(sed -n 's/^ \* Version: *//p' "$ROOT/plugin/plugin.php")"
zip="$ROOT/build/versolect-$version.zip"

same_version() {
    grep -qF "return '$version';" "$ROOT/plugin/app/Core/Plugin.php" \
        && grep -qF "\"version\": \"$version\"" "$ui/package.json" \
        && grep -qxF "Stable tag: $version" "$ROOT/plugin/readme.txt" \
        || { echo "plugin.php says $version. Core/Plugin.php, package.json or readme.txt says something else."; return 1; }
}
copy_files() {
    mkdir "$package"
    tar cf - -C "$ROOT/plugin" app languages resources/assets plugin.php uninstall.php readme.txt composer.json composer.lock \
        | tar xf - -C "$package"
    cp "$ROOT/LICENSE" "$package/"
}
install_libraries() {
    "${COMPOSER[@]}" install --working-dir="$package" --no-dev --classmap-authoritative --no-interaction --no-progress
    # composer.json stays, to show what vendor/ is made of.
    rm "$package/composer.lock"
}

heading "Building Versolect $version"
step 'Same version everywhere' same_version
step 'Node packages' npm --prefix "$ui" ci --no-audit --no-fund
step 'Interface' npm --prefix "$ui" run build
step 'Plugin files' copy_files
step 'PHP autoloader' install_libraries
mkdir -p "$ROOT/build"
step 'ZIP archive' php "$ROOT/bin/create-zip.php" "$package" "$zip"

finish 'Done'
printf '  %-9s%s\n' \
    File "build/$(basename "$zip")" \
    Size "$(du -k --apparent-size "$zip" | cut -f1) KB, $(find "$package" -type f | wc -l) files" \
    SHA-256 "$(php -r 'echo hash_file("sha256", $argv[1]);' "$zip")"
echo
