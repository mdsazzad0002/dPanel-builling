<?php

namespace Tests\Feature\Store;

use App\Enums\PlanCategory;
use App\Models\GatewaySetting;
use App\Models\Plan;
use App\Models\RegistrarSetting;
use App\Models\Server;
use App\Models\Setting;
use App\Models\Tld;
use App\Services\Billing\PaymentRecorder;
use App\Services\Payments\ManualGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, int>  $prices  monthly price by currency
     * @param  list<array<string, mixed>>  $packages  one server each
     */
    private function plan(string $name, array $prices, array $packages = [[]], bool $public = true): Plan
    {
        $plan = Plan::factory()->create(['name' => $name, 'is_public' => $public]);
        foreach ($prices as $currency => $amount) {
            $plan->prices()->create(['currency' => $currency, 'cycle' => 'monthly', 'amount' => $amount]);
        }
        foreach ($packages as $package) {
            $server = Server::factory()->create();
            $server->packages()->create($package + ['slug' => 'starter', 'name' => 'S', 'storage_mb' => 5000, 'websites' => 3, 'databases' => 3, 'mailboxes' => 3, 'bandwidth_gb' => 0]);
            $plan->servers()->attach($server);
        }

        return $plan;
    }

    public function test_visitors_see_only_plans_that_can_be_sold(): void
    {
        $this->plan('Good', ['BDT' => 25000]);
        $this->plan('Hidden', ['BDT' => 25000], public: false);
        $this->plan('No server', ['BDT' => 25000], []);
        $this->plan('Package gone', ['BDT' => 25000], [['slug' => 'renamed']]);
        $this->plan('Server off', ['BDT' => 25000])->servers()->update(['is_active' => false]);

        $this->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page->component('store/Home')
            ->has('plans', 1)->where('plans.0.name', 'Good')->where('plans.0.prices.monthly.amount', 25000));
    }

    public function test_the_chosen_currency_is_kept(): void
    {
        $this->plan('Both', ['BDT' => 25000]);
        $this->useRate('USD', '125');
        $this->plan('Taka only', ['BDT' => 9900]);

        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('currency', 'BDT')->where('currencies', ['BDT', 'USD'])->has('plans', 2));
        $this->get(route('home', ['currency' => 'USD']))->assertInertia(fn ($page) => $page->where('currency', 'USD')->has('plans', 2)->where('plans.0.prices.monthly.amount', 200));
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('currency', 'USD'));
        $this->get(route('home', ['currency' => 'XXX']))->assertOk();
    }

    public function test_the_default_currency_comes_from_the_settings(): void
    {
        $this->plan('Dollars', ['USD' => 229]);
        Setting::write(['default_currency' => 'USD']);

        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('currency', 'USD'));
    }

    public function test_it_promises_no_more_than_the_smallest_server_gives(): void
    {
        $this->plan('Two servers', ['BDT' => 25000], [
            ['storage_mb' => 5000, 'websites' => 0, 'bandwidth_gb' => 0],
            ['storage_mb' => 2000, 'websites' => 4, 'bandwidth_gb' => 50],
        ]);

        $this->get(route('home'))->assertInertia(fn ($page) => $page
            ->where('plans.0.limits.storage_mb', 2000)->where('plans.0.limits.websites', 0)->where('plans.0.limits.bandwidth_gb', 50));
    }

    public function test_plans_carry_their_category_and_the_menu_shows_only_used_ones(): void
    {
        $this->plan('Starter', ['BDT' => 25000])->update(['category' => 'wordpress', 'is_featured' => true]);
        $this->plan('Big', ['BDT' => 90000])->update(['category' => 'vps']);
        $this->plan('Secret', ['BDT' => 90000], public: false)->update(['category' => 'email']);

        $this->get(route('home'))->assertInertia(fn ($page) => $page
            ->where('categories', array_map(fn (PlanCategory $category) => $category->toArray(), [
                PlanCategory::Shared, PlanCategory::Business, PlanCategory::Reseller, PlanCategory::WordPress, PlanCategory::Vps, PlanCategory::Email,
            ]))
            ->where('plans.0.category', 'vps')->where('plans.1.category', 'wordpress')->where('plans.1.is_featured', true)
            ->where('store_categories', [
                PlanCategory::WordPress->toArray(),
                PlanCategory::Vps->toArray(),
            ]));
    }

    public function test_it_shows_the_endings_and_payment_methods_that_can_be_used(): void
    {
        $this->plan('Starter', ['BDT' => 25000]);
        RegistrarSetting::query()->create(['key' => 'manual', 'is_enabled' => true]);
        $com = Tld::query()->create(['name' => 'com', 'registrar' => 'manual']);
        $com->prices()->create(['currency' => 'BDT', 'register' => 150000, 'renew' => 150000, 'transfer' => 150000]);
        Tld::query()->create(['name' => 'net', 'registrar' => 'manual'])
            ->prices()->create(['currency' => 'USD', 'register' => 1200, 'renew' => 1200, 'transfer' => 1200]);
        GatewaySetting::query()->create(['key' => PaymentRecorder::MANUAL, 'is_enabled' => true, 'currencies' => ['BDT']]);

        $this->get(route('home'))->assertInertia(fn ($page) => $page
            ->where('endings', [['tld' => 'com', 'register' => 150000]])
            ->where('payment_methods', [app(ManualGateway::class)->name()]));
    }
}
