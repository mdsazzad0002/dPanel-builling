<?php

namespace Tests\Feature\Admin;

use App\Enums\Currency;
use App\Models\CurrencyRate;
use App\Models\GatewaySetting;
use App\Models\Plan;
use App\Models\Setting;
use App\Services\Billing\Quote;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Billing\BillingTestCase;

class CurrencyTest extends BillingTestCase
{
    public function test_only_administrators_get_in(): void
    {
        $requests = [['get', '/admin/currencies'], ['post', '/admin/currencies'], ['put', '/admin/currencies/USD'], ['delete', '/admin/currencies/USD'], ['post', '/admin/currencies/USD/main']];
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/login');
        }
        foreach ($requests as [$method, $url]) {
            $this->actingAs($this->client)->{$method}($url)->assertForbidden();
        }
        $this->assertSame(Currency::BDT, Currencies::main());
    }

    public function test_any_currency_can_be_added_with_a_rate_and_is_sold_in_at_once(): void
    {
        $this->actingAs($this->admin)->post('/admin/currencies', ['code' => 'EUR', 'rate' => '130'])->assertSessionHasNoErrors();
        $this->get(route('home', ['currency' => 'EUR']))->assertInertia(fn ($page) => $page
            ->where('currencies', ['BDT', 'EUR', 'USD'])->where('currency', 'EUR')->where('plans.0.prices.monthly.amount', 769));
        $this->order(['currency' => 'EUR', 'total' => 769])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['currency' => 'EUR', 'total' => 769]);
        // A new rate is a new price, but not for what was ordered.
        $this->actingAs($this->admin)->put('/admin/currencies/EUR', ['rate' => '125', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->order(['currency' => 'EUR', 'total' => 769])->assertSessionHasErrors('order');
        $this->assertDatabaseHas('invoices', ['currency' => 'EUR', 'total' => 769]);
    }

    public function test_wrong_currencies_and_rates_are_refused(): void
    {
        $this->actingAs($this->admin);
        foreach (['BDT', 'USD', 'XXX', ''] as $code) {
            $this->post('/admin/currencies', ['code' => $code, 'rate' => '1'])->assertSessionHasErrors('code');
        }
        foreach (['0', '0.00', '-1', '1e5', '1,5', ''] as $rate) {
            $this->post('/admin/currencies', ['code' => 'EUR', 'rate' => $rate])->assertSessionHasErrors('rate');
        }
        $this->assertSame(1, CurrencyRate::query()->count());
    }

    public function test_one_currency_leaves_no_choice(): void
    {
        $this->useRate('USD', '100', false);

        $this->get(route('home', ['currency' => 'USD']))->assertInertia(fn ($page) => $page->where('currencies', ['BDT'])->where('currency', 'BDT'));
        $this->order(['currency' => 'USD', 'cycle' => 'annually', 'total' => 2499])->assertSessionHasErrors('currency');
    }

    public function test_a_used_currency_is_not_removed(): void
    {
        $invoice = $this->usdInvoice();
        $this->actingAs($this->admin)->delete('/admin/currencies/USD');
        $this->assertDatabaseHas('currency_rates', ['code' => 'USD']);

        $invoice->update(['status' => 'cancelled']);
        $this->delete('/admin/currencies/USD');
        $this->assertDatabaseMissing('currency_rates', ['code' => 'USD']);
        $this->assertSame([Currency::BDT], Currencies::active());
    }

    public function test_another_main_currency_keeps_what_things_cost(): void
    {
        $this->useRate('EUR', '125');
        $this->actingAs($this->admin)->post('/admin/currencies/USD/main')->assertRedirect('/admin/currencies');

        $this->assertSame(Currency::USD, Currencies::main());
        $this->assertSame([1000, 1999], $this->plan->prices()->where('currency', 'USD')->orderBy('amount')->pluck('amount')->all());
        $this->assertSame(2, $this->plan->prices()->count());
        $plan = Plan::query()->findOrFail($this->plan->id);
        $this->assertSame([100000, 199900], $plan->pricesIn(Currency::BDT)->pluck('amount')->all());
        $this->assertSame(800, $plan->pricesIn(Currency::EUR)->first()?->amount);
        $this->assertSame(['BDT' => '0.010000000000', 'EUR' => '1.250000000000'], CurrencyRate::query()->orderBy('code')->get()->pluck('rate', 'code')->all());
    }

    public function test_a_currency_without_coins_has_whole_amounts(): void
    {
        $this->useRate('JPY', '0.7');
        Setting::write(['tax_rate' => '7.5', 'tax_name' => 'Tax']);

        $this->assertSame(142900, Currencies::convert(100000, Currency::JPY));
        $this->assertSame(100, Currencies::convert(1, Currency::JPY));
        $this->assertSame(0, Currencies::convert(0, Currency::JPY));
        $this->assertNull(Currencies::convert(100, Currency::GBP));
        $this->assertSame(10700, Quote::of(142900, Currency::JPY, null)->tax);
        $this->assertSame('JPY 1,429', Money::format(142900, Currency::JPY));
    }

    public function test_an_administrator_chooses_which_gateway_takes_which_currency(): void
    {
        $this->useRate('EUR', '125');
        $this->useRate('GBP', '150');
        $save = fn (string $gateway, array $currencies) => $this->actingAs($this->admin)->put(route('admin.billing.gateway', $gateway), [
            'is_enabled' => '1', 'currencies' => $currencies, 'config' => ['client_id' => 'a', 'client_secret' => 'b', 'instructions' => 'Bank'],
        ]);
        $save('paypal', ['BDT'])->assertSessionHasErrors('currencies.0');
        $save('paypal', ['EUR'])->assertSessionHasNoErrors();
        $save('manual', ['BDT'])->assertSessionHasNoErrors();

        $this->assertSame(['EUR'], GatewaySetting::query()->findOrFail('paypal')->currencies);
        $this->get('/admin/currencies')->assertInertia(fn ($page) => $page
            ->where('main', ['code' => 'BDT', 'gateways' => ['Manual payment']])
            ->where('rates.0', ['code' => 'EUR', 'is_active' => true, 'rate' => '125', 'gateways' => ['PayPal']])
            ->where('rates.1.gateways', []));
    }

    public function test_the_migration_keeps_one_price_for_everything_that_was_sold(): void
    {
        Schema::drop('currency_rates');
        $this->plan->prices()->delete();
        $row = ['plan_id' => $this->plan->id, 'setup_fee' => 0];
        DB::table('plan_prices')->insert([
            $row + ['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 25000],
            $row + ['currency' => 'USD', 'cycle' => 'monthly', 'amount' => 299],
            $row + ['currency' => 'USD', 'cycle' => 'annually', 'amount' => 1000],
        ]);

        (require database_path('migrations/2026_12_13_000001_create_currency_rates_table.php'))->up();

        $this->assertSame(
            [['BDT', 'monthly', 25000], ['BDT', 'annually', 120000]],
            DB::table('plan_prices')->orderBy('amount')->get()->map(fn ($price) => [$price->currency, $price->cycle, $price->amount])->all(),
        );
        $this->assertSame('120.000000000000', CurrencyRate::query()->findOrFail('USD')->rate);
    }
}
