<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class ComposeTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function compose(): array
    {
        return (array) Yaml::parseFile(dirname(__DIR__, 2).'/compose.yaml');
    }

    /** @return array<string, mixed> */
    private static function service(string $name): array
    {
        return (array) (((array) self::compose()['services'])[$name] ?? []);
    }

    public function test_it_defines_the_database_the_api_and_the_worker(): void
    {
        $this->assertSame(['db', 'api', 'worker'], array_keys((array) self::compose()['services']));
    }

    public function test_the_database_is_postgresql_19_with_the_documented_credentials_and_port(): void
    {
        $db = self::service('db');
        $this->assertSame('postgres:19', $db['image']);
        $this->assertSame(
            ['POSTGRES_DB' => 'apireference', 'POSTGRES_USER' => 'apireference', 'POSTGRES_PASSWORD' => 'apireference'],
            $db['environment'],
        );
        $this->assertContains('127.0.0.1:5432:5432', $db['ports']);
    }

    public function test_the_api_and_the_worker_connect_with_the_documented_database_url(): void
    {
        foreach (['api', 'worker'] as $name) {
            $service = self::service($name);
            $this->assertSame('postgresql://apireference:apireference@db:5432/apireference', $service['environment']['DATABASE_URL'], $name);
            $this->assertArrayHasKey('JWT_SECRET', $service['environment'], $name);
            $this->assertArrayHasKey('ADMIN_EMAIL', $service['environment'], $name);
            $this->assertArrayHasKey('ADMIN_PASSWORD', $service['environment'], $name);
            $this->assertArrayHasKey('db', $service['depends_on'], $name);
        }
    }

    private function dockerfile(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/Dockerfile');
    }

    public function test_the_services_build_from_a_dockerfile_not_an_inline_one(): void
    {
        foreach (['api', 'worker'] as $name) {
            $build = (array) self::service($name)['build'];
            $this->assertSame('Dockerfile', $build['dockerfile'], $name);
            $this->assertArrayNotHasKey('dockerfile_inline', $build, $name);
        }
        $this->assertFileExists(dirname(__DIR__, 2).'/Dockerfile');
    }

    public function test_the_api_bootstraps_the_admin_after_migrating_and_before_serving(): void
    {
        $command = (string) self::service('api')['command'];
        $migrate = strpos($command, 'artisan migrate');
        $bootstrap = strpos($command, 'artisan auth:bootstrap-admin');
        $serve = strpos($command, 'frankenphp run');
        $this->assertNotFalse($migrate);
        $this->assertNotFalse($bootstrap);
        $this->assertGreaterThan($migrate, $bootstrap);
        $this->assertGreaterThan($bootstrap, $serve);
    }

    public function test_the_api_runs_on_frankenphp_in_classic_mode_and_the_worker_runs_the_queue(): void
    {
        $api = self::service('api');
        $this->assertStringContainsString('dunglas/frankenphp', $this->dockerfile());
        $this->assertStringContainsString('frankenphp run', (string) $api['command']);
        $this->assertStringNotContainsString('octane', strtolower((string) $api['command']));
        $this->assertContains('127.0.0.1:8080:8080', $api['ports']);

        $worker = self::service('worker');
        $this->assertStringContainsString('dunglas/frankenphp', $this->dockerfile());
        $this->assertStringContainsString('queue:work', (string) $worker['command']);
        $this->assertArrayNotHasKey('ports', $worker);
    }
}
