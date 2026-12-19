#!/usr/bin/env bash
# Tests the integrations with the real plugins: WooCommerce, ACF, Elementor,
# Yoast SEO and Rank Math. Both SEO plugins cannot be active together, so the
# tests run twice.
#
# Usage: VERSOLECT_WP_PATH=<path to WordPress> bin/test-plugins.sh [--help]
#
# Installs missing plugins from WordPress.org, and afterwards activates only what
# was active before. Use a site for tests; that is why its path has no default.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

case "${1:-}" in
    -h | --help) usage; exit ;;
    '') ;;
    *) die "Unknown option: $1" 'See bin/test-plugins.sh --help' ;;
esac
[[ -n "${VERSOLECT_WP_PATH:-}" ]] || die 'VERSOLECT_WP_PATH is missing.' 'Set it to the WordPress folder of a site for tests.'

wp() { "$ROOT/bin/local-wp.sh" "$@" 2> /dev/null; }

plugins=(woocommerce advanced-custom-fields elementor wordpress-seo seo-by-rank-math)
installed="$(wp plugin list --field=name)"
active="$(wp plugin list --status=active --field=name)"

restore() {
    wp plugin deactivate "${plugins[@]}" > /dev/null || true
    for plugin in "${plugins[@]}"; do
        ! grep -qx "$plugin" <<< "$active" || wp plugin activate "$plugin" > /dev/null || true
    done
    # Without them the next request would have to create them, and tests count queries.
    wp rewrite flush > /dev/null || true
    rm -rf "$LOGS"
}
trap restore EXIT

for plugin in "${plugins[@]}"; do
    grep -qx "$plugin" <<< "$installed" || wp plugin install "$plugin" > /dev/null || die "Cannot install $plugin."
done

run() { # name, plugin on, plugin off
    wp plugin deactivate "$3" > /dev/null || true
    wp plugin activate woocommerce advanced-custom-fields elementor "$2" > /dev/null || die "Cannot activate the plugins."
    heading "With $1"
    "$ROOT/bin/test-integration.sh" --testsuite Plugins 2>&1 | grep -v 'phar://' | indent
}
run 'Rank Math' seo-by-rank-math wordpress-seo
run 'Yoast SEO' wordpress-seo seo-by-rank-math
