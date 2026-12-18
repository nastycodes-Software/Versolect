#!/usr/bin/env bash
# Runs all checks side by side and reports each of them.
#
# Usage: bin/check.sh [--site] [--php | --ui] [--help]
#
#   --php    Only PHP: syntax, code style, static analysis, unit tests.
#   --ui     Only the interface: types, component tests.
#   --site   Also the integration tests, which need the LocalWP site
#            (see bin/local-wp.sh). They do not change its content.
#
# Ends with 1 if a check has failed. Its output is then shown below the list.
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

php=1 ui=1 site=0
for argument in "$@"; do
    case "$argument" in
        --php) ui=0 ;;
        --ui) php=0 ;;
        --site) site=1 ;;
        -h | --help) usage; exit ;;
        *) die "Unknown option: $argument" 'See bin/check.sh --help' ;;
    esac
done
((php || ui)) || die '--php and --ui exclude each other.'

cd "$ROOT/plugin"
[[ -x vendor/bin/phpunit ]] || ((!php && !site)) || die 'The PHP packages are missing.' 'Run "composer install" in plugin/.'
[[ -d resources/react/node_modules ]] || ((!ui)) || die 'The Node packages are missing.' 'Run "npm install" in plugin/resources/react/.'

labels=()
# Every check stores its own exit code, so a crash cannot look like a success.
check() { # label command...
    local id="$LOGS/${#labels[@]}" start="${EPOCHREALTIME/,/.}"
    labels+=("$1")
    shift
    {
        "$@" > "$id.log" 2>&1
        echo "$?" > "$id.status"
        seconds_since "$start" > "$id.time"
    } &
}

syntax() {
    find app tests plugin.php uninstall.php -name '*.php' -print0 | xargs -0 -n8 -P8 php -l | { grep -v '^No syntax errors' || true; }
}
in_ui() { cd resources/react && NO_COLOR=1 "$@"; }

# The number of tests, or nothing for other checks.
summary() {
    sed 's/\x1b\[[0-9;]*m//g' "$1" | sed -nE \
        -e 's/^OK \((.*)\)$/\1/p' \
        -e 's/^Tests: ([0-9]+), Assertions: ([0-9]+).*/\1 tests, \2 assertions/p' \
        -e 's/^ +Tests +([0-9]+) passed.*/\1 tests/p' | tail -1
}

heading 'Checking Versolect'
if ((php)); then
    check 'PHP syntax' syntax
    check 'Code style' vendor/bin/phpcs -q
    check 'Static analysis' vendor/bin/phpstan analyse --memory-limit=1G --no-progress --error-format=raw
    check 'Unit tests' vendor/bin/phpunit --colors=never
fi
if ((site)); then
    check 'Integration tests' ../bin/test-integration.sh --colors=never
fi
if ((ui)); then
    check 'Types' in_ui npx tsc --noEmit
    check 'Component tests' in_ui npx vitest run
fi
wait

broken=()
for i in "${!labels[@]}"; do
    status="$(cat "$LOGS/$i.status" 2> /dev/null || echo '?')"

    if [[ "$status" == 0 ]]; then
        tests="$(summary "$LOGS/$i.log")"
        passed "${labels[$i]}" "$(cat "$LOGS/$i.time")${tests:+   $tests}"
    else
        failed "${labels[$i]}" "exit code $status"
        broken+=("$i")
    fi
done

for i in "${broken[@]}"; do
    printf '\n  %s%s%s\n\n' "$BOLD" "${labels[$i]}" "$RESET"
    # Warnings of WP-CLI itself hide what matters.
    grep -v 'phar://' "$LOGS/$i.log" | sed "s#$PWD/##g" | head -200 | indent
done

if ((${#broken[@]})); then
    finish "${#broken[@]} of ${#labels[@]} checks failed"
    exit 1
fi
finish 'All checks passed'
