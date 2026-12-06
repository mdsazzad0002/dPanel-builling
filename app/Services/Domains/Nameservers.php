<?php

namespace App\Services\Domains;

use App\Models\Setting;

final class Nameservers
{
    public const PATTERN = '/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/D';

    /** @return list<string> ours, from the domain settings; empty when they are not set */
    public static function default(): array
    {
        return self::clean(preg_split('/\s+/', (string) Setting::read('nameservers')) ?: []);
    }

    /**
     * @param  array<mixed>  $names
     * @return list<string> without empty and double ones
     */
    public static function clean(array $names): array
    {
        $names = array_map(fn ($name) => is_string($name) ? rtrim(strtolower(trim($name)), '.') : '', $names);

        return array_values(array_unique(array_filter($names, fn (string $name) => $name !== '')));
    }

    /** @param list<string> $names cleaned */
    public static function areValid(array $names): bool
    {
        return count($names) >= 2 && count($names) <= 6 && array_filter($names, fn (string $name) => preg_match(self::PATTERN, $name) !== 1) === [];
    }
}
