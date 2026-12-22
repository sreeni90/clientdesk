<?php

namespace Tests\Unit;

use App\Support\EnvWriter;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;

class EnvWriterTest extends TestCase
{
    public function test_values_round_trip_through_dotenv(): void
    {
        $dir = sys_get_temp_dir().'/envwriter-'.getmypid();
        @mkdir($dir);
        $values = [
            'PLAIN' => 'abc',
            'SPACES' => 'My Site Name',
            'QUOTES' => 'pa"ss\\word',
            'DOLLAR' => 'p$ss${HOME}',
            'HASH' => 'value # not a comment',
            'EMPTY' => '',
            'TRUTH' => true,
        ];

        EnvWriter::write($dir.'/.env', $values);
        $parsed = Dotenv::parse((string) file_get_contents($dir.'/.env'));

        $this->assertSame('abc', $parsed['PLAIN']);
        $this->assertSame('My Site Name', $parsed['SPACES']);
        $this->assertSame('pa"ss\\word', $parsed['QUOTES']);
        $this->assertSame('p$ss${HOME}', $parsed['DOLLAR']);
        $this->assertSame('value # not a comment', $parsed['HASH']);
        $this->assertSame('', $parsed['EMPTY']);
        $this->assertSame('true', $parsed['TRUTH']);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($dir.'/.env')), -4));

        unlink($dir.'/.env');
        rmdir($dir);
    }

    public function test_line_breaks_and_bad_keys_are_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        EnvWriter::format(['KEY' => "a\nINJECTED=1"]);
    }

    public function test_bad_keys_are_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        EnvWriter::format(['bad key' => 'x']);
    }
}
