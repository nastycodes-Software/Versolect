# Shared by the scripts in bin/: one look for all of their output, and where
# to find the tools. This file is sourced, not run.
#
#   NO_COLOR=1   No colors. They are also off when the output is not a terminal.
#   VERBOSE=1    Show the output of every tool, not only when it fails.

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOGS="$(mktemp -d)"
STARTED="${EPOCHREALTIME/,/.}"
trap 'rm -rf "$LOGS"' EXIT

if [[ -t 1 && -z "${NO_COLOR:-}" ]]; then
    BOLD=$'\e[1m' DIM=$'\e[2m' RED=$'\e[31m' GREEN=$'\e[32m' YELLOW=$'\e[33m' RESET=$'\e[0m'
else
    BOLD='' DIM='' RED='' GREEN='' YELLOW='' RESET=''
fi

# The comment at the top of a script is its help.
usage() {
    awk 'NR > 1 { if (!/^#/) exit; sub(/^# ?/, ""); print }' "$0"
}

heading() { printf '\n%s%s%s\n\n' "$BOLD" "$1" "$RESET"; }

row() { # color symbol label [detail]
    if [[ -n "${4:-}" ]]; then
        printf '  %s%s%s %-26s %s%s%s\n' "$1" "$2" "$RESET" "$3" "$DIM" "$4" "$RESET"
    else
        printf '  %s%s%s %s\n' "$1" "$2" "$RESET" "$3"
    fi
}
passed() { row "$GREEN" '✓' "$@"; }
failed() { row "$RED" '✗' "$@"; }
warned() { row "$YELLOW" '!' "$@"; }
indent() { sed 's/^/      /'; }

die() { # message [hint]
    printf '\n  %s✗ %s%s\n' "$RED" "$1" "$RESET" >&2
    [[ -z "${2:-}" ]] || printf '    %s\n' "$2" >&2
    printf '\n' >&2
    exit 1
}

seconds_since() { awk -v a="$1" -v b="${EPOCHREALTIME/,/.}" 'BEGIN { printf "%.1f s", b - a }'; }

finish() { printf '\n%s%s%s %sin %s%s\n\n' "$BOLD" "$1" "$RESET" "$DIM" "$(seconds_since "$STARTED")" "$RESET"; }

# Runs a command and prints one line about it. Its output appears if it fails.
step() { # label command...
    local label="$1" start="${EPOCHREALTIME/,/.}" log="$LOGS/step" status=0
    shift

    if [[ -n "${VERBOSE:-}" ]]; then
        printf '  %s$ %s%s\n' "$DIM" "$*" "$RESET"
        "$@" 2>&1 | indent
        status="${PIPESTATUS[0]}"
    else
        "$@" > "$log" 2>&1 || status=$?
    fi

    if ((status != 0)); then
        failed "$label" "exit code $status"
        [[ -n "${VERBOSE:-}" ]] || { echo; indent < "$log"; }
        echo
        exit "$status"
    fi

    passed "$label" "$(seconds_since "$start")"
}

need() { # command hint
    command -v "$1" > /dev/null || die "\"$1\" was not found." "$2"
}

# COMPOSER_BIN, an installed Composer, or a composer.phar in this repository.
find_composer() {
    if [[ -n "${COMPOSER_BIN:-}" ]]; then
        read -ra COMPOSER <<< "$COMPOSER_BIN"
    elif command -v composer > /dev/null; then
        COMPOSER=(composer)
    elif [[ -f "$ROOT/composer.phar" ]]; then
        COMPOSER=(php "$ROOT/composer.phar")
    else
        die 'Composer was not found.' 'Install it (https://getcomposer.org), or set COMPOSER_BIN="php /path/to/composer.phar".'
    fi
}
