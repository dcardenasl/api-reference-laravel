<?php

namespace App\Common;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Throwable;

/**
 * Builds every error response of the API as application/problem+json (RFC 9457, annex A.2).
 *
 * @phpstan-import-type FieldError from ProblemException
 */
final class ProblemDetails
{
    public const TYPE_PREFIX = 'urn:api-reference:problem:';

    /** @var array<int, string> */
    private const SLUGS = [
        400 => 'bad-request',
        401 => 'unauthorized',
        403 => 'forbidden',
        404 => 'not-found',
        405 => 'method-not-allowed',
        409 => 'conflict',
        422 => 'validation-error',
        500 => 'internal-error',
    ];

    /** @var array<int, string> */
    private const TITLES = [
        400 => 'Bad request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not found',
        405 => 'Method not allowed',
        409 => 'Conflict',
        422 => 'Validation failed',
        500 => 'Internal server error',
    ];

    private const MESSAGES = [
        'required' => 'This field is required.',
        'invalid_format' => 'Has an invalid type or format.',
        'too_short' => 'Is too short.',
        'too_long' => 'Is too long.',
        'out_of_range' => 'Is out of range.',
        'invalid_value' => 'Is not an allowed value.',
        'unknown_reference' => 'Refers to something that does not exist.',
        'unknown_field' => 'Is not a known field.',
    ];

    /** @return FieldError */
    public static function error(string $field, string $code): array
    {
        return ['field' => $field, 'code' => $code, 'message' => self::MESSAGES[$code] ?? 'Is invalid.'];
    }

    /**
     * @param  list<FieldError>  $errors  only used with 422
     * @param  array<string, string>  $headers
     */
    public static function response(int $status, ?string $detail = null, array $errors = [], array $headers = []): JsonResponse
    {
        $body = [
            'type' => self::TYPE_PREFIX.(self::SLUGS[$status] ?? self::slugFor($status)),
            'title' => self::TITLES[$status] ?? (Response::$statusTexts[$status] ?? 'Error'),
            'status' => $status,
        ];
        if ($detail !== null) {
            $body['detail'] = $detail;
        }
        if ($status === 422) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, $headers + ['Content-Type' => 'application/problem+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Maps any throwable to its problem response; nothing internal is ever included in a 500. */
    public static function fromThrowable(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ProblemException => self::response($e->status, $e->detail, $e->errors, $e->headers),
            $e instanceof ValidationException => self::response(422, 'One or more fields are invalid.', ValidationErrors::fromValidator($e->validator)),
            $e instanceof AuthenticationException => self::response(401, null, [], ['WWW-Authenticate' => 'Bearer']),
            $e instanceof AuthorizationException => self::response(403),
            $e instanceof ModelNotFoundException => self::response(404),
            $e instanceof MethodNotAllowedHttpException => self::response(405, null, [], array_filter($e->getHeaders(), is_string(...))),
            $e instanceof RequestExceptionInterface, $e instanceof BadRequestException => self::response(400),
            $e instanceof HttpExceptionInterface => self::fromHttpStatus($e->getStatusCode(), $e->getHeaders()),
            default => self::response(500),
        };
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private static function fromHttpStatus(int $status, array $headers): JsonResponse
    {
        if ($status < 400 || $status >= 500) {
            return self::response(500);
        }
        $kept = [];
        foreach ($headers as $name => $value) {
            if (is_string($value) && in_array(strtolower($name), ['allow', 'www-authenticate'], true)) {
                $kept[$name] = $value;
            }
        }

        return self::response($status, null, [], $kept);
    }

    private static function slugFor(int $status): string
    {
        $text = Response::$statusTexts[$status] ?? ($status >= 500 ? 'internal error' : 'bad request');

        return strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $text), '-'));
    }
}
