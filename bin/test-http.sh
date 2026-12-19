#!/usr/bin/env bash
# Requests real pages from the LocalWP site in every URL mode.
#
# Usage: bin/test-http.sh [--help]
#
# Creates a few languages and posts, removes them afterwards and restores the
# settings. It refuses to run on a site that already has languages.
#
#   VERSOLECT_HTTP_PORT   Port of the web server (default: the one LocalWP uses)
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

case "${1:-}" in
    '') ;;
    -h | --help) usage; exit ;;
    *) die "Unknown option: $1" 'See bin/test-http.sh --help' ;;
esac

cd "$ROOT"
wp() { bin/local-wp.sh "$@"; }
fixtures() { wp eval-file plugin/tests/http/fixtures.php "$@"; }

home="$(wp option get home)" || exit 1
host="${home#*://}"
# Every running site has a configuration with its own port.
port="${VERSOLECT_HTTP_PORT:-}"
if [[ -z "$port" ]]; then
    site="$(wp eval 'echo rtrim(ABSPATH, "/");')"
    config="$(grep -lF "$site" "${VERSOLECT_LOCAL_DIR:-$HOME/.config/Local}"/run/*/conf/nginx/site.conf 2> /dev/null | head -1)"
    port="$([[ -z "$config" ]] || sed -nE 's/^\s*listen 127\.0\.0\.1:([0-9]+).*/\1/p' "$config" | head -1)"
fi
[[ -n "$port" ]] || die 'The port of the web server is unknown.' 'Set VERSOLECT_HTTP_PORT.'
total=0
failures=0

request() { # host path [curl options]
    curl -s -m 20 -H "Host: $1" "http://127.0.0.1:$port$2" "${@:3}"
}
redirects() { # name host path expected-status-and-location [curl options]
    local actual
    actual="$(request "$2" "$3" -o /dev/null -w '%{http_code} %{redirect_url}' "${@:5}")"
    report "$1" "$4" "${actual% }"
}
contains() { # name host path text
    local body
    body="$(request "$2" "$3")"
    if [[ "$body" == *"$4"* ]]; then report "$1" ok ok; else report "$1" "$4" "not in the page"; fi
}
lacks() {
    local body
    body="$(request "$2" "$3")"
    if [[ -n "$body" && "$body" != *"$4"* ]]; then report "$1" ok ok; else report "$1" "without $4" "found"; fi
}
report() { # name expected actual
    total=$((total + 1))

    if [[ "$2" == "$3" ]]; then
        passed "$1"
    else
        failures=$((failures + 1))
        failed "$1"
        printf 'expected: %s\nactual:   %s\n' "$2" "$3" | indent
    fi
}
mode() { # title arguments of the fixtures
    printf '\n  %s%s%s\n' "$BOLD" "$1" "$RESET"
    fixtures mode "${@:2}"
}

# Also removes what an interrupted run has created.
trap 'fixtures down; rm -rf "$LOGS"' EXIT
trap 'exit 130' INT TERM

heading "Requesting pages from $home"
fixtures up || exit 1

mode 'Path prefix' prefix
redirects 'German page'              "$host" /de/vl-http-ueber/ 200
redirects 'English page'             "$host" /vl-http-about/ 200
redirects 'missing slash'            "$host" /de/vl-http-ueber "301 $home/de/vl-http-ueber/"
redirects 'wrong language'           "$host" /de/vl-http-about/ "301 $home/vl-http-about/"
redirects 'missing language'         "$host" /vl-http-ueber/ "301 $home/de/vl-http-ueber/"
redirects 'default with prefix'      "$host" /en/vl-http-about/ "301 $home/vl-http-about/"
redirects 'German home'              "$host" /de/ 200
redirects 'home without slash'       "$host" /de "301 $home/de/"
redirects 'unknown page'             "$host" /de/vl-http-nothing/ 404
redirects 'browser language'         "$host" / "302 $home/de/" -H 'Accept-Language: de'
redirects 'switched to English'      "$host" / 200 -H 'Accept-Language: de' -H 'Sec-Fetch-Site: same-origin'
redirects 'German feed'              "$host" /de/feed/ 200
redirects 'German REST route'        "$host" /de/wp-json/wp/v2/posts 200
contains  'html language'            "$host" /de/vl-http-ueber/ '<html lang="de'
contains  'text direction'           "$host" /ar/ 'dir="rtl"'
contains  'canonical'                "$host" /de/vl-http-ueber/ "<link rel=\"canonical\" href=\"$home/de/vl-http-ueber/\""
contains  'hreflang'                 "$host" /de/vl-http-ueber/ "hreflang=\"en\" href=\"$home/vl-http-about/\""
contains  'switcher'                 "$host" /de/vl-http-ueber/ "<a href=\"$home/vl-http-about/\" lang=\"en\""
contains  'list shows German'        "$host" /de/feed/ 'Neues'
lacks     'list hides English'       "$host" /de/feed/ '<title>News</title>'
contains  'shared slug, English'     "$host" /vl-http-team/ 'Team EN'
contains  'shared slug, German'      "$host" /de/vl-http-team/ 'Team DE'
redirects 'shared slug, no redirect' "$host" /de/vl-http-team/ 200
contains  'menu link is translated'  "$host" /de/vl-http-team/ "href=\"$home/de/vl-http-ueber/\"><span class=\"wp-block-navigation-item__label\">Über uns"
contains  'menu link is kept'        "$host" /vl-http-team/ "href=\"$home/vl-http-about/\"><span class=\"wp-block-navigation-item__label\">About us"
contains  'translated category base' "$host" /de/vl-http-thema/vl-http-topic/ 'Neues'
redirects 'untranslated base'        "$host" /de/category/vl-http-topic/ "301 $home/de/vl-http-thema/vl-http-topic/"
redirects 'base of another language' "$host" /vl-http-thema/vl-http-topic/ 404
contains  'sitemap has both'         "$host" /wp-sitemap-posts-page-1.xml "$home/de/vl-http-ueber/"
contains  'sitemap has homes'        "$host" /wp-sitemap-languages-1.xml "$home/de/"
contains  'translated site title'    "$host" /de/vl-http-ueber/ 'VL HTTP Titel</title>'
lacks     'original site title'      "$host" /vl-http-about/ 'VL HTTP Titel'
lacks     'forged host'              evil.test /vl-http-about/ evil.test

fixtures queue
request "$host" '/wp-cron.php' > /dev/null
report    'job runs with WP-Cron'    '0 jobs, en de ar' "$(fixtures queued)"

mode 'Path prefix, also for the default language' prefix show
redirects 'default gets its prefix'  "$host" /vl-http-about/ "301 $home/en/vl-http-about/"
redirects 'shown default prefix'     "$host" /en/vl-http-about/ 200

mode 'Query parameter' query
redirects 'German page'              "$host" '/vl-http-ueber/?lang=de' 200
redirects 'missing language'         "$host" /vl-http-ueber/ "301 $home/vl-http-ueber/?lang=de"
contains  'shared slug'              "$host" '/vl-http-team/?lang=de' 'Team DE'
contains  'html language'            "$host" '/vl-http-ueber/?lang=de' '<html lang="de'

mode 'Subdomains' subdomain
redirects 'German page'              "de.$host" /vl-http-ueber/ 200
redirects 'wrong host'               "$host" /vl-http-ueber/ "301 ${home/:\/\//://de.}/vl-http-ueber/"
redirects 'English on German host'   "de.$host" /vl-http-about/ "301 $home/vl-http-about/"
contains  'shared slug'              "de.$host" /vl-http-team/ 'Team DE'
contains  'assets from the same host' "de.$host" /vl-http-ueber/ "//de.$host/wp-"
contains  'sitemap of the host'      "de.$host" /wp-sitemap-posts-page-1.xml "//de.$host/vl-http-ueber/"
lacks     'sitemap without others'   "de.$host" /wp-sitemap-posts-page-1.xml "vl-http-about"

mode 'Domains' domain
redirects 'German page'              vl-http-beispiel.test /vl-http-ueber/ 200
redirects 'wrong host'               "$host" /vl-http-ueber/ '301 http://vl-http-beispiel.test/vl-http-ueber/'

if ((failures)); then
    finish "$failures of $total requests failed"
    exit 1
fi
finish "All $total requests passed"
