<?php

namespace Tests\Feature\Services;

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\Provisioning\DpanelException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Billing\BillingTestCase;

class ClientServiceTest extends BillingTestCase
{
    private Server $server;

    private Plan $bigger;

    protected function setUp(): void
    {
        parent::setUp();
        // April has 30 days, and half of them are left.
        $this->travelTo('2026-04-16 00:00:00');
        $this->server = Server::query()->firstOrFail();
        $this->server->packages()->create(['slug' => 'pro', 'name' => 'Pro', 'storage_mb' => 20480, 'websites' => 10, 'databases' => 10, 'mailboxes' => 10, 'bandwidth_gb' => 100]);
        $this->bigger = Plan::factory()->create(['name' => 'Pro', 'package_slug' => 'pro']);
        $this->bigger->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 300000]);
        $this->bigger->servers()->attach($this->server);
    }

    public function test_customers_see_only_their_own_services_newest_first(): void
    {
        $old = $this->service();
        $new = $this->service(['status' => 'failed']);
        $this->service([], $this->admin);

        $this->actingAs($this->client)->get(route('services.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('client/services/Index')
            ->has('services.data', 2)
            ->where('services.data.0.id', $new->id)
            ->where('services.data.0.status', 'pending')
            ->where('services.data.1.id', $old->id)
            ->missing('services.data.1.external_id')
            ->missing('services.data.1.panel_user_id'));
    }

    public function test_the_service_of_someone_else_does_not_exist(): void
    {
        $service = $this->service([], User::factory()->create());

        $this->actingAs($this->client)->get(route('services.index'))->assertInertia(fn (Assert $page) => $page->has('services.data', 0));
        $this->get(route('services.show', $service))->assertNotFound();
        $this->post(route('services.login', $service))->assertNotFound();
        $this->post(route('services.upgrade', $service), ['plan' => $this->bigger->id, 'total' => 100000])->assertNotFound();
        Http::assertNothingSent();
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_guests_must_log_in(): void
    {
        $service = $this->service();

        $this->get(route('services.index'))->assertRedirect(route('login'));
        $this->get(route('services.show', $service))->assertRedirect(route('login'));
        $this->post(route('services.login', $service))->assertRedirect(route('login'));
        $this->post(route('services.upgrade', $service))->assertRedirect(route('login'));
    }

    public function test_the_page_shows_the_plan_and_its_upgrades(): void
    {
        Setting::write(['tax_rate' => '15', 'tax_name' => 'VAT']);
        $service = $this->service();

        $this->actingAs($this->client)->get(route('services.show', $service))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('client/services/Show')
            ->where('service.plan_name', 'Basic')
            ->where('service.status', 'active')
            ->where('service.limits', ['storage_mb' => 5120, 'websites' => 1, 'databases' => 1, 'mailboxes' => 1, 'bandwidth_gb' => 0])
            ->where('open_upgrade', null)
            ->has('upgrades', 1)
            ->where('upgrades.0.name', 'Pro')
            ->where('upgrades.0.amount', 300000)
            ->where('upgrades.0.limits.storage_mb', 20480)
            ->where('upgrades.0.tax', 15000)
            ->where('upgrades.0.total', 115000));
    }

    public function test_the_page_keeps_internal_things_secret(): void
    {
        $service = $this->service(['status' => 'failed', 'suspend_reason' => 'Old reason', 'next_due_at' => null]);
        $this->orderItem($service, ['error' => 'Internal trouble']);

        $response = $this->actingAs($this->client)->get(route('services.show', $service))->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->where('service.status', 'pending')->where('service.suspend_reason', null)->has('upgrades', 0));
        foreach ([$service->external_id, '987654321', 'Internal trouble', $this->server->url, $this->server->name, $this->server->secret, (string) $this->server->api_token] as $secret) {
            $response->assertDontSee($secret)->assertDontSee(json_encode($secret, JSON_THROW_ON_ERROR), false);
        }
    }

    public function test_a_suspended_or_closed_service_says_why_or_until_when(): void
    {
        $suspended = $this->service(['status' => 'suspended', 'suspend_reason' => 'Too many mails']);
        $closed = $this->service(['status' => 'terminated', 'suspend_reason' => 'Too many mails', 'delete_after' => now()->addDays(30)]);

        $this->actingAs($this->client)->get(route('services.show', $suspended))->assertInertia(fn (Assert $page) => $page
            ->where('service.suspend_reason', 'Too many mails')->where('service.delete_after', null)->has('upgrades', 0));
        $this->get(route('services.show', $closed))->assertInertia(fn (Assert $page) => $page
            ->where('service.suspend_reason', null)->where('service.delete_after', now()->addDays(30)->toIso8601String())->has('upgrades', 0));
    }

    public function test_a_service_without_its_server_or_package_still_shows(): void
    {
        $this->actingAs($this->client)->get(route('services.show', $this->service(['server_id' => null])))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('service.limits', null)->has('upgrades', 0));
        $this->get(route('services.show', $this->service(['package_slug' => 'gone'])))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('service.limits', null));
    }

    public function test_the_page_lists_only_the_invoices_of_this_service(): void
    {
        $invoice = $this->invoice();
        $service = $this->service(['status' => ServiceStatus::Terminated]);
        OrderItem::query()->where('order_id', $invoice->order_id)->update(['service_id' => $service->id]);
        $this->invoice();
        $service->update(['status' => ServiceStatus::Active]);

        $this->get(route('services.show', $service))->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 1)->where('invoices.0.id', $invoice->id));
    }

    public function test_the_customer_sees_what_they_use(): void
    {
        $service = $this->service();
        $row = ['key' => 'disk', 'label' => 'Disk', 'used' => 250, 'limit' => 1000, 'unit' => 'MB', 'percent' => 25];
        Http::fake([$this->server->url.'/api/whmcs/v1/usage' => Http::sequence()
            ->push(['ok' => true, 'accounts' => [['external_id' => $service->external_id, 'resources' => [$row], 'sampled_at' => null]]])
            ->push(['ok' => false, 'message' => 'Busy.'], 503)]);

        $show = fn () => $this->actingAs($this->client)->get(route('services.show', $service))->assertOk();
        $show()->assertInertia(fn (Assert $page) => $page->missing('usage')->loadDeferredProps(fn (Assert $page) => $page->where('usage.account.resources.0', $row)));
        $show()->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $page) => $page->where('usage.account', null)));
        Http::assertSent(fn ($request) => $request['external_ids'] === [$service->external_id]);
    }

    public function test_the_login_goes_to_the_control_panel(): void
    {
        $service = $this->service();
        Http::fake([$this->server->url.'/api/whmcs/v1/sso' => Http::response(['ok' => true, 'url' => $this->server->url.'/sso/abc'])]);

        $this->actingAs($this->client)->post(route('services.login', $service), [], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', $this->server->url.'/sso/abc');
        Http::assertSent(fn ($request) => $request['external_id'] === $service->external_id);
    }

    public function test_a_failing_control_panel_gives_a_friendly_message(): void
    {
        Exceptions::fake();
        Http::fake([$this->server->url.'/api/whmcs/v1/sso' => Http::response(['ok' => false, 'message' => 'Secret detail'], 500)]);

        $this->actingAs($this->client)->post(route('services.login', $this->service()))
            ->assertSessionHasErrors(['service' => 'The control panel does not answer right now. Try again in a minute.']);
        Exceptions::assertReported(DpanelException::class);
    }

    #[DataProvider('closedStatuses')]
    public function test_only_an_active_service_opens_the_control_panel(string $status): void
    {
        $this->actingAs($this->client)->post(route('services.login', $this->service(['status' => $status])))
            ->assertSessionHasErrors(['service' => 'The control panel opens only while your hosting is active.']);
        Http::assertNothingSent();
    }

    /** @return list<array{string}> */
    public static function closedStatuses(): array
    {
        return [['pending'], ['failed'], ['suspended'], ['terminated']];
    }

    public function test_a_login_without_a_server_says_so(): void
    {
        $this->actingAs($this->client)->post(route('services.login', $this->service(['server_id' => null])))
            ->assertSessionHasErrors(['service' => 'The server of this service was removed.']);
    }

    public function test_an_upgrade_makes_an_unpaid_invoice(): void
    {
        $service = $this->service();

        $response = $this->actingAs($this->client)->post(route('services.upgrade', $service), ['plan' => $this->bigger->id, 'total' => 100000]);
        $invoice = Invoice::query()->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame(100000, $invoice->total);
        $this->assertSame('Basic', $service->refresh()->plan_name);

        $this->get(route('services.show', $service))->assertInertia(fn (Assert $page) => $page
            ->where('open_upgrade', ['plan_name' => 'Pro', 'unpaid_invoice' => $invoice->id])
            ->has('upgrades', 0)
            ->where('invoices.0.id', $invoice->id));
    }

    public function test_a_paid_upgrade_that_waits_has_no_invoice_to_pay(): void
    {
        $service = $this->service();
        $this->orderItem($service, ['kind' => OrderItemKind::Upgrade, 'plan_name' => 'Pro', 'error' => 'Internal trouble']);

        $this->actingAs($this->client)->get(route('services.show', $service))->assertInertia(fn (Assert $page) => $page
            ->where('open_upgrade', ['plan_name' => 'Pro', 'unpaid_invoice' => null]));
    }

    public function test_an_upgrade_with_another_total_is_refused(): void
    {
        $this->actingAs($this->client)->post(route('services.upgrade', $this->service()), ['plan' => $this->bigger->id, 'total' => 99999])
            ->assertSessionHasErrors(['service' => 'The price has changed. Check the new total and order again.']);
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_a_plan_that_is_not_offered_is_refused(): void
    {
        $service = $this->service();

        foreach ([$this->plan->id, 999999] as $plan) {
            $this->actingAs($this->client)->post(route('services.upgrade', $service), ['plan' => $plan, 'total' => 0])
                ->assertSessionHasErrors(['service' => 'This upgrade is not possible now.']);
        }
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_a_service_has_one_open_upgrade_at_a_time(): void
    {
        $service = $this->service();
        $order = ['plan' => $this->bigger->id, 'total' => 100000];

        $this->actingAs($this->client)->post(route('services.upgrade', $service), $order)->assertSessionHasNoErrors();
        $this->post(route('services.upgrade', $service), $order)->assertSessionHasErrors(['service' => 'This upgrade is not possible now.']);
        $this->assertSame(1, Invoice::query()->count());
    }

    /** @param array<string, mixed> $values */
    private function service(array $values = [], ?User $user = null): Service
    {
        return ($user ?? $this->client)->services()->create($values + [
            'plan_id' => $this->plan->id, 'server_id' => $this->server->id, 'external_id' => 'ext-'.Str::random(20), 'panel_user_id' => 987654321,
            'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000,
            'status' => 'active', 'activated_at' => '2026-04-01', 'next_due_at' => '2026-05-01',
        ]);
    }

    /** @param array<string, mixed> $values */
    private function orderItem(Service $service, array $values): void
    {
        $service->user->orders()->create(['status' => OrderStatus::Paid, 'currency' => 'BDT', 'total' => 100000])
            ->items()->create($values + [
                'service_id' => $service->id, 'plan_id' => $this->plan->id, 'server_id' => $this->server->id,
                'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'amount' => 100000,
            ]);
    }
}
