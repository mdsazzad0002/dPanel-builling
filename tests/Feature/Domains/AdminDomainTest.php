<?php

namespace Tests\Feature\Domains;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Jobs\FulfilDomainOrder;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\User;
use App\Notifications\DomainChanged;
use App\Services\Domains\RegistrarException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

class AdminDomainTest extends DomainTestCase
{
    /** A paid order that failed at the registrar. */
    private function stuck(Domain $domain, DomainAction $action = DomainAction::Register, array $values = []): DomainOrder
    {
        return $this->domainOrder($domain, $action, $values + ['error' => 'The registrar said no.']);
    }

    public function test_clients_cannot_reach_any_of_it(): void
    {
        $domain = $this->domain();
        $order = $this->stuck($domain);
        $this->actingAs($this->client);

        $this->get(route('admin.domains.index'))->assertForbidden();
        $this->get(route('admin.domains.show', $domain))->assertForbidden();
        $this->post(route('admin.domains.sync', $domain))->assertForbidden();
        $this->post(route('admin.domains.close', $domain))->assertForbidden();
        $this->put(route('admin.domains.nameservers', $domain), ['nameservers' => "ns1.a.test\nns2.a.test"])->assertForbidden();
        $this->post(route('admin.domain-orders.retry', $order))->assertForbidden();
        $this->post(route('admin.domain-orders.done', $order), ['expires_at' => now()->addYear()->toDateString()])->assertForbidden();
        $this->assertSame(DomainStatus::Active, $domain->fresh()->status);
    }

    public function test_the_list_filters_and_searches(): void
    {
        $other = User::factory()->create(['name' => 'Rahim Uddin', 'email' => 'rahim@shop.test']);
        $problem = $this->domain(['name' => 'broken.com', 'status' => DomainStatus::Pending, 'expires_at' => null]);
        $this->stuck($problem);
        $this->domain(['name' => 'fine.com']);
        $this->domain(['name' => 'rahim.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual'], $other);
        $closed = $this->domain(['name' => 'old.com', 'status' => DomainStatus::Closed]);
        $this->stuck($closed);
        $this->actingAs($this->admin);

        $this->get(route('admin.domains.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/domains/Index')->has('domains.data', 4)->where('counts.attention', 1)->where('counts.closed', 1));
        $this->get(route('admin.domains.index', ['filter' => 'attention']))->assertInertia(fn (Assert $page) => $page
            ->has('domains.data', 1)->where('domains.data.0.name', 'broken.com')->where('domains.data.0.needs_attention', true));
        $this->get(route('admin.domains.index', ['filter' => 'closed']))->assertInertia(fn (Assert $page) => $page
            ->has('domains.data', 1)->where('domains.data.0.needs_attention', false));
        $this->get(route('admin.domains.index', ['search' => 'Rahim']))->assertInertia(fn (Assert $page) => $page
            ->has('domains.data', 1)->where('domains.data.0.customer.email', 'rahim@shop.test'));
        $this->get(route('admin.domains.index', ['search' => '%']))->assertInertia(fn (Assert $page) => $page->has('domains.data', 0));
        $this->get(route('admin.domains.index', ['filter' => 'nonsense']))->assertInertia(fn (Assert $page) => $page
            ->where('list.filter', '')->has('domains.data', 4));
    }

    public function test_the_page_shows_waiting_orders_but_not_the_auth_code(): void
    {
        $domain = $this->domain(['status' => DomainStatus::Transferring, 'expires_at' => null]);
        $order = $this->stuck($domain, DomainAction::Transfer, ['auth_code' => 'Code-123']);

        $this->actingAs($this->admin)->get(route('admin.domains.show', $domain))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/domains/Show')
            ->has('waiting', 1)->where('waiting.0.id', $order->id)->where('waiting.0.has_auth_code', true)
            ->where('waiting.0.error', 'The registrar said no.')->missing('waiting.0.auth_code')
            ->missing('auth_codes')->where('owner.email', 'owner@example.test')
            ->reloadOnly('auth_codes', fn (Assert $reload) => $reload->where("auth_codes.{$order->id}", 'Code-123')));
    }

    public function test_try_again_clears_the_error_and_queues_the_order(): void
    {
        Queue::fake([FulfilDomainOrder::class]);
        $domain = $this->domain(['status' => DomainStatus::Transferring, 'expires_at' => null]);
        $order = $this->stuck($domain, DomainAction::Transfer, ['auth_code' => 'old']);

        $this->actingAs($this->admin)->post(route('admin.domain-orders.retry', $order), ['auth_code' => 'new-code'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.domains.show', $domain));

        $order->refresh();
        $this->assertNull($order->error);
        $this->assertSame('new-code', $order->auth_code);
        Queue::assertPushed(FulfilDomainOrder::class, 1);

        // Now it has no error, so there is nothing to try again.
        $this->post(route('admin.domain-orders.retry', $order))->assertSessionHasErrors(['domain' => 'There is nothing to try again.']);
        Queue::assertPushed(FulfilDomainOrder::class, 1);
    }

    public function test_try_again_is_refused_when_it_cannot_help(): void
    {
        Queue::fake([FulfilDomainOrder::class]);
        $manual = $this->domain(['name' => 'example.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual', 'status' => DomainStatus::Pending, 'expires_at' => null]);
        $closed = $this->domain(['name' => 'old.com', 'status' => DomainStatus::Closed]);
        $unpaid = $this->domain(['name' => 'unpaid.com', 'status' => DomainStatus::Pending, 'expires_at' => null]);
        $this->actingAs($this->admin);

        $this->post(route('admin.domain-orders.retry', $this->stuck($manual)))->assertSessionHasErrors(['domain' => 'Do this by hand at the registrar, then mark it as done.']);
        $this->post(route('admin.domain-orders.retry', $this->stuck($closed)))->assertSessionHasErrors('domain');
        $this->post(route('admin.domain-orders.retry', $this->domainOrder($unpaid, DomainAction::Register, ['error' => 'x'], 'pending')))->assertSessionHasErrors('domain');

        Queue::assertNothingPushed();
        $this->assertSame(3, DomainOrder::query()->whereNotNull('error')->count());
    }

    public function test_a_manual_order_is_marked_as_done(): void
    {
        $domain = $this->domain(['name' => 'example.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual', 'status' => DomainStatus::Pending, 'expires_at' => null, 'registered_at' => null]);
        $order = $this->domainOrder($domain, DomainAction::Register);
        $this->actingAs($this->admin);

        $this->post(route('admin.domain-orders.done', $order), ['expires_at' => now()->toDateString()])->assertSessionHasErrors('expires_at');
        $this->post(route('admin.domain-orders.done', $order), ['expires_at' => now()->addYears(12)->toDateString()])->assertSessionHasErrors('expires_at');
        $this->assertSame(DomainStatus::Pending, $domain->fresh()->status);

        $end = now()->addYear()->toDateString();
        $this->post(route('admin.domain-orders.done', $order), ['expires_at' => $end])->assertSessionHasNoErrors();
        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame($end, $domain->expires_at?->toDateString());
        $this->assertNotNull($order->fresh()->fulfilled_at);

        $this->post(route('admin.domain-orders.done', $order), ['expires_at' => $end])->assertSessionHasErrors(['domain' => 'This order is not waiting.']);
    }

    public function test_sync_takes_over_the_registrar_end_date(): void
    {
        $domain = $this->domain();
        $this->registrar->put('example.com', $later = now()->addYears(2)->startOfSecond()->toImmutable());

        $this->actingAs($this->admin)->post(route('admin.domains.sync', $domain))->assertSessionHasNoErrors();
        $this->assertEquals($later, $domain->fresh()->expires_at);

        $manual = $this->domain(['name' => 'example.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual']);
        $this->post(route('admin.domains.sync', $manual))->assertSessionHasErrors('domain');
    }

    public function test_nameservers_go_to_the_registrar_or_are_noted_for_manual_ones(): void
    {
        $domain = $this->domain();
        $manual = $this->domain(['name' => 'example.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual']);
        $this->actingAs($this->admin);

        $this->put(route('admin.domains.nameservers', $domain), ['nameservers' => "ns1.a.test\nNS2.a.test"])->assertSessionHasNoErrors();
        $this->assertSame([['nameservers', 'example.com', ['ns1.a.test', 'ns2.a.test']]], $this->registrar->calls);

        $this->put(route('admin.domains.nameservers', $manual), ['nameservers' => 'ns1.b.test, ns2.b.test'])->assertSessionHasNoErrors();
        $this->assertSame(['ns1.b.test', 'ns2.b.test'], $manual->fresh()->nameservers);
        $this->assertSame(1, count($this->registrar->calls));
        Notification::assertSentTo($this->client, DomainChanged::class, 2);

        $this->put(route('admin.domains.nameservers', $domain), ['nameservers' => 'ns1.a.test'])->assertSessionHasErrors('nameservers');
    }

    public function test_registrar_errors_are_shown_to_the_staff(): void
    {
        $domain = $this->domain();
        $this->registrar->failBefore = new RegistrarException('Insufficient funds in the reseller account.', refused: true);

        $this->actingAs($this->admin)->put(route('admin.domains.nameservers', $domain), ['nameservers' => "ns1.a.test\nns2.a.test"])
            ->assertSessionHasErrors(['domain' => 'Insufficient funds in the reseller account.']);
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $domain->fresh()->nameservers);
    }

    public function test_closing_frees_the_name_once(): void
    {
        $domain = $this->domain();

        $this->actingAs($this->admin)->post(route('admin.domains.close', $domain), ['note' => 'Moved away.'])->assertSessionHasNoErrors();
        $domain->refresh();
        $this->assertSame(DomainStatus::Closed, $domain->status);
        $this->assertNull($domain->claim);
        $this->assertSame([], $this->registrar->calls);
        $this->assertSame('Moved away.', $domain->events()->where('action', 'closed')->value('note'));

        $this->post(route('admin.domains.close', $domain))->assertSessionHasErrors(['domain' => 'This domain is already closed.']);
    }

    public function test_the_dashboard_counts_domains_to_do_and_shows_only_own_domains(): void
    {
        $this->stuck($this->domain(['name' => 'broken.com', 'status' => DomainStatus::Pending, 'expires_at' => null]));
        $soon = $this->domain(['name' => 'soon.com', 'expires_at' => now()->addMonth()->startOfSecond()]);
        $this->domain(['name' => 'gone.com', 'status' => DomainStatus::Closed]);
        $this->domain(['name' => 'theirs.com'], User::factory()->create());

        $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('staff.domains', 1)->has('domains', 0));
        $this->actingAs($this->client)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('staff', null)->has('domains', 2)
            ->where('domains.0.id', $soon->id)->where('domains.1.name', 'broken.com'));
    }
}
