<?php

namespace App\Common;

use RuntimeException;

/** Checks of the configuration that must stop the application from starting. */
final class StartupCheck
{
    public const int JWT_SECRET_MIN_LENGTH = 32;

    public static function assertJwtSecret(mixed $secret): void
    {
        if (! is_string($secret) || strlen($secret) < self::JWT_SECRET_MIN_LENGTH) {
            throw new RuntimeException('JWT_SECRET must have at least '.self::JWT_SECRET_MIN_LENGTH.' characters');
        }
    }
}
