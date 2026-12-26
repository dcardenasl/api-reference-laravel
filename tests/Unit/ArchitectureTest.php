<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Between features only the service and the types it exposes may be used. Deptrac checks the direction of the layers;
 * this checks the boundary between features.
 */
class ArchitectureTest extends TestCase
{
    public function test_a_feature_does_not_reach_into_the_internals_of_another(): void
    {
        $violations = [];
        $root = dirname(__DIR__, 2).'/app/Features';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $feature = explode('/', substr($file->getPathname(), strlen($root) + 1))[0];
            preg_match_all('/App\\\\Features\\\\(\w+)\\\\(\w*(?:Repository|Model|Controller))\b/', (string) file_get_contents($file->getPathname()), $uses, PREG_SET_ORDER);
            foreach ($uses as [$used, $other]) {
                if ($other !== $feature) {
                    $violations[] = "{$file->getFilename()} uses {$used}";
                }
            }
        }

        $this->assertSame([], $violations);
    }
}
