<?php

namespace App\Common;

use RuntimeException;

/**
 * An error the application raises on purpose; it renders as application/problem+json (annex A.2).
 *
 * @phpstan-type FieldError array{field: string, code: string, message: string}
 */
class ProblemException extends RuntimeException
{
    /**
     * @param  list<FieldError>  $errors
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly ?string $detail = null,
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($detail ?? "Problem {$status}");
    }

    public static function badRequest(string $detail): self
    {
        return new self(400, $detail);
    }

    public static function unauthorized(?string $detail = null): self
    {
        return new self(401, $detail, [], ['WWW-Authenticate' => 'Bearer']);
    }

    public static function forbidden(?string $detail = null): self
    {
        return new self(403, $detail);
    }

    public static function notFound(?string $detail = null): self
    {
        return new self(404, $detail);
    }

    public static function conflict(?string $detail = null): self
    {
        return new self(409, $detail);
    }

    /** @param  list<FieldError>  $errors */
    public static function validation(array $errors): self
    {
        return new self(422, 'One or more fields are invalid.', $errors);
    }

    public static function invalidField(string $field, string $code): self
    {
        return self::validation([ProblemDetails::error($field, $code)]);
    }
}
