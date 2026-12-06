<?php

namespace App\Support;

/** An international phone number, split after its country calling code. */
final readonly class PhoneNumber
{
    /** ITU calling codes of one and two digits; all others have three. */
    private const SHORT = '1 7 20 27 30 31 32 33 34 36 39 40 41 43 44 45 46 47 48 49 51 52 53 54 55 56 57 58 60 61 62 63 64 65 66 81 82 84 86 90 91 92 93 94 95 98';

    private function __construct(public string $countryCode, public string $number) {}

    /** Null when it does not start with + and a country code. */
    public static function parse(string $phone): ?self
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (! str_starts_with(trim($phone), '+') || strlen((string) $digits) < 8 || strlen((string) $digits) > 15 || $digits[0] === '0') {
            return null;
        }
        $length = 3;
        foreach ([1, 2] as $try) {
            if (in_array(substr($digits, 0, $try), explode(' ', self::SHORT), true)) {
                $length = $try;
                break;
            }
        }

        // People often write the 0 of a local number too: +880 (0)1700.
        return new self(substr($digits, 0, $length), $length === 2 && str_starts_with($digits, '39') ? substr($digits, $length) : ltrim(substr($digits, $length), '0'));
    }
}
