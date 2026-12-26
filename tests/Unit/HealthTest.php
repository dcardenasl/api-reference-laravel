<?php

namespace Tests\Unit;

use App\Common\StartupCheck;
use App\Providers\AppServiceProvider;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_answers_ok_without_a_token(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_a_jwt_secret_under_32_characters_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        StartupCheck::assertJwtSecret(str_repeat('a', 31));
    }

    public function test_a_missing_jwt_secret_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        StartupCheck::assertJwtSecret(null);
    }

    public function test_a_jwt_secret_of_32_characters_is_accepted(): void
    {
        StartupCheck::assertJwtSecret(str_repeat('a', 32));
        $this->addToAssertionCount(1);
    }

    public function test_the_application_does_not_boot_with_a_short_jwt_secret(): void
    {
        config(['reference.jwt_secret' => 'short']);
        $this->expectException(RuntimeException::class);
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_settings_come_from_the_annex_variables_with_their_defaults(): void
    {
        $this->assertSame(900, config('reference.access_token_ttl_seconds'));
        $this->assertSame(604800, config('reference.refresh_token_ttl_seconds'));
        $this->assertSame('admin@example.com', config('reference.admin_email'));
        $this->assertSame('admin-password-123', config('reference.admin_password'));
        $this->assertSame('test-secret-test-secret-test-secret-0123', config('reference.jwt_secret'));
    }

    public function test_configured_annex_variables_are_loaded_into_the_settings(): void
    {
        $variables = [
            'JWT_SECRET' => 'configured-secret-configured-secret-99',
            'ACCESS_TOKEN_TTL_SECONDS' => '111',
            'REFRESH_TOKEN_TTL_SECONDS' => '222',
            'ADMIN_EMAIL' => 'configured@example.org',
            'ADMIN_PASSWORD' => 'configured-password-456',
        ];
        $previous = [];
        foreach ($variables as $name => $value) {
            $previous[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv("{$name}={$value}");
        }

        try {
            $settings = require app_path('Common/reference.php');
        } finally {
            foreach ($previous as $name => [$env, $server, $process]) {
                $env === null ? $this->unsetVariable($_ENV, $name) : $_ENV[$name] = $env;
                $server === null ? $this->unsetVariable($_SERVER, $name) : $_SERVER[$name] = $server;
                putenv($process === false ? $name : "{$name}={$process}");
            }
        }

        $this->assertSame([
            'jwt_secret' => 'configured-secret-configured-secret-99',
            'access_token_ttl_seconds' => 111,
            'refresh_token_ttl_seconds' => 222,
            'admin_email' => 'configured@example.org',
            'admin_password' => 'configured-password-456',
        ], $settings);
    }

    /** @param array<string, mixed> $bag */
    private function unsetVariable(array &$bag, string $name): void
    {
        unset($bag[$name]);
    }
}
