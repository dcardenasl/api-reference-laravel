<?php

namespace Tests\Unit\Common;

use App\Common\ListQuery;
use App\Common\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContractRulesTest extends TestCase
{
    /**
     * Every list endpoint parses its query with these sortable sets.
     *
     * @return array<string, array{list<string>}>
     */
    public static function lists(): array
    {
        return [
            'categories' => [['name', 'created_at']],
            'users' => [['email', 'name', 'created_at']],
            'products' => [['name', 'created_at']],
            'audit' => [['occurred_at']],
        ];
    }

    /** @param list<string> $sortable */
    #[DataProvider('lists')]
    public function test_q_of_200_code_points_is_accepted(array $sortable): void
    {
        $this->assertSame(str_repeat('á', 200), ListQuery::parse(['q' => str_repeat('á', 200)], $sortable)->q);
    }

    /** @param list<string> $sortable */
    #[DataProvider('lists')]
    public function test_q_longer_than_200_code_points_is_too_long(array $sortable): void
    {
        foreach ([str_repeat('a', 201), str_repeat('á', 201), str_repeat('😀', 201)] as $q) {
            try {
                ListQuery::parse(['q' => $q], $sortable);
                $this->fail('Expected a 422');
            } catch (ProblemException $e) {
                $this->assertSame(422, $e->status);
                $this->assertSame('q', $e->errors[0]['field']);
                $this->assertSame('too_long', $e->errors[0]['code']);
            }
        }
    }
}
