<?php

namespace Tests\Feature;

use App\Jobs\FulfilDomainOrder;
use App\Jobs\FulfilOrderItem;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_the_shop_once_and_contacts_nobody(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        Queue::fake();
        config(['billing.require_staff_2fa' => false]);
        Setting::write(['company_name' => 'My own company']);

        $this->seed(DemoSeeder::class);
        $counts = fn () => [User::query()->count(), Service::query()->count(), Domain::query()->count(), Invoice::query()->count()];
        $first = $counts();
        $this->seed(DemoSeeder::class);

        $this->assertSame($first, $counts());
        $this->assertNotContains(0, $first);
        $this->assertSame('My own company', Setting::read('company_name'));
        // Nothing in it may be picked up as work that is still to be done.
        $this->artisan('billing:fulfil-orders');
        Queue::assertNotPushed(FulfilOrderItem::class);
        Queue::assertNotPushed(FulfilDomainOrder::class);
        Notification::assertNothingSent();

        $this->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page->has('plans', 9));
        $client = User::query()->where('email', DemoSeeder::CLIENT)->firstOrFail();
        $this->post(route('login.store'), ['email' => DemoSeeder::CLIENT, 'password' => 'password']);
        $this->assertAuthenticatedAs($client);
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->has('services', 2)->where('unpaid_count', 2));
    }

    public function test_run_again_it_adds_only_the_missing_plans(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertSame(['business' => 3, 'reseller' => 3, 'shared' => 3], Plan::query()->toBase()->pluck('category')->countBy()->sortKeys()->all());
        Plan::query()->where('name', 'Business Max')->firstOrFail()->delete();
        Plan::query()->where('name', 'Starter')->firstOrFail()->update(['name' => 'My starter']);

        $this->seed(DemoSeeder::class);

        $this->assertSame(9, Plan::query()->count());
        $this->assertTrue(Plan::query()->where('name', 'My starter')->exists());
        $this->get(route('home'))->assertInertia(fn ($page) => $page->has('plans', 9));
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        (new DemoSeeder)->run();

        $this->assertSame(0, User::query()->count());
    }
}
