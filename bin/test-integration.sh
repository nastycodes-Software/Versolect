#!/usr/bin/env bash
# Runs the integration tests inside of the LocalWP site.
#
# Usage: bin/test-integration.sh [arguments for PHPUnit]
#
#   bin/test-integration.sh
#   bin/test-integration.sh --filter MenuTest
#   VERSOLECT_PHP=8.2 bin/test-integration.sh
#
# Every test runs in a database transaction that is rolled back afterwards, so
# the content of the site does not change. The site must be running and have
# Versolect active; see bin/local-wp.sh for its location.
set -euo pipefail

if [[ "${1:-}" == -h || "${1:-}" == --help ]]; then
    awk 'NR > 1 { if (!/^#/) exit; sub(/^# ?/, ""); print }' "$0"
    exit
fi

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# WP-CLI rejects options it does not know.
VERSOLECT_PHPUNIT_ARGS="$(php -r 'echo json_encode(array_slice($argv, 1));' -- "$@")"
export VERSOLECT_PHPUNIT_ARGS
# Included instead of evaluated: older versions of PHP reject the declare() in it.
exec "$root/bin/local-wp.sh" eval-file --use-include "$root/plugin/tests/php/run-integration.php"
