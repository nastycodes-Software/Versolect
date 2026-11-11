#!/usr/bin/env bash
# WP-CLI for the LocalWP development site.
#
# Usage: bin/local-wp.sh <command> [arguments]
#
#   bin/local-wp.sh plugin list
#   bin/local-wp.sh versolect language list
#   bin/local-wp.sh db export backup.sql --default-character-set=utf8mb4
#
# The PHP of the system usually has no mysqli, so this uses the PHP, the MySQL
# client and the php.ini that LocalWP has for the site. The site must be running.
#
#   VERSOLECT_WP_PATH     Folder of WordPress
#                  (default: ~/Local Sites/plugin-development/app/public)
#   VERSOLECT_LOCAL_DIR   Folder with the data of LocalWP (default: ~/.config/Local)
#   VERSOLECT_WP_CLI      wp-cli.phar (default: the one of LocalWP)
#   VERSOLECT_PHP         Version of PHP, such as 8.5 (default: the newest installed)
set -euo pipefail

if [[ $# -eq 0 || "$1" == -h ]]; then
    awk 'NR > 1 { if (!/^#/) exit; sub(/^# ?/, ""); print }' "$0"
    exit
fi

wordpress="${VERSOLECT_WP_PATH:-$HOME/Local Sites/plugin-development/app/public}"
local_dir="${VERSOLECT_LOCAL_DIR:-$HOME/.config/Local}"
wp_cli="${VERSOLECT_WP_CLI:-/opt/Local/resources/extraResources/bin/wp-cli/wp-cli.phar}"
site="$(dirname "$(dirname "$wordpress")")"

die() { printf '✗ %s\n  %s\n' "$1" "$2" >&2; exit 1; }
newest() { find "$local_dir/lightning-services" -maxdepth 1 -name "$1" 2> /dev/null | sort -V | tail -1; }

[[ -f "$wp_cli" ]] || die "WP-CLI was not found: $wp_cli" 'Install LocalWP, or set VERSOLECT_WP_CLI.'
[[ -d "$wordpress" ]] || die "There is no WordPress in $wordpress" 'Set VERSOLECT_WP_PATH.'

# LocalWP writes a configuration for every site that runs.
run=''
for folder in "$local_dir"/run/*/; do
    if grep -rqsF "$site" "$folder/conf"; then
        run="${folder%/}"
        break
    fi
done
[[ -n "$run" && -S "$run/mysql/mysqld.sock" ]] || die "The site is not running: $site" 'Start it in LocalWP.'

php="$(newest "php-${VERSOLECT_PHP:-}*")/bin/linux"
mysql="$(newest 'mysql-*')/bin/linux"
socket="$run/mysql/mysqld.sock"
[[ -x "$php/bin/php" ]] || die "LocalWP has no PHP ${VERSOLECT_PHP:-}." 'Install it there, or set VERSOLECT_PHP.'

export LD_LIBRARY_PATH="$php/shared-libs:$php/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
export PATH="$mysql/bin:$PATH"
export MYSQL_UNIX_PORT="$socket"

# Some commands start WP-CLI once more, for example "rewrite structure". The
# second process gets the environment only, not the options below.
export WP_CLI_PHP="$php/bin/php"
export PHPRC="$run/conf/php/php.ini"

exec "$php/bin/php" -c "$run/conf/php/php.ini" -d memory_limit=512M \
    -d mysqli.default_socket="$socket" "$wp_cli" --path="$wordpress" "$@"
