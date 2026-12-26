<?php

namespace App\Features\Auth;

use App\Common\ProblemException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

/**
 * Login, refresh rotation and logout (annex A.6). Access tokens are HS256 JWTs (firebase/php-jwt); refresh tokens are
 * opaque, single use, and only their SHA-256 is stored.
 */
class AuthService
{
    private ?string $dummyHash = null;

    public function __construct(private readonly AuthRepository $repository) {}

    /** @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int} */
    public function login(string $email, string $password): array
    {
        $user = $this->repository->userByEmail($email);
        // The hash is always checked, so an unknown email costs the same as a wrong password.
        $matches = password_verify($password, $user !== null ? (string) $user->password_hash : $this->dummyHash());
        if ($user === null || ! $matches || ! (bool) $user->active) {
            throw ProblemException::unauthorized();
        }

        return $this->repository->transaction(
            fn () => $this->issue($user, (string) Str::uuid(), Carbon::now()),
        );
    }

    /** @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int} */
    public function refresh(string $refreshToken): array
    {
        $now = Carbon::now();
        $outcome = $this->repository->transaction(function () use ($refreshToken, $now) {
            $row = $this->repository->lockedToken(self::hash($refreshToken));
            if ($row === null) {
                return 'invalid';
            }
            if ($row->revoked_at !== null) {
                // A used token came back: the whole family is revoked, and that must survive the 401.
                $this->repository->revokeFamily((string) $row->family_id, self::stamp($now));

                return 'reused';
            }
            $user = $this->repository->userById((string) $row->user_id);
            if (Carbon::parse((string) $row->expires_at)->lte($now)) {
                return 'invalid';
            }
            if ($user === null || ! (bool) $user->active) {
                $this->repository->revokeFamily((string) $row->family_id, self::stamp($now));

                return 'invalid';
            }
            $this->repository->revokeToken((string) $row->id, self::stamp($now));

            return $this->issue($user, (string) $row->family_id, $now);
        });

        if (! is_array($outcome)) {
            throw ProblemException::unauthorized();
        }

        return $outcome;
    }

    /** Revokes the family of the token; an unknown token is not an error. */
    public function logout(string $refreshToken): void
    {
        $row = $this->repository->token(self::hash($refreshToken));
        if ($row !== null) {
            $this->repository->revokeFamily((string) $row->family_id, self::stamp(Carbon::now()));
        }
    }

    /** @throws ProblemException 401 for a missing, malformed, tampered or expired token */
    public function authenticate(?string $accessToken): AuthenticatedUser
    {
        if ($accessToken === null || $accessToken === '') {
            throw ProblemException::unauthorized();
        }
        try {
            $claims = (array) JWT::decode($accessToken, new Key($this->secret(), 'HS256'));
        } catch (Throwable) {
            throw ProblemException::unauthorized();
        }
        $sub = $claims['sub'] ?? null;
        $role = $claims['role'] ?? null;
        if (! is_string($sub) || ! in_array($role, ['admin', 'user'], true)) {
            throw ProblemException::unauthorized();
        }

        return new AuthenticatedUser($sub, $role);
    }

    /** @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int} */
    private function issue(stdClass $user, string $familyId, Carbon $now): array
    {
        $ttl = max(1, (int) config('reference.access_token_ttl_seconds'));
        $refreshToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->repository->insertToken(
            (string) Str::uuid(),
            (string) $user->id,
            $familyId,
            self::hash($refreshToken),
            self::stamp($now->copy()->addSeconds((int) config('reference.refresh_token_ttl_seconds'))),
            self::stamp($now),
        );

        return [
            'access_token' => JWT::encode(
                ['sub' => (string) $user->id, 'role' => (string) $user->role, 'iat' => $now->getTimestamp(), 'exp' => $now->getTimestamp() + $ttl],
                $this->secret(),
                'HS256',
            ),
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
        ];
    }

    private function secret(): string
    {
        return (string) config('reference.jwt_secret');
    }

    private function dummyHash(): string
    {
        return $this->dummyHash ??= self::passwordHash(Str::random(32));
    }

    public static function passwordHash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function stamp(Carbon $time): string
    {
        return $time->toIso8601String();
    }
}
