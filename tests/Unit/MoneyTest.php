<?php

namespace Tests\Unit;

use App\Support\ClientDesk\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_amounts_parse_to_minor_units_without_floats(): void
    {
        $this->assertSame(0, Money::parse('', 'USD'));
        $this->assertSame(50000, Money::parse('500', 'USD'));
        $this->assertSame(125050, Money::parse('1,250.50', 'USD'));
        $this->assertSame(125005, Money::parse('1 250.05', 'EUR'));
        $this->assertSame(10, Money::parse('0.1', 'USD'));
        $this->assertSame(1500, Money::parse('1500', 'JPY'));
        $this->assertSame(29, Money::parse('0.29', 'USD')); // 0.29 * 100 is 28.999… as a float
    }

    public function test_bad_amounts_are_refused(): void
    {
        foreach (['-1', '1.234', '1e3', 'abc', '1.5'] as $i => $bad) {
            try {
                Money::parse($bad, $i === 4 ? 'JPY' : 'USD');
                $this->fail("Accepted $bad");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_amounts_format_back(): void
    {
        $this->assertSame('1,250.50', Money::format(125050, 'USD'));
        $this->assertSame('0.05', Money::format(5, 'USD'));
        $this->assertSame('1,500', Money::format(1500, 'JPY'));
        $this->assertSame('1250.50', Money::input(125050, 'USD'));
        $this->assertSame('INR 400.00', Money::display(40000, 'INR'));
    }
}
