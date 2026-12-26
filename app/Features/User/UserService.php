<?php

namespace App\Features\User;

use App\Common\ListQuery;
use App\Common\ProblemDetails;
use App\Common\ProblemException;
use App\Features\Audit\AuditService;
use App\Features\Auth\AuthService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;

/**
 * User management and the own profile (annex A.6). Every write runs in one transaction with its audit entry.
 * An operation that can remove an active admin first locks all the admin rows in id order and then the target row,
 * so two concurrent demotions queue up instead of both seeing the other admin as still active.
 *
 * @phpstan-import-type FieldError from ProblemException
 */
class UserService
{
    public function __construct(
        private readonly UserRepository $repository,
        private readonly AuditService $audit,
    ) {}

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
            $list = ListQuery::parse($query, ['email', 'name', 'created_at'], '-created_at');
        } catch (ProblemException $e) {
            $errors = $e->errors;
        }
        $equals = [];
        if (array_key_exists('role', $query)) {
            if (is_string($query['role']) && in_array($query['role'], ['admin', 'user'], true)) {
                $equals['role'] = $query['role'];
            } else {
                $errors[] = ProblemDetails::error('role', 'invalid_value');
            }
        }
        $active = null;
        if (array_key_exists('active', $query)) {
            if (in_array($query['active'], ['true', 'false'], true)) {
                $active = $query['active'] === 'true';
            } else {
                $errors[] = ProblemDetails::error('active', 'invalid_value');
            }
        }
        if ($errors !== [] || $list === null) {
            throw ProblemException::validation($errors);
        }

        [$rows, $total] = $this->repository->search($equals, $active, $list);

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

    /**
     * @param  array<string, mixed>  $input  email, name, password and optionally role
     * @return array<string, mixed>
     *
     * @throws ProblemException 409 when the email is taken
     */
    public function create(string $actorId, array $input): array
    {
        $id = (string) Str::uuid();
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($actorId, $input, $id, $now): array {
            $email = strtolower((string) $input['email']);
            if ($this->repository->emailTaken($email)
                || ! $this->repository->insert($id, $email, trim((string) $input['name']), AuthService::passwordHash((string) $input['password']), (string) ($input['role'] ?? 'user'), true, $now)) {
                throw ProblemException::conflict('The email is already in use.');
            }
            $created = self::present($this->row($id));
            $this->audit->recordCreate($actorId, 'user', $id, $created);

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $input  any of email, name, role, active, password
     * @return array<string, mixed>
     *
     * @throws ProblemException 404, or 409 for the own account, a taken email or the last active admin
     */
    public function update(string $actorId, string $id, array $input): array
    {
        if (! Str::isUuid($id)) {
            throw ProblemException::notFound();
        }
        $id = strtolower($id);
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($actorId, $id, $input, $now): array {
            [$row, $admins] = $this->lockTarget($id, array_key_exists('role', $input) || array_key_exists('active', $input));
            if ($id === $actorId && (($input['role'] ?? null) === 'user' || ($input['active'] ?? null) === false)) {
                throw ProblemException::conflict('An admin cannot demote or deactivate their own account.');
            }
            $before = self::present($row);

            $values = [];
            if (array_key_exists('email', $input)) {
                $email = strtolower((string) $input['email']);
                if ($this->repository->emailTaken($email, $id)) {
                    throw ProblemException::conflict('The email is already in use.');
                }
                $values['email'] = $email;
            }
            if (array_key_exists('name', $input)) {
                $values['name'] = trim((string) $input['name']);
            }
            if (array_key_exists('role', $input)) {
                $values['role'] = (string) $input['role'];
            }
            if (array_key_exists('active', $input)) {
                $values['active'] = (bool) $input['active'];
            }
            if (array_key_exists('password', $input)) {
                $values['password_hash'] = AuthService::passwordHash((string) $input['password']);
            }

            $wasActiveAdmin = (string) $row->role === 'admin' && (bool) $row->active;
            $staysActiveAdmin = ($values['role'] ?? (string) $row->role) === 'admin' && ($values['active'] ?? (bool) $row->active);
            if ($wasActiveAdmin && ! $staysActiveAdmin) {
                $this->assertAnotherActiveAdmin($admins, $id);
            }

            $values['updated_at'] = $now;
            if (! $this->repository->update($id, $values)) {
                throw ProblemException::conflict('The email is already in use.');
            }
            if (($values['active'] ?? true) === false || array_key_exists('password_hash', $values)) {
                $this->repository->revokeTokens($id, $now);
            }
            $after = self::present($this->row($id));
            $this->audit->recordUpdate($actorId, 'user', $id, $before, $after);

            return $after;
        });
    }

    /** @throws ProblemException 404, or 409 for the own account or the last active admin */
    public function delete(string $actorId, string $id): void
    {
        if (! Str::isUuid($id)) {
            throw ProblemException::notFound();
        }
        $id = strtolower($id);

        $this->repository->transaction(function () use ($actorId, $id): void {
            [$row, $admins] = $this->lockTarget($id, true);
            if ($id === $actorId) {
                throw ProblemException::conflict('An admin cannot delete their own account.');
            }
            if ((string) $row->role === 'admin' && (bool) $row->active) {
                $this->assertAnotherActiveAdmin($admins, $id);
            }
            $this->repository->revokeTokens($id, self::stamp(Carbon::now()));
            $this->repository->delete($id);
            $this->audit->recordDelete($actorId, 'user', $id, self::present($row));
        });
    }

    /** @return array<string, mixed> */
    public function me(string $userId): array
    {
        $row = $this->repository->find($userId);
        if ($row === null) {
            throw ProblemException::unauthorized();
        }

        return self::present($row);
    }

    /**
     * @param  array<string, mixed>  $input  any of name, current_password, new_password
     * @return array<string, mixed>
     *
     * @throws ProblemException 422 when only one password is sent or the current one is wrong
     */
    public function updateMe(string $userId, array $input): array
    {
        $now = self::stamp(Carbon::now());

        return $this->repository->transaction(function () use ($userId, $input, $now): array {
            $row = $this->repository->lockedUser($userId) ?? throw ProblemException::unauthorized();
            $values = [];
            if (array_key_exists('name', $input)) {
                $values['name'] = trim((string) $input['name']);
            }
            $errors = [];
            if (array_key_exists('current_password', $input) || array_key_exists('new_password', $input)) {
                foreach (['current_password', 'new_password'] as $field) {
                    if (! array_key_exists($field, $input)) {
                        $errors[] = ProblemDetails::error($field, 'required');
                    }
                }
                if ($errors === []) {
                    if (! password_verify((string) $input['current_password'], (string) $row->password_hash)) {
                        $errors[] = ProblemDetails::error('current_password', 'invalid_value');
                    } else {
                        $values['password_hash'] = AuthService::passwordHash((string) $input['new_password']);
                    }
                }
            }
            if ($errors !== []) {
                throw ProblemException::validation($errors);
            }

            $before = self::present($row);
            $values['updated_at'] = $now;
            $this->repository->update($userId, $values);
            if (array_key_exists('password_hash', $values)) {
                $this->repository->revokeTokens($userId, $now);
            }
            $after = self::present($this->row($userId));
            $this->audit->recordUpdate($userId, 'user', $userId, $before, $after);

            return $after;
        });
    }

    /**
     * Locks the admin rows (when the write can remove an admin) and then the target; both in this order everywhere.
     *
     * @return array{0: stdClass, 1: list<stdClass>} the target and the locked admin rows
     *
     * @throws ProblemException 404 when the user does not exist
     */
    private function lockTarget(string $id, bool $mayRemoveAdmin): array
    {
        $admins = $mayRemoveAdmin ? $this->repository->lockedAdmins() : [];

        return [$this->repository->lockedUser($id) ?? throw ProblemException::notFound(), $admins];
    }

    /**
     * @param  list<stdClass>  $admins  the locked admin rows
     *
     * @throws ProblemException 409 when the target is the only active admin
     */
    private function assertAnotherActiveAdmin(array $admins, string $targetId): void
    {
        foreach ($admins as $admin) {
            if ((string) $admin->id !== $targetId && (bool) $admin->active) {
                return;
            }
        }
        throw ProblemException::conflict('There must be at least one active admin.');
    }

    private function row(string $id): stdClass
    {
        return $this->repository->find($id) ?? throw ProblemException::notFound();
    }

    /** @return array<string, mixed> */
    private static function present(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'email' => (string) $row->email,
            'name' => (string) $row->name,
            'role' => (string) $row->role,
            'active' => (bool) $row->active,
            'created_at' => self::stamp(Carbon::parse((string) $row->created_at)),
            'updated_at' => self::stamp(Carbon::parse((string) $row->updated_at)),
        ];
    }

    private static function stamp(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
