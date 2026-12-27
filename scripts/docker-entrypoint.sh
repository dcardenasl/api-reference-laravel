#!/bin/sh
# Entrypoint of the production image (Dockerfile.prod).
#   serve   (default) caches the configuration, migrates, creates the first admin and serves on :8080
#   worker  caches the configuration and runs the queue worker
#   other   runs the given command as is
set -eu
cd /app

cache_config() {
    # The configuration is read from the environment of this container, so it is cached at start, not at build.
    php artisan config:cache
    php artisan route:cache
}

case "${1:-serve}" in
serve)
    cache_config
    php artisan migrate --force
    php artisan auth:bootstrap-admin
    exec frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile
    ;;
worker)
    cache_config
    exec php artisan queue:work --tries=3
    ;;
*) exec "$@" ;;
esac
