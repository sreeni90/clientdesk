<?php

namespace Tests\Unit;

use App\Support\ClientDesk\CsvReader;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CsvReaderTest extends TestCase
{
    public function test_it_reads_quoted_cells_and_skips_blank_lines(): void
    {
        $parsed = CsvReader::parse("Name,Email,Notes\r\n\"Example, Avery\",avery@example.com,\"Line one\nline two\"\r\n\r\nBlake,blake@example.com,\n");

        $this->assertSame(['Name', 'Email', 'Notes'], $parsed['header']);
        $this->assertCount(2, $parsed['rows']);
        $this->assertSame('Example, Avery', $parsed['rows'][0][0]);
        $this->assertSame("Line one\nline two", $parsed['rows'][0][2]);
    }

    public function test_it_guesses_semicolon_and_tab_separators(): void
    {
        $this->assertSame(['a', 'b'], CsvReader::parse("a;b\n1;2\n")['header']);
        $this->assertSame(['a', 'b'], CsvReader::parse("a\tb\n1\t2\n")['header']);
    }

    public function test_it_refuses_files_it_cannot_trust(): void
    {
        foreach (['', "\xFF\xFE\x00n\x00a", "name,email\n", "Name,name\nA,B\n", ",,\nA,B\n"] as $bytes) {
            try {
                CsvReader::parse($bytes);
                $this->fail('Accepted '.bin2hex($bytes));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
