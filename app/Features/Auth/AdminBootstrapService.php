<?php

namespace App\Features\Auth;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/** Creates the first admin from ADMIN_EMAIL and ADMIN_PASSWORD when there are no users (annex A.7). */
class AdminBootstrapService
{
    public function __construct(private readonly AuthRepository $repository) {}

    /** @return bool true when the admin was created, false when users already existed */
    public function ensureAdmin(): bool
    {
        $email = config('reference.admin_email');
        $password = config('reference.admin_password');
        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('ADMIN_EMAIL and ADMIN_PASSWORD are required to create the initial admin.');
        }

        return $this->repository->transaction(function () use ($email, $password): bool {
            if ($this->repository->userCount() > 0) {
                return false;
            }

            // false: a concurrent bootstrap inserted the admin first, so users exist now.
            return $this->repository->insertUser(
                (string) Str::uuid(),
                $email,
                'Administrator',
                AuthService::passwordHash($password),
                'admin',
                Carbon::now()->toIso8601String(),
            );
        });
    }
}
