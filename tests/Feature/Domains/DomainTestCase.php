<?php

namespace Tests\Feature\Domains;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\RegistrarSetting;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\User;
use App\Services\Domains\ManualRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Fakes\FakeRegistrar;
use Tests\TestCase;

/** .com is at a registrar with an API (a fake one), .com.bd is done by hand. */
abstract class DomainTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected User $admin;

    protected FakeRegistrar $registrar;

    protected Tld $com;

    protected Tld $bd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.require_staff_2fa' => false, 'billing.registrars' => [ManualRegistrar::class, FakeRegistrar::class]]);
        $this->app->instance(FakeRegistrar::class, $this->registrar = new FakeRegistrar);
        // Never ask the real DNS.
        $this->app->bind(ManualRegistrar::class, fn () => new class extends ManualRegistrar
        {
            protected function hasNameservers(string $name): bool
            {
                return str_starts_with($name, 'taken.');
            }
        });
        Http::preventStrayRequests();
        Notification::fake();

        $this->client = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        foreach (['manual', 'fake'] as $key) {
            RegistrarSetting::query()->create(['key' => $key, 'is_enabled' => true]);
        }
        Setting::write(['nameservers' => "ns1.demo.test\nns2.demo.test"]);
        $this->com = Tld::query()->create(['name' => 'com', 'registrar' => 'fake']);
        $this->com->prices()->create(['currency' => 'BDT', 'register' => 150000, 'renew' => 180000, 'transfer' => 160000]);
        $this->com->prices()->create(['currency' => 'USD', 'register' => 1299, 'renew' => 1499, 'transfer' => 1399]);
        $this->bd = Tld::query()->create(['name' => 'com.bd', 'registrar' => 'manual', 'max_years' => 2]);
        $this->bd->prices()->create(['currency' => 'BDT', 'register' => 100000, 'renew' => 100000]);
    }

    /** @param array<string, mixed> $values */
    protected function domain(array $values = [], ?User $user = null): Domain
    {
        $domain = new Domain($values + [
            'tld_id' => $this->com->id, 'name' => 'example.com', 'registrar' => 'fake', 'status' => DomainStatus::Active, 'currency' => 'BDT',
            'nameservers' => ['ns1.demo.test', 'ns2.demo.test'], 'is_locked' => true, 'registered_at' => now()->subMonths(6), 'expires_at' => now()->addMonths(6)->startOfSecond(),
        ]);
        $domain->claim = $domain->status === DomainStatus::Closed ? null : $domain->name;
        $domain->user_id = ($user ?? $this->client)->id;
        $domain->save();
        if ($domain->registrar === 'fake' && $domain->status === DomainStatus::Active && $domain->expires_at !== null) {
            $this->registrar->put($domain->name, $domain->expires_at);
        }

        return $domain;
    }

    /**
     * An order of the domain's owner, without an invoice.
     *
     * @param  array<string, mixed>  $values
     */
    protected function domainOrder(Domain $domain, DomainAction $action, array $values = [], string $orderStatus = 'paid'): DomainOrder
    {
        $order = $domain->user->orders()->create(['status' => $orderStatus, 'currency' => $domain->currency, 'total' => 150000]);

        return $order->domainOrders()->create($values + [
            'domain_id' => $domain->id, 'tld_id' => $domain->tld_id, 'action' => $action, 'name' => $domain->name, 'registrar' => $domain->registrar,
            'years' => 1, 'amount' => 150000, 'nameservers' => ['ns1.demo.test', 'ns2.demo.test'], 'contact' => $this->owner(),
        ]);
    }

    /** @return array<string, string> */
    protected function owner(): array
    {
        return ['name' => 'Test Person', 'email' => 'owner@example.test'] + $this->details();
    }

    /** @return array<string, string> billing details for an order */
    protected function details(): array
    {
        return ['phone' => '+880 1700-000000', 'address' => '1 Test Road', 'city' => 'Dhaka', 'postcode' => '1205', 'country' => 'BD'];
    }
}
