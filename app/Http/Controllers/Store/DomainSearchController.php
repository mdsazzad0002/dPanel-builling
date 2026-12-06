<?php

namespace App\Http\Controllers\Store;

use App\Enums\Availability;
use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\TldPrice;
use App\Services\Domains\DomainName;
use App\Services\Domains\DomainSearch;
use App\Services\Domains\RegistrarManager;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DomainSearchController extends Controller
{
    /** Registrars are asked about each ending while the visitor waits. */
    private const MOST_ENDINGS = 20;

    public function __invoke(Request $request, RegistrarManager $registrars, DomainSearch $search): Response
    {
        $tlds = $registrars->tldsForSale();
        $currencies = $tlds->flatMap(fn (Tld $tld) => $tld->prices->map(fn (TldPrice $price) => $price->currency->value))->unique()->sort()->values();
        $currency = $this->currency($request, array_values($currencies->all()));
        $sold = $tlds->filter(fn (Tld $tld) => $tld->priceIn($currency) !== null)->values();

        $query = $request->query('q');
        $text = is_string($query) ? mb_substr(trim(mb_scrub($query)), 0, 255) : '';
        $name = $text === '' ? null : DomainName::parse($text, $tlds);

        // The ending they typed comes first, also when it has no price in this currency.
        $checked = collect([$name?->tld])->filter()->concat($sold)->unique('id')->take(self::MOST_ENDINGS)->values();
        $results = $name === null ? collect() : $this->results($name->label, $checked, $currency, $search);

        return Inertia::render('store/domains/Search', [
            'q' => $text,
            'is_valid' => $text === '' || $name !== null,
            'is_other_ending' => $name !== null && $name->tld === null && str_contains(trim($text, '.'), '.'),
            'exact' => $name?->tld === null ? null : $results->first(),
            'others' => $results->skip($name?->tld === null ? 0 : 1)->values(),
            'has_more' => $name !== null && $sold->pluck('id')->diff($checked->pluck('id'))->isNotEmpty(),
            'prices' => $name !== null ? [] : $sold->map(fn (Tld $tld) => ['tld' => $tld->name, ...$this->price($tld, $currency) ?? []]),
            'currency' => $currency->value,
            'currencies' => $currencies,
            'sells_domains' => $tlds->isNotEmpty(),
        ]);
    }

    /**
     * @param  Collection<int, Tld>  $tlds
     * @return Collection<int, array{name: string, availability: Availability, price: array<string, int|null>|null}>
     */
    private function results(string $label, Collection $tlds, Currency $currency, DomainSearch $search): Collection
    {
        $found = $search->check($label, $tlds);
        // Also taken, but nobody can transfer them to us.
        $ours = Domain::query()->whereIn('claim', $tlds->map(fn (Tld $tld) => "{$label}.{$tld->name}"))->pluck('claim');

        return $tlds->map(function (Tld $tld) use ($label, $currency, $found, $ours): array {
            $name = "{$label}.{$tld->name}";
            $price = $this->price($tld, $currency);

            return [
                'name' => $name,
                'availability' => $found[$tld->name],
                'price' => $price !== null && $ours->contains($name) ? ['transfer' => null] + $price : $price,
            ];
        });
    }

    /** @return array<string, int|null>|null */
    private function price(Tld $tld, Currency $currency): ?array
    {
        return $tld->priceIn($currency)?->only(['register', 'renew', 'transfer']);
    }

    /**
     * The same choice as in HomeController.
     *
     * @param  list<string>  $available
     */
    private function currency(Request $request, array $available): Currency
    {
        $wanted = $request->query('currency');
        $chosen = is_string($wanted) ? Currency::tryFrom($wanted) : null;
        if ($chosen !== null) {
            $request->session()->put('currency', $chosen->value);
        }

        $preferred = array_filter([$request->session()->get('currency'), Setting::read('default_currency'), Currency::BDT->value]);

        return Currency::from(array_values(array_intersect($preferred, $available))[0] ?? $available[0] ?? Currency::BDT->value);
    }
}
