#!/bin/sh
# sh scripts/check-image.sh   static checks of the production image: Dockerfile.prod, entrypoint, .dockerignore and README (no Docker needed)
set -eu
cd "$(dirname "$0")/.."
fail=0
need() { # need FILE PATTERN MESSAGE
    grep -Eq -- "$2" "$1" || { echo "check-image: $1: $3" >&2; fail=1; }
}
refuse() { # refuse FILE PATTERN MESSAGE
    ! grep -Eq -- "$2" "$1" || { echo "check-image: $1: $3" >&2; fail=1; }
}
D=Dockerfile.prod
E=scripts/docker-entrypoint.sh
[ -f "$D" ] && [ -f "$E" ] && [ -f .dockerignore ] || { echo "check-image: missing $D, $E or .dockerignore" >&2; exit 1; }

# (1) FrankenPHP classic, opcache, cached config, no mounted code, worker from the same image
need "$D" '^FROM dunglas/frankenphp:' 'the runtime image must be FrankenPHP'
need "$D" 'install-php-extensions .*pdo_pgsql' 'pdo_pgsql is required'
need "$D" 'opcache\.enable=1' 'opcache must be enabled'
need "$D" 'opcache\.validate_timestamps=0' 'opcache must not re-check files in production'
need "$D" 'composer install .*--no-dev' 'dependencies must be installed without dev packages'
need "$D" 'COPY --from=vendor /app /app' 'the code must be copied into the image'
refuse "$D" '^VOLUME' 'the image must not declare volumes for the code'
refuse "$D" 'octane|--worker|FRANKENPHP_CONFIG' 'classic mode: no Octane and no PHP worker script'
need "$E" 'artisan config:cache' 'the configuration must be cached at start'
need "$E" 'artisan route:cache' 'the routes must be cached at start'
need "$E" '^worker\)' 'the entrypoint must offer the worker role'
need "$E" 'queue:work' 'the worker role must run queue:work'
need "$E" 'migrate --force' 'serve must migrate'
need "$E" 'auth:bootstrap-admin' 'serve must create the first admin'
need "$E" 'exec frankenphp run' 'serve must run FrankenPHP'
need "$D" '^ENTRYPOINT \["/app/scripts/docker-entrypoint.sh"\]' 'the entrypoint must be the script of the image'
sh -n "$E" || { echo "check-image: $E has a syntax error" >&2; fail=1; }
[ -x "$E" ] || { echo "check-image: $E must be executable" >&2; fail=1; }

# (2) non-root, port 8080, variables of the spec, README
need "$D" '^USER app$' 'the image must run as a non-root user'
need "$D" 'useradd .*--uid 10001' 'the user must have a fixed non-zero uid'
need "$D" '^EXPOSE 8080$' 'the image must listen on 8080'
need "$D" 'SERVER_NAME=:8080' 'the server must listen on :8080 without TLS'
need "$D" 'curl -fsS .*api/v1/health' 'the image must check /api/v1/health'
last_user=$(grep -E '^USER ' "$D" | tail -1)
[ "$last_user" = "USER app" ] || { echo "check-image: $D: the last USER must be app" >&2; fail=1; }
for v in DATABASE_URL JWT_SECRET ACCESS_TOKEN_TTL_SECONDS REFRESH_TOKEN_TTL_SECONDS ADMIN_EMAIL ADMIN_PASSWORD; do
    need README.md "\`$v\`" "the README must document $v"
done
need README.md 'Dockerfile\.prod' 'the README must document the production image'
need README.md 'docker build -f Dockerfile\.prod' 'the README must show how to build the image'
need README.md '8080' 'the README must document the port'
need README.md '[Nn]on-root' 'the README must say that the image runs as a non-root user'
need README.md 'docker-entrypoint|worker' 'the README must document the worker role'

# the smoke test must prove the TTL variables are applied at runtime, not only documented
need scripts/image-smoke.sh 'ACCESS_TOKEN_TTL_SECONDS=111' 'the smoke test must set ACCESS_TOKEN_TTL_SECONDS'
need scripts/image-smoke.sh 'REFRESH_TOKEN_TTL_SECONDS=222' 'the smoke test must set REFRESH_TOKEN_TTL_SECONDS'
need scripts/image-smoke.sh 'config:show reference' 'the smoke test must read the effective configuration'

# the build context must not carry secrets or the repository
for p in '.git' '.env' 'vendor'; do
    grep -Fxq "$p" .dockerignore || { echo "check-image: .dockerignore must list $p" >&2; fail=1; }
done

[ "$fail" -eq 0 ] && echo "check-image: ok"
exit "$fail"
