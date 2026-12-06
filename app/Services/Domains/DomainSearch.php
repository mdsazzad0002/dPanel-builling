<?php

namespace App\Services\Domains;

use App\Enums\Availability;
use App\Models\Domain;
use App\Models\Tld;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DomainSearch
{
    private const REMEMBER_SECONDS = 120;

    public function __construct(private readonly RegistrarManager $registrars) {}

    /**
     * @param  Collection<int, Tld>  $tlds
     * @return array<string, Availability> by ending
     */
    public function check(string $label, Collection $tlds, bool $fresh = false): array
    {
        $found = [];
        foreach ($tlds->groupBy('registrar') as $key => $group) {
            $names = array_values($group->map(fn (Tld $tld) => $tld->name)->all());
            $cacheKey = "domain-search:{$key}:{$label}:".md5(implode(',', $names));
            $answer = $fresh ? null : Cache::get($cacheKey);
            if (! is_array($answer)) {
                $answer = $this->ask((string) $key, $label, $names);
                if ($answer !== []) {
                    Cache::put($cacheKey, $answer, self::REMEMBER_SECONDS);
                }
            }
            foreach ($names as $name) {
                $found[$name] = Availability::tryFrom((string) ($answer[$name] ?? '')) ?? Availability::Unknown;
            }
        }

        $ours = Domain::query()->whereIn('claim', array_map(fn (string $tld) => "{$label}.{$tld}", array_keys($found)))->pluck('claim');
        foreach ($ours as $name) {
            $found[substr((string) $name, strlen($label) + 1)] = Availability::Taken;
        }

        return $found;
    }

    /**
     * @param  list<string>  $tlds
     * @return array<string, string> empty when the registrar does not answer
     */
    private function ask(string $registrar, string $label, array $tlds): array
    {
        try {
            return array_map(fn (Availability $found) => $found->value, ($this->registrars->all()[$registrar] ?? null)?->check($label, $tlds) ?? []);
        } catch (RegistrarException $e) {
            report($e);

            return [];
        }
    }
}
