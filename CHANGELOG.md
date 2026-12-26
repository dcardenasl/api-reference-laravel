# Changelog

All notable changes to this project are documented here.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning follows [SemVer](https://semver.org/).

## [Unreleased]

### Added

- **Health and configuration** - PostgreSQL schema, settings from the environment and a public health check.
- **Authentication** - JWT access tokens, rotating refresh tokens with reuse detection, logout and the initial admin.
- **Users and roles** - admin user management and own profile, keeping at least one active admin.
- **Catalog** - categories and products with filters, sorting and search.
- **Audit log** - append only record of every create, update and delete.
- **Product export** - asynchronous CSV export through the Laravel queue.
- **Local environment** - Docker Compose with FrankenPHP and a worker, and a conformance runner.
