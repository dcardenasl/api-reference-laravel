<?php

namespace App\Features\Audit;

use App\Common\ListQuery;
use App\Common\ProblemDetails;
use App\Common\ProblemException;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use stdClass;

/**
 * The audit trail (annex A.4 and A.6). Other features call `recordCreate`, `recordUpdate` and `recordDelete` from
 * inside the transaction of their write, so the entry commits or rolls back with it. A password never reaches the log.
 *
 * @phpstan-import-type FieldError from ProblemException
 */
class AuditService
{
    public const ACTIONS = ['create', 'update', 'delete'];

    public const ENTITY_TYPES = ['user', 'category', 'product'];

    private const STORED = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private readonly AuditRepository $repository) {}

    /** @param  array<string, mixed>  $after  the fields of the created resource */
    public function recordCreate(?string $actorId, string $entityType, string $entityId, array $after): void
    {
        $this->record($actorId, 'create', $entityType, $entityId, null, $after);
    }

    /**
     * Keeps only the fields that changed, with the same keys in both sides.
     *
     * @param  array<string, mixed>  $before  the fields before the write
     * @param  array<string, mixed>  $after  the fields after the write
     */
    public function recordUpdate(?string $actorId, string $entityType, string $entityId, array $before, array $after): void
    {
        $before = self::withoutSecrets($before);
        $after = self::withoutSecrets($after);
        $changedBefore = [];
        $changedAfter = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if (array_key_exists($field, $before) !== array_key_exists($field, $after) || $old !== $new) {
                // A field absent on one side is recorded as null there.
                $changedBefore[$field] = $old;
                $changedAfter[$field] = $new;
            }
        }
        $this->record($actorId, 'update', $entityType, $entityId, $changedBefore, $changedAfter);
    }

    /** @param  array<string, mixed>  $before  the fields of the deleted resource */
    public function recordDelete(?string $actorId, string $entityType, string $entityId, array $before): void
    {
        $this->record($actorId, 'delete', $entityType, $entityId, $before, null);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     *
     * @throws LogicException when the caller has no open transaction
     */
    private function record(?string $actorId, string $action, string $entityType, string $entityId, ?array $before, ?array $after): void
    {
        if (! in_array($action, self::ACTIONS, true) || ! in_array($entityType, self::ENTITY_TYPES, true)) {
            throw new LogicException("Cannot audit {$action} of {$entityType}.");
        }
        if (! $this->repository->inTransaction()) {
            throw new LogicException('An audit entry is written inside the transaction of the write it records.');
        }
        $changes = json_encode([
            'before' => $before === null ? null : (object) self::withoutSecrets($before),
            'after' => $after === null ? null : (object) self::withoutSecrets($after),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->repository->insert(
            (string) Str::uuid(),
            Carbon::now('UTC')->format(self::STORED),
            $actorId,
            $action,
            $entityType,
            $entityId,
            $changes,
        );
    }

    /**
     * @param  array<string, mixed>  $query  the query string of the request
     * @return array<string, mixed>
     *
     * @throws ProblemException 422 with an error for each invalid parameter
     */
    public function list(array $query, string $path): array
    {
        $errors = [];
        $list = null;
        try {
            $list = ListQuery::parse($query, ['occurred_at'], '-occurred_at');
        } catch (ProblemException $e) {
            $errors = $e->errors;
        }

        $equals = [];
        foreach (['entity_type' => self::ENTITY_TYPES, 'action' => self::ACTIONS] as $name => $allowed) {
            if (array_key_exists($name, $query)) {
                $value = $query[$name];
                if (is_string($value) && in_array($value, $allowed, true)) {
                    $equals[$name] = $value;
                } else {
                    $errors[] = ProblemDetails::error($name, 'invalid_value');
                }
            }
        }
        foreach (['entity_id', 'actor_id'] as $name) {
            if (array_key_exists($name, $query)) {
                $value = $query[$name];
                if (is_string($value) && Str::isUuid($value)) {
                    $equals[$name] = strtolower($value);
                } else {
                    $errors[] = ProblemDetails::error($name, 'invalid_format');
                }
            }
        }
        $bounds = [];
        foreach (['from', 'to'] as $name) {
            $bounds[$name] = null;
            if (array_key_exists($name, $query)) {
                $instant = is_string($query[$name]) ? self::instant($query[$name]) : null;
                if ($instant === null) {
                    $errors[] = ProblemDetails::error($name, 'invalid_format');
                } else {
                    $bounds[$name] = $instant;
                }
            }
        }
        if ($errors !== [] || $list === null) {
            throw ProblemException::validation($errors);
        }

        [$rows, $total] = $this->repository->search($equals, $bounds['from'], $bounds['to'], $list);

        return $list->envelope(array_map(self::present(...), $rows), $total, $path);
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        $row = Str::isUuid($id) ? $this->repository->find(strtolower($id)) : null;
        if ($row === null) {
            throw ProblemException::notFound();
        }

        return self::present($row);
    }

    /** @return array<string, mixed> */
    private static function present(stdClass $row): array
    {
        /** @var object{before: object|null, after: object|null} $changes */
        $changes = json_decode((string) $row->changes, false, 512, JSON_THROW_ON_ERROR);

        return [
            'id' => (string) $row->id,
            'occurred_at' => Carbon::parse((string) $row->occurred_at, 'UTC')->utc()->format('Y-m-d\TH:i:s\Z'),
            'actor_id' => $row->actor_id === null ? null : (string) $row->actor_id,
            'action' => (string) $row->action,
            'entity_type' => (string) $row->entity_type,
            'entity_id' => (string) $row->entity_id,
            'changes' => ['before' => $changes->before, 'after' => $changes->after],
        ];
    }

    /** An RFC 3339 instant as the UTC text the table is compared with; null if it is not one. */
    private static function instant(string $text): ?string
    {
        foreach (['Y-m-d\TH:i:sp', 'Y-m-d\TH:i:s.up'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $text);
            $problems = DateTimeImmutable::getLastErrors();
            if ($parsed !== false && ($problems === false || ($problems['warning_count'] === 0 && $problems['error_count'] === 0))) {
                return $parsed->setTimezone(new DateTimeZone('UTC'))->format(self::STORED);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function withoutSecrets(array $fields): array
    {
        return array_filter($fields, fn (string|int $name) => ! str_contains(strtolower((string) $name), 'password'), ARRAY_FILTER_USE_KEY);
    }
}
