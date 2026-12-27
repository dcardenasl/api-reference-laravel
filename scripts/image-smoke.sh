#!/bin/sh
# sh scripts/image-smoke.sh   builds the production image from a clean copy of the tree and runs it against PostgreSQL 19:
#                             health must be 200 and the admin created at start must log in. Needs Docker and curl.
set -eu
cd "$(dirname "$0")/.."
id=$$
tag="apiref-laravel-prod:smoke-$id"
net="apiref-smoke-net-$id"
db="apiref-smoke-db-$id"
api="apiref-smoke-api-$id"
worker="apiref-smoke-worker-$id"
work=$(mktemp -d)
cleanup() {
    docker rm -f "$api" "$worker" "$db" >/dev/null 2>&1 || true
    docker network rm "$net" >/dev/null 2>&1 || true
    docker rmi "$tag" >/dev/null 2>&1 || true
    rm -rf "$work"
}
trap cleanup EXIT
fail() { echo "image-smoke: $*" >&2; docker logs "$api" 2>&1 | tail -30 >&2 || true; exit 1; }

# A clean tree: tracked and untracked-not-ignored files, without vendor, .env or caches of this checkout.
git ls-files -z --cached --others --exclude-standard | tar --null -T - -cf - 2>/dev/null | tar -xf - -C "$work"
docker build -q -f "$work/Dockerfile.prod" -t "$tag" "$work" >/dev/null || fail "the image did not build"

secret="smoke-secret-at-least-32-characters-long"
email="admin@example.com"
password="admin-password-123"
docker network create "$net" >/dev/null
docker run -d --name "$db" --network "$net" -e POSTGRES_DB=apireference -e POSTGRES_USER=apireference \
    -e POSTGRES_PASSWORD=apireference postgres:19 >/dev/null
i=0
until docker exec "$db" pg_isready -q -h 127.0.0.1 -U apireference; do
    i=$((i + 1))
    [ "$i" -lt 60 ] || fail "PostgreSQL did not start"
    sleep 1
done

env_args="-e DATABASE_URL=postgresql://apireference:apireference@$db:5432/apireference -e JWT_SECRET=$secret -e ADMIN_EMAIL=$email -e ADMIN_PASSWORD=$password -e ACCESS_TOKEN_TTL_SECONDS=111 -e REFRESH_TOKEN_TTL_SECONDS=222"
# shellcheck disable=SC2086
docker run -d --name "$api" --network "$net" -p 127.0.0.1::8080 $env_args "$tag" >/dev/null
port=$(docker port "$api" 8080/tcp | head -1 | sed 's/.*://')

i=0
until [ "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port/api/v1/health" || true)" = 200 ]; do
    i=$((i + 1))
    [ "$i" -lt 90 ] || fail "health did not answer 200"
    sleep 1
done
echo "image-smoke: health 200"

uid=$(docker exec "$api" id -u)
[ "$uid" != 0 ] || fail "the container runs as root"
echo "image-smoke: runs as uid $uid"

login=$(curl -s -o "$work/login.json" -w '%{http_code}' -X POST "http://127.0.0.1:$port/api/v1/auth/login" \
    -H 'Content-Type: application/json' -d "{\"email\":\"$email\",\"password\":\"$password\"}")
[ "$login" = 200 ] || fail "the admin created at start did not log in (HTTP $login)"
grep -q 'access_token\|accessToken' "$work/login.json" || fail "the login response has no access token"
echo "image-smoke: admin login 200"

# The TTL variables of the spec reach the effective (cached) configuration and the issued tokens.
grep -Eq '"expires_in" *: *111' "$work/login.json" || fail "ACCESS_TOKEN_TTL_SECONDS=111 did not set expires_in"
cfg=$(docker exec "$api" php artisan config:show reference 2>&1) || fail "config:show reference failed: $cfg"
echo "$cfg" | grep -Eq 'access_token_ttl_seconds +.*111' || fail "ACCESS_TOKEN_TTL_SECONDS did not reach the configuration"
echo "$cfg" | grep -Eq 'refresh_token_ttl_seconds +.*222' || fail "REFRESH_TOKEN_TTL_SECONDS did not reach the configuration"
echo "image-smoke: TTL variables applied (access 111, refresh 222)"

# The worker role comes from the same image.
# shellcheck disable=SC2086
docker run -d --name "$worker" --network "$net" $env_args "$tag" worker >/dev/null
sleep 5
[ "$(docker inspect -f '{{.State.Running}}' "$worker")" = true ] || { docker logs "$worker" >&2; fail "the worker role did not stay up"; }
echo "image-smoke: worker running from the same image"
echo "image-smoke: ok"
