#!/bin/sh
# Starts a disposable PostgreSQL, runs the integration suite against it and removes it.
set -eu
cd "$(dirname "$0")/.."
PHP=${PHP:-/opt/homebrew/opt/php/bin/php}
[ -x "$PHP" ] || PHP=php
name="apiref-laravel-it-$$"
docker run -d --rm --name "$name" -e POSTGRES_DB=apireference -e POSTGRES_USER=apireference \
    -e POSTGRES_PASSWORD=apireference -p 127.0.0.1::5432 postgres:19 >/dev/null
trap 'docker stop "$name" >/dev/null' EXIT
i=0
until docker exec "$name" pg_isready -q -h 127.0.0.1 -U apireference; do
    i=$((i + 1))
    [ "$i" -lt 60 ] || { echo "integration: PostgreSQL did not start" >&2; exit 1; }
    sleep 1
done
port=$(docker port "$name" 5432/tcp | head -1 | sed 's/.*://')
DATABASE_URL="postgresql://apireference:apireference@127.0.0.1:$port/apireference" \
    "$PHP" vendor/bin/phpunit --testsuite Integration
