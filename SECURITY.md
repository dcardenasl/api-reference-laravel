# Security policy

This repository is a reference implementation, not a hosted service. Reports are still welcome.

## Reporting a vulnerability

Please do not open a public issue. Use GitHub's private vulnerability reporting
(**Security** tab, **Report a vulnerability**) on this repository, with:

- what you found and where (endpoint, file or commit);
- the steps to reproduce it;
- the impact you expect.

You will get an acknowledgement as soon as the maintainer can read the report. Fixes land on `dev` and are released
through the normal pull request into `main`.

## Supported versions

Only the latest release and the `dev` branch receive fixes.

## Scope

In scope: authentication and token handling, authorization (roles), input validation, the audit log and the export
queue. Out of scope: the sample credentials in `compose.yaml`, which exist for local development only. Always set your
own `JWT_SECRET`, `ADMIN_EMAIL` and `ADMIN_PASSWORD` anywhere else.
