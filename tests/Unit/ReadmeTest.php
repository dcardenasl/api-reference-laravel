<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ReadmeTest extends TestCase
{
    private static function readme(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/README.md');
    }

    public function test_it_names_the_requirements(): void
    {
        $this->assertStringContainsString('PHP 8.5', self::readme());
        $this->assertStringContainsString('pdo_pgsql', self::readme());
        $this->assertStringContainsString('composer install', self::readme());
    }

    public function test_it_documents_every_annex_a7_variable(): void
    {
        foreach (['DATABASE_URL', 'JWT_SECRET', 'ACCESS_TOKEN_TTL_SECONDS', 'REFRESH_TOKEN_TTL_SECONDS', 'ADMIN_EMAIL', 'ADMIN_PASSWORD'] as $name) {
            $this->assertStringContainsString($name, self::readme(), $name);
        }
        $this->assertStringContainsString('900', self::readme());
        $this->assertStringContainsString('604800', self::readme());
    }

    public function test_it_gives_the_commands_to_run_the_api(): void
    {
        foreach ([
            'docker compose up --build',
            'docker compose up -d db',
            'php artisan migrate --force',
            'php -S 127.0.0.1:8080',
            'php artisan queue:work',
            '/api/v1/health',
        ] as $command) {
            $this->assertStringContainsString($command, self::readme(), $command);
        }
    }

    public function test_it_documents_the_gate_and_the_conformance_run(): void
    {
        $this->assertStringContainsString('sh scripts/check.sh', self::readme());
        $this->assertStringContainsString('sh scripts/check.sh verify', self::readme());
        $this->assertStringContainsString('sh scripts/conformance.sh', self::readme());
    }

    public function test_the_documented_credentials_match_compose(): void
    {
        $compose = (string) file_get_contents(dirname(__DIR__, 2).'/compose.yaml');
        $this->assertStringContainsString('postgresql://apireference:apireference@127.0.0.1:5432/apireference', self::readme());
        $this->assertStringContainsString('127.0.0.1:8080:8080', $compose);
        $this->assertStringContainsString('postgres:19', $compose);
        $this->assertStringContainsString('PostgreSQL 19', self::readme());
    }

    public function test_the_referenced_scripts_and_files_exist(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['scripts/check.sh', 'scripts/conformance.sh', 'compose.yaml', 'CONTRIBUTING.md', 'SECURITY.md', 'LICENSE'] as $file) {
            $this->assertFileExists($root.'/'.$file);
        }
    }

    public function test_it_is_written_in_english(): void
    {
        $readme = self::readme();
        $this->assertStringContainsString('Run it from a clean clone', $readme);
        $this->assertDoesNotMatchRegularExpression('/\b(Requisitos|Arranque|Ejecuta|Instala)\b/', $readme);
    }
}
