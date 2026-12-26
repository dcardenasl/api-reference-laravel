#!/bin/sh
# sh scripts/conformance.sh SPEC_DIR
# Runs the shared conformance suite against this implementation: migrates, creates the first admin, starts the server and the worker, runs
# `sh conformance/run.sh "$BASE_URL"` inside SPEC_DIR (the suite is not copied or changed), stops both and exits with
# the suite's exit code.
# Needs DATABASE_URL (a reachable, empty PostgreSQL: `docker compose up -d db`), JWT_SECRET, ADMIN_EMAIL and
# ADMIN_PASSWORD. Optional: PORT (default 8089), PHP, and SERVER_CMD / WORKER_CMD / MIGRATE_CMD / BOOTSTRAP_CMD to replace the commands.
set -u
[ "$#" -eq 1 ] || { echo "usage: conformance.sh SPEC_DIR" >&2; exit 2; }
spec=$1
[ -f "$spec/conformance/run.sh" ] || { echo "conformance: $spec/conformance/run.sh not found" >&2; exit 2; }
spec=$(cd "$spec" && pwd)
root=$(cd "$(dirname "$0")/.." && pwd)
cd "$root" || exit 2

PHP=${PHP:-/opt/homebrew/opt/php/bin/php}
[ -x "$PHP" ] || PHP=php
PORT=${PORT:-8089}
BASE_URL="http://127.0.0.1:$PORT"
MIGRATE_CMD=${MIGRATE_CMD:-"$PHP artisan migrate --force"}
BOOTSTRAP_CMD=${BOOTSTRAP_CMD:-"$PHP artisan auth:bootstrap-admin"}
SERVER_CMD=${SERVER_CMD:-"$PHP -S 127.0.0.1:$PORT -t public public/index.php"}
WORKER_CMD=${WORKER_CMD:-"$PHP artisan queue:work --tries=3"}
export PHP_CLI_SERVER_WORKERS=${PHP_CLI_SERVER_WORKERS:-8}

server_pid=
worker_pid=

# Stops a background process and its children (the built-in server forks its workers) and waits for it.
stop() {
    [ -n "$1" ] || return 0
    pkill -TERM -P "$1" 2>/dev/null
    kill "$1" 2>/dev/null
    wait "$1" 2>/dev/null
}

cleanup() {
    stop "$worker_pid"
    stop "$server_pid"
    worker_pid=
    server_pid=
}
trap 'cleanup' EXIT
trap 'cleanup; exit 130' INT TERM

sh -c "$MIGRATE_CMD" || { echo "conformance: migration failed" >&2; exit 1; }
sh -c "$BOOTSTRAP_CMD" || { echo "conformance: admin bootstrap failed" >&2; exit 1; }

sh -c "exec $SERVER_CMD" >/dev/null 2>&1 &
server_pid=$!
sh -c "exec $WORKER_CMD" >/dev/null 2>&1 &
worker_pid=$!

i=0
until curl -s -o /dev/null --max-time 2 "$BASE_URL/api/v1/health"; do
    i=$((i + 1))
    if [ "$i" -ge 100 ] || ! kill -0 "$server_pid" 2>/dev/null; then
        echo "conformance: the server did not answer on $BASE_URL" >&2
        exit 1
    fi
    sleep 0.2
done

status=0
(cd "$spec" && sh conformance/run.sh "$BASE_URL") || status=$?
cleanup
exit "$status"
