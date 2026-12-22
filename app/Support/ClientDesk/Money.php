<?php

namespace App\Support\ClientDesk;

use InvalidArgumentException;

/**
 * Amounts are stored as whole minor units (cents, paise) and never pass
 * through floating point. One currency per workspace pipeline.
 */
class Money
{
    /** ISO 4217 codes offered in the pipeline settings, with their minor-unit digits. */
    public const CURRENCIES = [
        'USD' => 2, 'EUR' => 2, 'GBP' => 2, 'INR' => 2, 'AUD' => 2, 'CAD' => 2, 'NZD' => 2,
        'SGD' => 2, 'AED' => 2, 'CHF' => 2, 'SEK' => 2, 'NOK' => 2, 'DKK' => 2, 'ZAR' => 2,
        'BRL' => 2, 'MXN' => 2, 'JPY' => 0, 'KRW' => 0,
    ];

    /** Largest amount accepted in a form, in major units: keeps sums well inside 64 bits. */
    public const MAX_MAJOR = 1_000_000_000_000;

    public static function digits(string $currency): int
    {
        return self::CURRENCIES[$currency] ?? 2;
    }

    /**
     * Parse "1,234.50" into minor units. Thousands separators (commas,
     * spaces) are ignored; at most the currency's decimal digits are allowed.
     */
    public static function parse(string $input, string $currency): int
    {
        $digits = self::digits($currency);
        $clean = str_replace([',', ' ', "\u{00A0}"], '', trim($input));

        if ($clean === '') {
            return 0;
        }

        $pattern = $digits > 0 ? '/^(\d{1,13})(?:\.(\d{1,'.$digits.'}))?$/' : '/^(\d{1,13})$/';
        if (! preg_match($pattern, $clean, $m)) {
            throw new InvalidArgumentException('Enter an amount like 1250'.($digits ? ' or 1250.50' : '').'.');
        }

        $major = (int) $m[1];
        if ($major > self::MAX_MAJOR) {
            throw new InvalidArgumentException('That amount is too large.');
        }

        $minor = str_pad($m[2] ?? '', $digits, '0');

        return $major * (10 ** $digits) + (int) ($minor === '' ? 0 : $minor);
    }

    /** "1,234.50" for forms and tables; the currency code is shown beside it. */
    public static function format(int $minor, string $currency): string
    {
        $digits = self::digits($currency);
        $unit = 10 ** $digits;
        $major = number_format(intdiv($minor, $unit));

        return $digits > 0 ? $major.'.'.str_pad((string) ($minor % $unit), $digits, '0', STR_PAD_LEFT) : $major;
    }

    /** The plain value for an input field: no thousands separators. */
    public static function input(int $minor, string $currency): string
    {
        return str_replace(',', '', self::format($minor, $currency));
    }

    public static function display(int $minor, string $currency): string
    {
        return $currency.' '.self::format($minor, $currency);
    }
}
