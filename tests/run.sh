#!/usr/bin/env bash
# tests/run.sh <panel> [units|panel|keep|audit part ...]: copies the tests and the PHP into the panel and runs them. The extension must be installed there.
set -e -o pipefail; cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; box=$1-panel-1
docker image inspect byteprint-ark-test:1 >/dev/null 2>&1 || docker build -q -t byteprint-ark-test:1 tests
docker exec "$box" sh -c 'rm -rf /tmp/arktl; mkdir -p /tmp/arktl/tests /tmp/arktl/php'
tar -C tests -cf - . | docker exec -i "$box" tar -C /tmp/arktl/tests -xf -
tar -C php -cf - . | docker exec -i "$box" tar -C /tmp/arktl/php -xf -
# The panel's own handler prints an exception and still ends with 0, so only the closing line of each part counts.
part() {
    local out code=0
    mkdir -p ../../tmp/arktl; out=../../tmp/arktl/out.$$.$1
    docker exec "$box" timeout 1150 php "/tmp/arktl/tests/$1.php" "${@:2}" | tee "$out" || code=$?
    if grep -q '^WRONG' "$out" || ! grep -qE '^All [0-9]+ right' "$out"; then echo "$1: not all right, or it broke off"; [ $code = 0 ] && code=1; fi
    rm -f "$out"
    return $code
}
if [ "$2" = audit ]; then shift 2; part audit "$@"; exit; fi
node tests/words.test.mjs
node tests/here.mjs
part units
[ "${2:-panel}" = units ] || part panel "${2:-}"
