<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\CurrencyRate;
use App\Models\PlanPrice;
use App\Models\Setting;
use App\Models\TldPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The currencies of the shop. Prices are kept in the main one; a rate gives the others. */
final class Currencies
{
    private const CACHE_KEY = 'billing.currency_rates';

    private const RATE_DECIMALS = 12;

    public static function main(): Currency
    {
        return Currency::tryFrom((string) Setting::read('default_currency')) ?? Currency::BDT;
    }

    /** @return list<Currency> the main one first; also those that are off */
    public static function all(): array
    {
        return [self::main(), ...array_map(Currency::from(...), array_keys(self::rates()))];
    }

    /** @return list<Currency> what a visitor can choose, the main one first */
    public static function active(): array
    {
        return [self::main(), ...array_map(Currency::from(...), array_keys(array_filter(self::rates(), fn (array $rate) => $rate['is_active'])))];
    }

    /** @return list<string> */
    public static function activeCodes(): array
    {
        return array_column(self::active(), 'value');
    }

    /** From the main currency. Null when the shop has no rate for it. */
    public static function convert(int $amount, Currency $to): ?int
    {
        if ($to === self::main()) {
            return $amount;
        }
        $rate = self::rates()[$to->value]['rate'] ?? null;

        return $rate === null ? null : self::at($rate, $amount, $to);
    }

    /** What the visitor asks for now or chose before, else the main one. */
    public static function choose(Request $request): Currency
    {
        $wanted = $request->query('currency');
        if (is_string($wanted) && in_array($wanted, self::activeCodes(), true)) {
            $request->session()->put('currency', $wanted);
        }
        $chosen = $request->session()->get('currency');

        return is_string($chosen) && in_array($chosen, self::activeCodes(), true) ? Currency::from($chosen) : self::main();
    }

    /** All prices and rates are written in the new one, so the shop asks the same as before. */
    public static function makeMain(CurrencyRate $chosen): void
    {
        $new = Currency::from($chosen->code);
        DB::transaction(function () use ($new): void {
            $rates = CurrencyRate::query()->lockForUpdate()->get()->keyBy('code');
            $rate = $rates[$new->value]->rate;
            $old = self::main();

            foreach ([PlanPrice::class => ['amount', 'setup_fee'], TldPrice::class => ['register', 'renew', 'transfer']] as $model => $amounts) {
                foreach ($model::query()->where('currency', $old)->lockForUpdate()->get() as $price) {
                    foreach ($amounts as $amount) {
                        $price->setAttribute($amount, $price->getAttribute($amount) === null ? null : self::at($rate, $price->getAttribute($amount), $new));
                    }
                    $price->setAttribute('currency', $new)->save();
                }
            }

            foreach ($rates->except([$new->value]) as $other) {
                $other->update(['rate' => self::divide($other->rate, $rate)]);
            }
            $rates[$new->value]->delete();
            CurrencyRate::query()->create(['code' => $old->value, 'rate' => self::divide('1', $rate)]);
            Setting::write(['default_currency' => $new->value]);
        });
        // Again, now that others can see it: a page may have cached the old values meanwhile.
        Setting::write(['default_currency' => $new->value]);
        self::forget();
    }

    /** After every change of a rate. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, array{rate: string, is_active: bool}> by code */
    private static function rates(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => CurrencyRate::query()->orderBy('code')->get()
            ->mapWithKeys(fn (CurrencyRate $rate) => [$rate->code => ['rate' => $rate->rate, 'is_active' => $rate->is_active]])->all());
    }

    /** Never free because of rounding. */
    private static function at(string $rate, int $amount, Currency $to): int
    {
        if ($amount === 0) {
            return 0;
        }
        $steps = BigDecimal::of($amount)->dividedBy(BigDecimal::of($rate)->multipliedBy($to->step()), 0, RoundingMode::HalfUp)->toInt();

        return max(1, $steps) * $to->step();
    }

    private static function divide(string $rate, string $by): string
    {
        $result = BigDecimal::of($rate)->dividedBy($by, self::RATE_DECIMALS, RoundingMode::HalfUp);

        return (string) ($result->isZero() ? BigDecimal::ofUnscaledValue(1, self::RATE_DECIMALS) : $result);
    }
}
