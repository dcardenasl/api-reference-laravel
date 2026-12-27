# ADR 0003: Token design

## Status

Accepted

## Context

Annex A.6 requires short-lived access tokens, refresh tokens that rotate, and detection of a refresh token used twice.

## Decision

- Access tokens are HS256 JWTs (`firebase/php-jwt`) signed with `JWT_SECRET`, which must have at least 32 characters
  (checked at startup). Their lifetime is `ACCESS_TOKEN_TTL_SECONDS` (default 900).
- Refresh tokens are 32 random bytes, opaque, single use, valid for `REFRESH_TOKEN_TTL_SECONDS` (default 604800). Only
  their SHA-256 is stored, so a database leak does not leak usable tokens.
- Each login starts a token family. A refresh locks the row, issues a new token in the same family and marks the old
  one used. Presenting a used token revokes the whole family, and that revocation is committed before the 401 is
  returned. Logout revokes the family and an unknown token is not an error.
- Passwords use Argon2id. Login always verifies a hash, a dummy one for an unknown email, so timing does not reveal
  which emails exist.
- The first admin comes from `ADMIN_EMAIL` and `ADMIN_PASSWORD` and is created only when no user exists.

## Consequences

- No server-side session for access tokens: a revoked family stops refreshing but its access token lives until it expires.
- Rotating `JWT_SECRET` invalidates every access token.
- A stolen refresh token that is used after the legitimate client ends the whole family.
