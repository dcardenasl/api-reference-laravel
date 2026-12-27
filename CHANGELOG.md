# Changelog

All notable changes to this project are documented here.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning follows [SemVer](https://semver.org/).

## [Unreleased]

## [0.2.0] - 2026-12-27

### Added

- **Production image** - `Dockerfile.prod` with FrankenPHP in classic mode, opcache and cached configuration, non-root on port 8080; the queue worker runs from the same image.

### Changed

- **Search** - `q` longer than 200 code points is rejected with 422 `too_long` on every list; 200 is accepted.

## [0.1.0] - 2026-12-26

### Added

- **Health and configuration** - PostgreSQL schema, settings from the environment and a public health check.
- **Authentication** - JWT access tokens, rotating refresh tokens with reuse detection, logout and the initial admin.
- **Users and roles** - admin user management and own profile, keeping at least one active admin.
- **Catalog** - categories and products with filters, sorting and search.
- **Names** - user, category and product names are trimmed before validation and storage.
- **Audit log** - append only record of every create, update and delete.
- **Product export** - asynchronous CSV export through the Laravel queue.
- **Local environment** - Docker Compose with FrankenPHP and a worker, and a conformance runner.
- **Release** - quality workflow on pull requests to `main`; release workflow on `v*` tags that creates the GitHub Release from this changelog.

### Fixed

- **Admin bootstrap** - a concurrent `auth:bootstrap-admin` that finds the admin already created reports that users exist and exits 0.
