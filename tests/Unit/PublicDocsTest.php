<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PublicDocsTest extends TestCase
{
    private static function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    public function test_the_license_is_mit(): void
    {
        $license = self::read('LICENSE');
        $this->assertStringStartsWith('MIT License', $license);
        $this->assertStringContainsString('Permission is hereby granted, free of charge', $license);
        $this->assertStringContainsString('"AS IS"', $license);
        $this->assertSame('MIT', json_decode(self::read('composer.json'), true)['license']);
    }

    public function test_the_community_files_exist_and_say_something_useful(): void
    {
        $this->assertStringContainsString('vulnerability', self::read('SECURITY.md'));
        $this->assertStringContainsString('sh scripts/check.sh', self::read('CONTRIBUTING.md'));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function decisions(): array
    {
        return [
            'layer rule' => ['0001-layer-rule.md', ['deptrac', 'Controller', 'Service', 'Repository']],
            'queue' => ['0002-queue.md', ['queue:work', 'database', 'pending', 'STALE_AFTER_SECONDS']],
            'token design' => ['0003-token-design.md', ['HS256', 'SHA-256', 'family', 'Argon2id']],
            'strict validation' => ['0004-strict-validation.md', ['StrictFormRequest', 'StrictValidator', 'unknown_field', 'U+0000']],
        ];
    }

    /**
     * @param  list<string>  $terms
     */
    #[DataProvider('decisions')]
    public function test_each_decision_is_recorded_in_an_adr(string $file, array $terms): void
    {
        $adr = self::read('docs/adr/'.$file);
        foreach (['## Status', '## Context', '## Decision', '## Consequences'] as $section) {
            $this->assertStringContainsString($section, $adr, $file);
        }
        $this->assertMatchesRegularExpression('/## Status\s+Accepted/', $adr, $file);
        foreach ($terms as $term) {
            $this->assertStringContainsString($term, $adr, "$file: $term");
        }
    }

    public function test_the_adr_claims_match_the_code(): void
    {
        $this->assertStringContainsString('STALE_AFTER_SECONDS = 300', self::read('app/Features/Export/ExportService.php'));
        $this->assertStringContainsString("'HS256'", self::read('app/Features/Auth/AuthService.php'));
        $this->assertStringContainsString('Controller: [Service]', self::read('deptrac.yaml'));
    }
}
