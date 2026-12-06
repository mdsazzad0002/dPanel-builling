<?php

namespace Tests\Feature\Services;

use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Provisioning\DpanelException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class DnsTest extends BillingTestCase
{
    private const OWNER = 41;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $this->addServer(['url' => 'https://panel.test', 'api_token' => 'dp-api-test']);
    }

    /**
     * dPanel with our zone (example.com) and one of another owner (theirs.com).
     *
     * @param  array<string, mixed>  $writes  answers to POST, PUT and DELETE
     */
    private function panel(array $writes = []): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'panel.test/api/v1/dns/zones' => Http::response(['data' => [
                ['id' => 'z-mine', 'domain' => 'Example.com', 'owner_id' => self::OWNER],
                ['id' => 'z-theirs', 'domain' => 'theirs.com', 'owner_id' => self::OWNER + 1],
                ['id' => 'z-nobody', 'domain' => 'nobody.com', 'owner_id' => null],
            ]]),
            'panel.test/api/v1/dns/zones/z-mine/records*' => fn (Request $request) => $request->method() === 'GET'
                ? Http::response(['data' => [
                    ['id' => 1, 'name' => '@', 'type' => 'SOA', 'content' => 'ns1. hostmaster. 1 2 3 4 5', 'ttl' => 3600],
                    ['id' => 2, 'name' => 'example.com', 'type' => 'NS', 'content' => 'ns1.demo.test', 'ttl' => 3600],
                    ['id' => 3, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 3600],
                    ['id' => 4, 'name' => '@', 'type' => 'MX', 'content' => 'mail.example.com', 'ttl' => 3600, 'priority' => 10],
                    ['id' => 5, 'name' => '@', 'type' => 'TXT', 'content' => '"v=spf1 " "-all"', 'ttl' => 3600],
                ]])
                : ($writes[$request->method()] ?? Http::response(['message' => 'OK.'])),
            '*' => Http::response(['message' => 'Not here.'], 404),
        ]);
    }

    /** @param array<string, mixed> $values */
    private function service(array $values = [], ?User $user = null): Service
    {
        return ($user ?? $this->client)->services()->create($values + [
            'plan_id' => $this->plan->id, 'server_id' => $this->server->id, 'external_id' => 'ext-'.Str::random(20), 'panel_user_id' => self::OWNER,
            'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000,
            'status' => 'active', 'activated_at' => now(), 'next_due_at' => now()->addMonth(),
        ]);
    }

    /** @return array<string, mixed> */
    private function record(array $changes = []): array
    {
        return $changes + ['type' => 'A', 'name' => 'blog', 'content' => '192.0.2.9', 'ttl' => 3600];
    }

    private function assertNoWrites(): void
    {
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_one_zone_goes_straight_to_its_records(): void
    {
        $this->panel();
        $service = $this->service();

        $this->actingAs($this->client)->get(route('services.dns.index', $service))->assertRedirect(route('services.dns.show', [$service, 'z-mine']));
        $this->get(route('services.dns.show', [$service, 'z-mine']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('client/dns/Show')
            ->where('zone', ['id' => 'z-mine', 'domain' => 'example.com'])
            ->has('records', 5)
            ->where('records.0.locked', 'The server keeps this record up to date by itself.')
            ->where('records.1.locked', 'The nameservers of the domain itself are set by us.')
            ->where('records.2.locked', null)
            ->where('records.3.priority', 10)
            ->where('records.4.content', 'v=spf1 -all'));
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer dp-api-test'));
    }

    public function test_someone_elses_service_is_not_found_and_nothing_is_sent(): void
    {
        $this->panel();
        $service = $this->service([], User::factory()->create());
        $this->actingAs($this->client);

        $this->get(route('services.dns.index', $service))->assertNotFound();
        $this->get(route('services.dns.show', [$service, 'z-mine']))->assertNotFound();
        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record())->assertNotFound();
        $this->put(route('services.dns.update', [$service, 'z-mine', 3]), $this->record())->assertNotFound();
        $this->delete(route('services.dns.destroy', [$service, 'z-mine', 3]))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_zones_of_another_owner_are_not_found(): void
    {
        $this->panel();
        $service = $this->service();
        $this->actingAs($this->client);

        foreach (['z-theirs', 'z-nobody', 'z-unknown'] as $zone) {
            $this->get(route('services.dns.show', [$service, $zone]))->assertNotFound();
            $this->post(route('services.dns.store', [$service, $zone]), $this->record())->assertNotFound();
            $this->put(route('services.dns.update', [$service, $zone, 3]), $this->record())->assertNotFound();
            $this->delete(route('services.dns.destroy', [$service, $zone, 3]))->assertNotFound();
        }
        $this->assertNoWrites();
    }

    public function test_an_account_without_a_panel_user_owns_nothing(): void
    {
        $this->panel();
        $service = $this->service(['panel_user_id' => null]);

        $this->actingAs($this->client)->get(route('services.dns.index', $service))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('client/dns/Index')->where('problem', null)->has('zones', 0));
        $this->get(route('services.dns.show', [$service, 'z-nobody']))->assertNotFound();
        $this->post(route('services.dns.store', [$service, 'z-nobody']), $this->record())->assertNotFound();
        $this->assertNoWrites();
    }

    public function test_a_record_of_another_zone_is_not_found(): void
    {
        $this->panel();
        $service = $this->service();

        $this->actingAs($this->client)->put(route('services.dns.update', [$service, 'z-mine', 999]), $this->record())->assertNotFound();
        $this->delete(route('services.dns.destroy', [$service, 'z-mine', 999]))->assertNotFound();
        $this->assertNoWrites();
    }

    public function test_records_are_added_changed_and_deleted(): void
    {
        $this->panel();
        $service = $this->service();
        $this->actingAs($this->client);

        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record(['type' => 'MX', 'name' => '@', 'content' => 'mx.example.com', 'priority' => 5]))
            ->assertSessionHasNoErrors()->assertRedirect(route('services.dns.show', [$service, 'z-mine']));
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === 'https://panel.test/api/v1/dns/zones/z-mine/records'
            && $request->data() === ['type' => 'MX', 'name' => '@', 'content' => 'mx.example.com', 'ttl' => 3600, 'priority' => 5]);

        $this->put(route('services.dns.update', [$service, 'z-mine', 3]), $this->record(['priority' => 9]))->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request->url() === 'https://panel.test/api/v1/dns/zones/z-mine/records/3'
            && $request->data() === ['type' => 'A', 'name' => 'blog', 'content' => '192.0.2.9', 'ttl' => 3600]);

        $this->delete(route('services.dns.destroy', [$service, 'z-mine', 3]))->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'https://panel.test/api/v1/dns/zones/z-mine/records/3');
    }

    public function test_locked_records_and_bad_input_are_refused(): void
    {
        $this->panel();
        $service = $this->service();
        $this->actingAs($this->client);

        $this->delete(route('services.dns.destroy', [$service, 'z-mine', 1]))->assertSessionHasErrors('dns');
        $this->put(route('services.dns.update', [$service, 'z-mine', 2]), $this->record())->assertSessionHasErrors('dns');
        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record(['type' => 'NS', 'name' => '@']))->assertSessionHasErrors('name');
        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record(['type' => 'PTR']))->assertSessionHasErrors('type');
        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record(['ttl' => 30]))->assertSessionHasErrors('ttl');
        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record(['type' => 'MX']))->assertSessionHasErrors('priority');
        $this->post(route('services.dns.store', [$service, 'z-mine']), $this->record(['content' => "a\nb"]))->assertSessionHasErrors('content');
        $this->assertNoWrites();
    }

    public function test_only_an_active_service_with_a_token_can_be_edited(): void
    {
        $this->panel();
        $suspended = $this->service(['status' => 'suspended']);
        $this->actingAs($this->client);

        $this->get(route('services.dns.index', $suspended))->assertInertia(fn (Assert $page) => $page->where('problem', 'inactive'));
        $this->post(route('services.dns.store', [$suspended, 'z-mine']), $this->record())
            ->assertSessionHasErrors(['dns' => 'DNS records can be changed only while your hosting is active.']);

        $this->server->update(['api_token' => null]);
        $active = $this->service();
        $this->get(route('services.dns.index', $active))->assertInertia(fn (Assert $page) => $page->where('problem', 'unavailable'));
        $this->post(route('services.dns.store', [$active, 'z-mine']), $this->record())->assertSessionHasErrors('dns');
        Http::assertNothingSent();
    }

    public function test_dpanels_own_messages_go_to_the_right_field(): void
    {
        $this->panel(['POST' => Http::response(['message' => 'The given data was invalid.', 'errors' => ['content' => ['Not an IPv4 address.'], 'zone' => ['Busy.']]], 422)]);
        $service = $this->service();

        $this->actingAs($this->client)->post(route('services.dns.store', [$service, 'z-mine']), $this->record())
            ->assertSessionHasErrors(['content' => 'Not an IPv4 address.', 'dns' => 'Busy.']);
    }

    public function test_a_failing_panel_is_reported_and_explained(): void
    {
        Exceptions::fake();
        $this->panel(['POST' => Http::response(['message' => 'Server Error'], 500)]);
        $service = $this->service();

        $this->actingAs($this->client)->post(route('services.dns.store', [$service, 'z-mine']), $this->record())
            ->assertSessionHasErrors(['dns' => 'The server could not save this right now. Try again in a minute.']);
        Exceptions::assertReported(DpanelException::class);
    }

    public function test_a_panel_that_is_down_shows_a_friendly_page(): void
    {
        Exceptions::fake();
        Http::fake(['*' => Http::response('down', 503)]);
        $service = $this->service();

        $this->actingAs($this->client)->get(route('services.dns.index', $service))->assertOk()->assertInertia(fn (Assert $page) => $page->where('problem', 'offline'));
        $this->get(route('services.dns.show', [$service, 'z-mine']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('problem', 'offline'));
        Exceptions::assertReported(DpanelException::class);
    }
}
