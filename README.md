# api-reference-laravel

A Laravel implementation of the [`api-reference-spec`](https://github.com/dcardenasl/api-reference-spec) contract:
authentication with rotating refresh tokens, users with roles, an audit log, a product catalog and asynchronous
CSV exports, on PostgreSQL. The contract (OpenAPI, Annex A and the reference schema) is copied in `docs/spec/`.

## Requirements

- PHP 8.5 with the `pdo_pgsql` extension
- [Composer](https://getcomposer.org/) 2
- Docker with Compose (for PostgreSQL 19 and for the all-in-one setup)
- `curl` and a checkout of the [spec repository](https://github.com/dcardenasl/api-reference-spec) (only for the conformance run)

## Run it from a clean clone

```sh
git clone https://github.com/dcardenasl/api-reference-laravel.git
cd api-reference-laravel
composer install
```

### Everything in containers

```sh
docker compose up --build
```

This starts PostgreSQL 19, the API on FrankenPHP (classic mode, no Octane) at `http://127.0.0.1:8080` and the queue
worker. The API container runs the migrations and `php artisan auth:bootstrap-admin` (creates the first admin from `ADMIN_EMAIL` and `ADMIN_PASSWORD` if there are no users) before it serves. The defaults for the variables below are set in
`compose.yaml`; override them from your shell, for example `JWT_SECRET=... docker compose up`.

### On the host

1. Start the database only:

   ```sh
   docker compose up -d db
   ```

2. Export the configuration (Annex A.7). The server and the worker read it from the environment:

   ```sh
   export DATABASE_URL=postgresql://apireference:apireference@127.0.0.1:5432/apireference
   export JWT_SECRET=local-development-secret-at-least-32-characters
   export ADMIN_EMAIL=admin@example.com
   export ADMIN_PASSWORD=admin-password-123
   ```

   | Variable | Required | Meaning |
   |---|---|---|
   | `DATABASE_URL` | yes | PostgreSQL connection URL |
   | `JWT_SECRET` | yes | Signing key of the access tokens, at least 32 characters |
   | `ACCESS_TOKEN_TTL_SECONDS` | no | Access token lifetime, default `900` |
   | `REFRESH_TOKEN_TTL_SECONDS` | no | Refresh token lifetime, default `604800` |
   | `ADMIN_EMAIL`, `ADMIN_PASSWORD` | yes on an empty database | Credentials of the first admin, created at startup only if there are no users (it never overwrites) |

3. Migrate:

   ```sh
   php artisan migrate --force
   php artisan auth:bootstrap-admin
   ```

4. Start the server (terminal 1) and the worker (terminal 2). The worker runs the product exports:

   ```sh
   php -S 127.0.0.1:8080 -t public public/index.php
   php artisan queue:work --tries=3
   ```

5. Check it:

   ```sh
   curl http://127.0.0.1:8080/api/v1/health
   ```

## Production image

`Dockerfile.prod` builds the image to deploy: FrankenPHP in classic mode (no Octane) with opcache on, the code copied
in (nothing is mounted) and the dependencies installed without dev packages. It runs as the non-root user `app`
(uid 10001) and listens on `8080` without TLS. The configuration and route caches are built when the container starts,
because the configuration comes from its environment.

```sh
docker build -f Dockerfile.prod -t api-reference-laravel .
docker run --rm -p 8080:8080 \
  -e DATABASE_URL=postgresql://user:password@host:5432/dbname \
  -e JWT_SECRET=<at least 32 characters> \
  -e ADMIN_EMAIL=admin@example.com -e ADMIN_PASSWORD=<password> \
  api-reference-laravel
```

It takes the variables of the table in "On the host" (`DATABASE_URL`, `JWT_SECRET`, `ACCESS_TOKEN_TTL_SECONDS`,
`REFRESH_TOKEN_TTL_SECONDS`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`). The default command (`serve`) caches the configuration,
runs the migrations, creates the first admin if there are no users and serves; the container reports its state with a
`HEALTHCHECK` on `/api/v1/health`. The queue worker runs from the same image with the `worker` command:

```sh
docker run --rm -e DATABASE_URL=... -e JWT_SECRET=... api-reference-laravel worker
```

`sh scripts/check-image.sh` checks the image definition without Docker; `sh scripts/image-smoke.sh` builds it from a clean
copy of the tree and runs it against PostgreSQL 19 (health `200` and login of the admin created at start).

## Quality gate

```sh
sh scripts/check.sh           # Larastan, deptrac layer rules, Pint (`--test`) and unit tests; no network, no database
sh scripts/check.sh one FILE  # a single test file
sh scripts/check.sh verify    # the above plus the integration tests (starts a disposable PostgreSQL in Docker)
```

## Conformance

The shared conformance suite lives in the spec repository and is run unchanged. Start a database
(`docker compose up -d db`), export the variables above and run:

```sh
sh scripts/conformance.sh ../api-reference-spec
```

The script migrates, runs `php artisan auth:bootstrap-admin`, starts the server (port `8089`, or `PORT`) and the worker, runs `conformance/run.sh` inside the
spec directory and exits with the suite's exit code.

## Layout

- `app/Features/<Name>`: one folder per feature with its controller, request, service, repository and model.
- `app/Common`: problem details, strict request validation and list queries shared by the features.
- `docs/adr/`: the architecture decisions. `docs/spec/`: the contract.

## Contributing and security

See [CONTRIBUTING.md](https://github.com/dcardenasl/api-reference-laravel/blob/main/CONTRIBUTING.md) and [SECURITY.md](https://github.com/dcardenasl/api-reference-laravel/blob/main/SECURITY.md). Released under the [MIT license](https://github.com/dcardenasl/api-reference-laravel/blob/main/LICENSE).
