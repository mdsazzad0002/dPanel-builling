<?php

namespace Tests;

use App\Models\CurrencyRate;
use App\Support\Currencies;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Tests do not depend on built assets.
        $this->withoutVite();
    }

    /** One of it is worth so much of the main currency. */
    protected function useRate(string $currency, string $rate, bool $isActive = true): void
    {
        CurrencyRate::query()->updateOrCreate(['code' => $currency], ['rate' => $rate, 'is_active' => $isActive]);
        Currencies::forget();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
