<?php

namespace App\Support;

/**
 * CSV output that quotes properly and neutralizes spreadsheet formulas.
 */
class Csv
{
    /**
     * Prefix a value that a spreadsheet would treat as a formula. Leading
     * whitespace and control characters are considered too.
     */
    public static function neutralize(mixed $value): string
    {
        $value = (string) $value;

        if ($value !== '' && preg_match('/^[\s\x00-\x1f]*[=+\-@\t\r]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  iterable<array<int, mixed>>  $rows
     * @return resource
     */
    public static function toStream(array $header, iterable $rows)
    {
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, array_map([self::class, 'neutralize'], $header), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map([self::class, 'neutralize'], $row), ',', '"', '');
        }
        rewind($stream);

        return $stream;
    }

    public static function toString(array $header, iterable $rows): string
    {
        return stream_get_contents(self::toStream($header, $rows));
    }
}
