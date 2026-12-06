<?php

namespace App\Support;

use App\Models\Setting;

final class Branding
{
    /** @return array{logo: string|null, color: string|null, on_color: string|null} */
    public static function current(): array
    {
        $logo = Setting::read('logo_path');
        $color = Setting::read('primary_color');

        return [
            'logo' => $logo === null ? null : '/storage/'.$logo,
            'color' => $color,
            'on_color' => $color === null ? null : self::textOn($color),
        ];
    }

    /** Black or white, whichever has more contrast on `#rrggbb` (WCAG relative luminance). */
    public static function textOn(string $hex): string
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return $luminance > 0.179 ? '#000000' : '#ffffff';
    }
}
