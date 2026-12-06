<?php

namespace Tests\Feature\Store;

use App\Models\Plan;
use App\Models\Server;
use App\Models\Setting;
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
        $this->plan('Both', ['BDT' => 25000, 'USD' => 229]);
        $this->plan('Taka only', ['BDT' => 9900]);

        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('currency', 'BDT')->where('currencies', ['BDT', 'USD'])->has('plans', 2));
        $this->get(route('home', ['currency' => 'USD']))->assertInertia(fn ($page) => $page->where('currency', 'USD')->has('plans', 1)->where('plans.0.prices.monthly.amount', 229));
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('currency', 'USD'));
        $this->get(route('home', ['currency' => 'XXX']))->assertOk();
    }

    public function test_the_default_currency_comes_from_the_settings(): void
    {
        $this->plan('Both', ['BDT' => 25000, 'USD' => 229]);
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
}
