<?php

namespace App\Features\Export;

/**
 * CSV text for the product export (RFC 4180 and annex A.6): CRLF line ends, fields with a comma, a quote or a line
 * break between double quotes with the quotes doubled. A text value that a spreadsheet would run as a formula (it
 * starts with = + - @ tab or CR) gets a single quote in front.
 */
final class Csv
{
    public const EOL = "\r\n";

    private const FORMULA_START = ['=', '+', '-', '@', "\t", "\r"];

    /** @param  list<string|int|float|bool|null>  $fields */
    public static function row(array $fields): string
    {
        return implode(',', array_map(self::field(...), $fields)).self::EOL;
    }

    /** A text column: the formula guard first, then the quoting. */
    public static function text(?string $value): string
    {
        return self::field(self::guard((string) $value));
    }

    /** @param  string|int|float|bool|null  $value */
    public static function field(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };
        if (strpbrk($text, ",\"\r\n") === false) {
            return $text;
        }

        return '"'.str_replace('"', '""', $text).'"';
    }

    public static function guard(string $value): string
    {
        return $value !== '' && in_array($value[0], self::FORMULA_START, true) ? "'".$value : $value;
    }
}
