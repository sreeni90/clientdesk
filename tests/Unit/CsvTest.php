<?php

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public static function formulas(): array
    {
        return [['=1+1'], ['+1'], ['-1'], ['@SUM(A1)'], ["\t=1"], [' =1'], ["\r=1"], ["\n=1"]];
    }

    #[DataProvider('formulas')]
    public function test_formula_like_values_are_prefixed(string $value): void
    {
        $this->assertSame("'".$value, Csv::neutralize($value));
    }

    public function test_ordinary_values_are_unchanged(): void
    {
        foreach (['hello', '12', 'a=b', 'user@example.com', '', '3-4'] as $value) {
            $this->assertSame($value, Csv::neutralize($value));
        }
    }

    public function test_quoting_handles_commas_quotes_and_newlines(): void
    {
        $csv = Csv::toString(['a', 'b'], [['x,y', "say \"hi\"\nthere"]]);
        $this->assertSame("a,b\n\"x,y\",\"say \"\"hi\"\"\nthere\"\n", $csv);
    }
}
