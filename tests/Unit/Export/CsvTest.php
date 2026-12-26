<?php

namespace Tests\Unit\Export;

use App\Features\Export\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public function test_a_row_ends_with_crlf_and_plain_fields_are_not_quoted(): void
    {
        $this->assertSame("a,1,true,\r\n", Csv::row(['a', 1, true, null]));
    }

    public function test_fields_with_a_comma_a_quote_or_a_line_break_are_quoted_and_quotes_doubled(): void
    {
        $this->assertSame('"a,b"', Csv::field('a,b'));
        $this->assertSame('"say ""hi"""', Csv::field('say "hi"'));
        $this->assertSame("\"one\ntwo\"", Csv::field("one\ntwo"));
        $this->assertSame("\"one\r\ntwo\"", Csv::field("one\r\ntwo"));
    }

    public function test_non_ascii_text_is_kept_as_utf8_without_a_bom(): void
    {
        $this->assertSame('café ñ 日本', Csv::field('café ñ 日本'));
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", Csv::row(['id']));
    }

    /** @return array<string, array{string, string}> */
    public static function formulas(): array
    {
        return [
            'equals' => ['=1+1', "'=1+1"],
            'plus' => ['+1', "'+1"],
            'minus' => ['-1', "'-1"],
            'at' => ['@SUM(A1)', "'@SUM(A1)"],
            'tab' => ["\tx", "'\tx"],
            'carriage return' => ["\rx", "\"'\rx\""],
            'already a quote' => ["'=1", "'=1"],
            'not at the start' => ['a=1', 'a=1'],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('formulas')]
    public function test_a_text_value_that_starts_like_a_formula_gets_a_single_quote(string $value, string $expected): void
    {
        $this->assertSame($expected, Csv::text($value));
    }

    public function test_the_guard_runs_before_the_quoting(): void
    {
        $this->assertSame('"\'=A,B"', Csv::text('=A,B'));
        $this->assertSame('', Csv::text(null));
    }
}
