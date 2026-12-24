#!/usr/bin/env bash
# tests/start.sh <panel> [clean]: a pretended ARK server to try the page on. The extension must be installed there.
set -e; cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; box=$1-panel-1
docker image inspect byteprint-ark-test:1 >/dev/null 2>&1 || docker build -q -t byteprint-ark-test:1 tests
docker exec "$box" sh -c 'rm -rf /tmp/arktl; mkdir -p /tmp/arktl/tests'
tar -C tests -cf - . | docker exec -i "$box" tar -C /tmp/arktl/tests -xf -
docker exec "$box" php /tmp/arktl/tests/start.php "${2:-}"
