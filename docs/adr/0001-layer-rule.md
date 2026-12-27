# ADR 0001: Layer rule

## Status

Accepted

## Context

The API has several features (auth, users, catalog, audit, export). Without a rule, controllers end up querying the
database and services end up depending on HTTP, which makes the transaction boundaries and the tests unclear.

## Decision

Each feature lives in `app/Features/<Name>` and is split in layers with a one-way dependency:

- `*Controller` talks only to services.
- `*Service` talks to services and repositories, and opens the transaction.
- `*Repository` is the only layer that touches the database (`Illuminate\Database`, `DB`, `Schema`).

`deptrac.yaml` states the rule and `sh scripts/check.sh` runs it on every change. `tests/Unit/ArchitectureTest.php`
adds the limit between features. Shared code goes to `app/Common`.

## Consequences

- A query outside a repository fails the gate, so transactions and locking decisions stay in one place.
- Unit tests of services can replace the repository; no unit test needs a database.
- A feature needing another feature's data calls its service, never its repository.
