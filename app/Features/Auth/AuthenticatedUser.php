<?php

namespace App\Features\Auth;

/** Who a valid access token speaks for. */
final readonly class AuthenticatedUser
{
    public function __construct(public string $id, public string $role) {}

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
