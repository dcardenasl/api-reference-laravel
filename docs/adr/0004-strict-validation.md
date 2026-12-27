# ADR 0004: Strict request validation

## Status

Accepted

## Context

Annex A.1 and A.2 define the errors of a request body: invalid JSON is 400, an unknown field is 422 `unknown_field`,
and types are never coerced. Laravel's defaults trim strings, turn `""` into `null`, coerce types and skip most rules
for blank values, which would accept bodies the contract rejects.

## Decision

- Every body request extends `App\Common\StrictFormRequest`. Only the fields named by `rules()` are accepted; a body
  that is not a JSON object, or a `Content-Type` other than JSON, is 400.
- `TrimStrings` and `ConvertEmptyStringsToNull` are removed in `bootstrap/app.php`, so strings arrive as sent.
- Rules use the strict forms (`integer:strict`, `boolean:strict`, `string`). `App\Common\StrictValidator` also runs
  rules on blank strings, so `{"price": ""}` fails the integer rule.
- A PATCH treats every rule as `sometimes`; an empty object is 422 `required` on `body`.
- A string containing U+0000 is 422 `invalid_format` on its field.
- Errors are rendered as problem details by `App\Common\ProblemDetails`.

## Consequences

- The behavior is the contract's, not the framework's, and it is covered by `tests/Unit/StrictRequestTest.php`.
- A framework upgrade that changes the validator internals can break `StrictValidator`; the unit tests detect it.
- A new request must extend the base class; a plain `FormRequest` would bring the lenient defaults back.
