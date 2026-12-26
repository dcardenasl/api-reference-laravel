# Contributing

## Setup

Follow the README: PHP 8.5, `composer install`, and Docker for PostgreSQL 19.

## Workflow

- Work on a branch from `dev`; `main` only receives the release pull request.
- One change, one commit, with a one-line message in English, for example `fix(audit): keep microseconds in occurred_at`.
- The contract is `docs/spec/`. A behavior change that the spec does not allow is a spec change first.

## Before you push

```sh
sh scripts/check.sh           # Larastan, deptrac and unit tests
sh scripts/check.sh verify    # also Pint and integration tests (needs Docker)
```

## Code rules

- Layers: controller, then service, then repository, then the database. Only repositories query the database; services
  open the transaction. `deptrac` enforces it (see `docs/adr/0001-layer-rule.md`).
- Requests extend `App\Common\StrictFormRequest`: unknown fields and wrong types are errors, never coerced.
- Add tests with the change: unit tests in `tests/Unit` (no database, no network), integration tests in `tests/Integration`.
- Format with Pint (`vendor/bin/pint`).

## Decisions

A technical decision with lasting consequences gets an ADR in `docs/adr/NNNN-topic.md` with the sections Status,
Context, Decision and Consequences. A decision is not rewritten once accepted: a new ADR replaces it.
