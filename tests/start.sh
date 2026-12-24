#!/usr/bin/env bash
# A pretended Rust server to look at, on a test panel of this computer:
#   bash tests/start.sh byteprint-live1         makes it, starts it and says its address (sign in as the administrator of the test panel)
#   bash tests/start.sh byteprint-live1 clean   takes it away again, with everything that belongs to it
# In the console: `quit` stops it. A file "stubborn" in its folder makes it ignore that, a file "late" makes it write two files nobody expects while it stops.
set -e; cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; box=$1-panel-1
docker image inspect byteprint-rust-test:1 >/dev/null 2>&1 || docker build -t byteprint-rust-test:1 "$(cygpath -w "$PWD/tests" 2>/dev/null || echo tests)"
docker exec "$box" sh -c 'rm -rf /tmp/rustt; mkdir -p /tmp/rustt'
tar -cf - php database resources routes tests | docker exec -i "$box" tar -C /tmp/rustt -xf -
docker exec "$box" php /tmp/rustt/tests/start.php "${2:-keep}"
