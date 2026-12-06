<?php

namespace App\Services\Domains;

use App\Enums\Availability;

/** Any registrar without an API here: the staff register it themselves and mark it as done. */
class ManualRegistrar implements Registrar
{
    public function key(): string
    {
        return 'manual';
    }

    public function name(): string
    {
        return 'By hand';
    }

    public function fields(): array
    {
        return [];
    }

    public function canSell(string $tld): bool
    {
        return true;
    }

    /** A domain with nameservers is taken. One without may still be. */
    public function check(string $label, array $tlds): array
    {
        $found = [];
        foreach ($tlds as $tld) {
            $found[$tld] = $this->hasNameservers("{$label}.{$tld}") ? Availability::Taken : Availability::Likely;
        }

        return $found;
    }

    protected function hasNameservers(string $name): bool
    {
        return checkdnsrr($name.'.', 'NS');
    }
}
