<?php

namespace Tests\Feature\Billing;

use App\Jobs\FulfilOrderItem;
use App\Models\GatewaySetting;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class BillingTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected User $admin;

    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.require_staff_2fa' => false]);
        Http::preventStrayRequests();
        Notification::fake();
        // Making accounts on dPanel is tested on its own.
        Queue::fake([FulfilOrderItem::class]);
        $this->client = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        $this->plan = Plan::factory()->create(['name' => 'Basic']);
        $this->plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 100000]);
        $this->plan->prices()->create(['currency' => 'BDT', 'cycle' => 'annually', 'amount' => 199900, 'setup_fee' => 50000]);
        $this->useRate('USD', '100');
        $this->addServer();
    }

    /** @param array<string, mixed> $values */
    protected function addServer(array $values = []): Server
    {
        $server = Server::factory()->create($values);
        $server->packages()->create(['slug' => 'starter', 'name' => 'Starter', 'storage_mb' => 5120, 'websites' => 1, 'databases' => 1, 'mailboxes' => 1, 'bandwidth_gb' => 0]);
        $this->plan->servers()->attach($server);

        return $server;
    }

    /** @param array<string, mixed> $changes */
    protected function order(array $changes = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->client)->post(route('checkout.store', $this->plan), $changes + [
            'currency' => 'BDT', 'cycle' => 'monthly', 'total' => 100000,
            'phone' => '+880 1700-000000', 'address' => '1 Test Road', 'city' => 'Dhaka', 'country' => 'BD',
        ]);
    }

    protected function usdInvoice(): Invoice
    {
        $this->order(['currency' => 'USD', 'cycle' => 'annually', 'total' => 2499])->assertSessionHasNoErrors();

        return Invoice::query()->latest('id')->firstOrFail();
    }

    protected function invoice(): Invoice
    {
        $this->order()->assertSessionHasNoErrors();

        return Invoice::query()->latest('id')->firstOrFail();
    }

    /** @param array<string, string> $config */
    protected function enable(string $gateway, array $config): void
    {
        GatewaySetting::query()->create(['key' => $gateway, 'is_enabled' => true, 'is_sandbox' => true, 'currencies' => ['BDT', 'USD'], 'config' => $config]);
    }
}
