<?php

namespace App\Support\ClientDesk;

use InvalidArgumentException;

/**
 * Reads an uploaded contact list: UTF-8 (an optional byte order mark is
 * dropped), comma, semicolon or tab separated, first row is the header.
 */
class CsvReader
{
    public const MAX_ROWS = 500;

    public const MAX_BYTES = 2 * 1024 * 1024;

    /**
     * @return array{header: list<string>, rows: list<list<string>>}
     */
    public static function parse(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The file is larger than 2 MB.');
        }
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if (trim($bytes) === '') {
            throw new InvalidArgumentException('The file is empty.');
        }
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            throw new InvalidArgumentException('The file is not UTF-8 text. Save it as "CSV UTF-8" and upload it again.');
        }
        if (str_contains($bytes, "\0")) {
            throw new InvalidArgumentException('The file is not a text CSV file.');
        }

        $firstLine = strtok($bytes, "\r\n") ?: '';
        $delimiter = self::guessDelimiter($firstLine);

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $bytes);
        rewind($stream);

        $header = null;
        $rows = [];
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                continue; // blank line
            }
            $cells = array_map(fn ($c) => trim((string) $c), $cells);
            if ($header === null) {
                $header = $cells;

                continue;
            }
            $rows[] = $cells;
            if (count($rows) > self::MAX_ROWS) {
                fclose($stream);
                throw new InvalidArgumentException('The file has more than '.self::MAX_ROWS.' rows. Split it and import each part.');
            }
        }
        fclose($stream);

        if ($header === null || count(array_filter($header, fn ($h) => $h !== '')) === 0) {
            throw new InvalidArgumentException('The first row must name the columns.');
        }
        $names = array_map(fn ($h) => mb_strtolower($h), array_filter($header, fn ($h) => $h !== ''));
        if (count($names) !== count(array_unique($names))) {
            throw new InvalidArgumentException('Two columns in the first row have the same name.');
        }
        if ($rows === []) {
            throw new InvalidArgumentException('The file has a header but no rows.');
        }

        return ['header' => $header, 'rows' => $rows];
    }

    private static function guessDelimiter(string $line): string
    {
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
