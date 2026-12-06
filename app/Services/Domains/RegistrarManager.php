<?php

namespace App\Services\Domains;

use App\Models\RegistrarSetting;
use App\Models\Tld;
use Illuminate\Support\Collection;

class RegistrarManager
{
    /** @return array<string, Registrar> by key */
    public function all(): array
    {
        $registrars = [];
        foreach ((array) config('billing.registrars') as $class) {
            $registrar = app($class);
            assert($registrar instanceof Registrar);
            $registrars[$registrar->key()] = $registrar;
        }

        return $registrars;
    }

    /** Null when the staff do it by hand, also when its class is gone. */
    public function automatic(string $key): ?AutomaticRegistrar
    {
        $registrar = $this->all()[$key] ?? null;

        return $registrar instanceof AutomaticRegistrar ? $registrar : null;
    }

    public function setting(string $key): RegistrarSetting
    {
        return RegistrarSetting::query()->find($key) ?? new RegistrarSetting(['key' => $key]);
    }

    /** @return Collection<int, Tld> with prices, in the order of the store */
    public function tldsForSale(): Collection
    {
        $enabled = RegistrarSetting::query()->where('is_enabled', true)->pluck('key')->intersect(array_keys($this->all()));

        return Tld::query()->where('is_active', true)->whereIn('registrar', $enabled)->has('prices')->with('prices')
            ->orderBy('sort_order')->orderBy('name')->get()->toBase();
    }
}
