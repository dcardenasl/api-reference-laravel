# ADR 0002: Queue for asynchronous exports

## Status

Accepted

## Context

A product export can be large, so `POST` answers 202 and the work runs outside the request. The result must survive a
worker restart, and the contract defines the job states `pending`, `running`, `succeeded` and `failed`.

## Decision

- The queue is Laravel's `database` driver on the same PostgreSQL, run by `php artisan queue:work --tries=3` (a
  separate `worker` service in `compose.yaml`). No Redis and no Octane.
- A request stores the job row and queues its `ExportJob` message after the commit, so a worker never sees a message
  without its row.
- The worker only advances the state: `pending` to `running` (claimed with a conditional update, so two workers do not
  both own it) to `succeeded` or `failed`. It reads products page by page with a `(created_at, id)` cursor and stores the
  CSV in the job row.
- A message redelivered after a worker restart runs again and produces the same file. A job `running` for longer than
  `ExportService::STALE_AFTER_SECONDS` (300, above the queue's `retry_after` of 90) lost its worker and is failed. When
  the queue gives up on the message, the job fails with it.

## Consequences

- No new infrastructure beyond PostgreSQL.
- The export must be idempotent, which the cursor and the single stored file give.
- Tests that restart the worker are integration tests; the unit tests do not signal processes.
