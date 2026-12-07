<?php

namespace App\Support;

use App\Enums\Currency;
use InvalidArgumentException;

/** Between "1250.50" in a form and 125050 in the database, without floats. */
final class Money
{
    public const PATTERN = '/^\d{1,9}(\.\d{1,2})?$/D';

    public static function toMinor(string $amount): int
    {
        if (preg_match(self::PATTERN, $amount) !== 1) {
            throw new InvalidArgumentException("Not an amount: {$amount}");
        }
        [$whole, $fraction] = explode('.', $amount) + [1 => ''];

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function toDecimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** For mail and PDF, where a font may lack the symbol: "BDT 1,250.50". */
    public static function format(int $minor, Currency $currency): string
    {
        $whole = $currency->value.' '.number_format(intdiv($minor, 100));

        return $currency->step() === 100 && $minor % 100 === 0 ? $whole : $whole.'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
