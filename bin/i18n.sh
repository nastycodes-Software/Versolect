#!/usr/bin/env bash
# Updates the translations of the interface in plugin/languages.
#
# Usage: bin/i18n.sh [--verbose] [--help]
#
#   1. Collects all texts of PHP and TypeScript in versolect.pot.
#   2. Adds new texts to every versolect-<locale>.po.
#   3. Builds what WordPress loads: .mo for PHP, one .json for each script.
#
# Translate the texts it lists in the .po file, then run it again. For a new
# language, copy versolect.pot to versolect-<locale>.po first.
# Needs Node and the LocalWP site (see bin/local-wp.sh).
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

for argument in "$@"; do
    case "$argument" in
        --verbose) VERBOSE=1 ;;
        -h | --help) usage; exit ;;
        *) die "Unknown option: $argument" 'See bin/i18n.sh --help' ;;
    esac
done

need node 'Install Node 20 or later.'
cd "$ROOT/plugin"

i18n() { ../bin/local-wp.sh i18n "$@"; }

collect() {
    node resources/react/scripts/strings.mjs "$LOGS/js.pot" "$LOGS/map.json"
    i18n make-pot . languages/versolect.pot --domain=versolect --exclude=resources,tests,vendor \
        --merge="$LOGS/js.pot" --headers='{"POT-Creation-Date":"","Report-Msgid-Bugs-To":""}' --skip-audit
}

build() { # po locale
    i18n update-po languages/versolect.pot "$1"
    # Dates would change the files although no text has changed.
    sed -i 's/^"\(POT-Creation\|PO-Revision\)-Date:.*/"\1-Date: \\n"/' "$1"
    i18n make-mo "$1" languages
    i18n make-json "$1" "$LOGS" --domain=versolect --no-purge --extensions=ts,tsx --use-map="$LOGS/map.json"
    # WordPress looks for a hash of the path, or for the handle of the script.
    # The path changes with every build.
    local script hash
    for script in admin:main editor:editor; do
        hash="$(printf %s "${script#*:}.js" | md5sum | cut -d' ' -f1)"
        mv "$LOGS/versolect-$2-$hash.json" "languages/versolect-$2-versolect-${script%:*}.json"
    done
}

heading 'Updating translations'
step 'Collect texts' collect

shopt -s nullglob
incomplete=0
for po in languages/versolect-*.po; do
    locale="${po#languages/versolect-}"
    locale="${locale%.po}"
    step "Build $locale" build "$po" "$locale"
    missing="$(grep -A1 '^msgid "..*"$' "$po" | grep -B1 '^msgstr ""$' | grep '^msgid' || true)"

    if [[ -n "$missing" ]]; then
        incomplete=1
        warned "$locale is incomplete" "$(wc -l <<< "$missing") texts to translate in plugin/$po"
        printf '\n%s\n' "$missing" | indent
    fi
done

if ((incomplete)); then finish 'Done, with missing translations'; else finish 'Done, all texts are translated'; fi
