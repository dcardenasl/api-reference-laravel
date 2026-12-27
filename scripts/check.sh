#!/bin/sh
# sh scripts/check.sh          static analysis, layers, format (pint --test) and unit tests (no network, no database)
# sh scripts/check.sh one F    a single test file or filter
# sh scripts/check.sh verify   the above plus integration tests (needs Docker)
set -eu
cd "$(dirname "$0")/.."
. scripts/vendor.sh
PHP=${PHP:-/opt/homebrew/opt/php/bin/php}
[ -x "$PHP" ] || PHP=php

static_and_unit() {
    # --debug keeps PHPStan in one process: the agent sandbox does not allow its parallel workers.
    "$PHP" vendor/bin/phpstan analyse --debug --no-progress --memory-limit=1G >/dev/null || {
        "$PHP" vendor/bin/phpstan analyse --debug --no-progress --memory-limit=1G
        return 1
    }
    "$PHP" vendor/bin/deptrac analyse --no-progress --no-cache
    "$PHP" vendor/bin/pint --test
    "$PHP" vendor/bin/phpunit --testsuite Unit
}

case "${1:-test}" in
test) static_and_unit ;;
one) "$PHP" vendor/bin/phpunit "$2" ;;
verify)
    static_and_unit
    sh scripts/integration.sh
    ;;
*) echo "usage: check.sh [test|one FILE|verify]" >&2; exit 2 ;;
esac
