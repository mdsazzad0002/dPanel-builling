<?php

namespace Tests\Feature\Domains;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Models\DomainEvent;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\DomainChanged;
use App\Services\Domains\RegistrarException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

class ClientDomainTest extends DomainTestCase
{
    private function confirmed(): static
    {
        return $this->actingAs($this->client)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_customers_see_only_their_own_domains(): void
    {
        $mine = $this->domain();
        $this->domain(['name' => 'other.com'], User::factory()->create());

        $this->actingAs($this->client)->get(route('domains.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('client/domains/Index')->has('domains.data', 1)->where('domains.data.0.id', $mine->id));
    }

    public function test_the_domain_of_someone_else_does_not_exist(): void
    {
        $domain = $this->domain([], User::factory()->create());
        $this->actingAs($this->client)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('domains.show', $domain))->assertNotFound();
        $this->put(route('domains.nameservers', $domain), ['nameservers' => ['ns1.a.test', 'ns2.a.test']])->assertNotFound();
        $this->put(route('domains.auto-renew', $domain), ['auto_renew' => false])->assertNotFound();
        $this->post(route('domains.renew', $domain), ['years' => 1, 'total' => 180000])->assertNotFound();
        $this->put(route('domains.lock', $domain), ['locked' => false])->assertNotFound();
        $this->post(route('domains.code', $domain))->assertNotFound();

        $this->assertSame([], $this->registrar->calls);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertTrue($domain->fresh()->auto_renew);
    }

    public function test_guests_must_log_in(): void
    {
        $domain = $this->domain();

        $this->get(route('domains.index'))->assertRedirect(route('login'));
        $this->get(route('domains.show', $domain))->assertRedirect(route('login'));
        $this->post(route('domains.renew', $domain))->assertRedirect(route('login'));
    }

    public function test_the_page_shows_renewals_and_what_can_be_done(): void
    {
        $domain = $this->domain();

        $this->actingAs($this->client)->get(route('domains.show', $domain))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('client/domains/Show')
                ->where('domain.name', 'example.com')->where('can_manage', true)->where('is_by_hand', false)
                ->where('is_confirmed', false)->where('open_renewal', null)
                ->where('renewals.0.years', 1)->where('renewals.0.total', 180000)
                ->where('our_nameservers', ['ns1.demo.test', 'ns2.demo.test'])
                ->missing('domain.claim')->missing('domain.user_id'));
    }

    public function test_a_domain_done_by_hand_cannot_be_managed(): void
    {
        $domain = $this->domain(['name' => 'example.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual']);

        $this->actingAs($this->client)->get(route('domains.show', $domain))->assertInertia(fn (Assert $page) => $page
            ->where('can_manage', false)->where('is_by_hand', true));
        $this->put(route('domains.nameservers', $domain), ['nameservers' => ['ns1.a.test', 'ns2.a.test']])
            ->assertSessionHasErrors(['domain' => 'We do this by hand for this domain. Contact us.']);
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $domain->fresh()->nameservers);
    }

    public function test_nameservers_are_changed_at_the_registrar(): void
    {
        $domain = $this->domain();

        $this->actingAs($this->client)->put(route('domains.nameservers', $domain), ['nameservers' => [' NS1.Host.test ', 'ns2.host.test', '']])
            ->assertRedirect(route('domains.show', $domain))->assertSessionHasNoErrors();

        $this->assertSame([['nameservers', 'example.com', ['ns1.host.test', 'ns2.host.test']]], $this->registrar->calls);
        $this->assertSame(['ns1.host.test', 'ns2.host.test'], $domain->fresh()->nameservers);
        Notification::assertSentTo($this->client, DomainChanged::class);
    }

    public function test_wrong_nameservers_are_refused(): void
    {
        $domain = $this->domain();

        foreach ([['ns1.host.test'], ['ns1.host.test', 'ns1.host.test'], ['ns1.host.test', 'not a host'], array_map(fn ($i) => "ns{$i}.host.test", range(1, 7))] as $nameservers) {
            $this->actingAs($this->client)->put(route('domains.nameservers', $domain), ['nameservers' => $nameservers])->assertSessionHasErrors('nameservers');
        }
        $this->assertSame([], $this->registrar->calls);
    }

    public function test_a_registrar_error_is_reported_and_not_shown(): void
    {
        Exceptions::fake();
        $domain = $this->domain();
        $this->registrar->failBefore = new RegistrarException('Reseller 123 has no money left.', refused: true);

        $this->actingAs($this->client)->put(route('domains.nameservers', $domain), ['nameservers' => ['ns1.host.test', 'ns2.host.test']])
            ->assertSessionHasErrors(['domain' => 'This did not work right now. Try again in a few minutes, or contact us.']);

        Exceptions::assertReported(RegistrarException::class);
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $domain->fresh()->nameservers);
        $this->assertSame(0, DomainEvent::query()->count());
    }

    public function test_the_lock_and_the_code_need_the_password(): void
    {
        $domain = $this->domain();

        $this->actingAs($this->client)->put(route('domains.lock', $domain), ['locked' => false])->assertRedirect(route('password.confirm'));
        $this->post(route('domains.code', $domain))->assertRedirect(route('password.confirm'));

        $this->assertSame([], $this->registrar->calls);
        $this->assertTrue($domain->fresh()->is_locked);
    }

    public function test_the_code_is_shown_once_and_only_when_unlocked(): void
    {
        $domain = $this->domain();

        $this->confirmed()->post(route('domains.code', $domain))->assertSessionHasErrors(['domain' => 'Unlock the domain first.']);
        $this->assertSame([], $this->registrar->calls);

        $this->put(route('domains.lock', $domain), ['locked' => false])->assertSessionHasNoErrors();
        $this->assertFalse($domain->fresh()->is_locked);

        $response = $this->post(route('domains.code', $domain))->assertRedirect(route('domains.show', $domain))->assertInertiaFlash('auth_code', 'SECRET-CODE');
        $this->assertStringNotContainsString('SECRET-CODE', (string) $response->headers->get('Location'));
        $this->get(route('domains.show', $domain))->assertInertia(fn (Assert $page) => $page->hasFlash('auth_code', 'SECRET-CODE'));
        $this->get(route('domains.show', $domain))->assertInertia(fn (Assert $page) => $page->missingFlash('auth_code'));

        $this->assertSame(['lock', 'code'], array_column($this->registrar->calls, 0));
        $this->assertSame(['unlocked', 'code_shown'], DomainEvent::query()->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString('SECRET-CODE', DomainEvent::query()->pluck('note')->implode(' '));
    }

    public function test_automatic_renewal_can_be_switched_off(): void
    {
        $domain = $this->domain();

        $this->actingAs($this->client)->put(route('domains.auto-renew', $domain), ['auto_renew' => false])->assertSessionHasNoErrors();
        $this->assertFalse($domain->fresh()->auto_renew);

        $closed = $this->domain(['name' => 'gone.com', 'status' => DomainStatus::Closed, 'auto_renew' => false]);
        $this->put(route('domains.auto-renew', $closed), ['auto_renew' => true])->assertSessionHasErrors('domain');
        $this->assertFalse($closed->fresh()->auto_renew);
    }

    public function test_a_renewal_makes_an_invoice_once(): void
    {
        $domain = $this->domain();

        $this->actingAs($this->client)->post(route('domains.renew', $domain), ['years' => 1, 'total' => 999])
            ->assertSessionHasErrors(['domain' => 'The price has changed. Check the new total and order again.']);
        $this->assertSame(0, Invoice::query()->count());

        $invoice = null;
        $this->post(route('domains.renew', $domain), ['years' => 2, 'total' => 360000])
            ->assertRedirect(route('invoices.show', $invoice = Invoice::query()->sole()));
        $this->assertSame(360000, $invoice->total);
        $this->assertSame(DomainAction::Renew, $domain->orders()->sole()->action);

        $this->get(route('domains.show', $domain))->assertInertia(fn (Assert $page) => $page
            ->where('open_renewal', ['years' => 2, 'unpaid_invoice' => $invoice->id])->has('renewals', 0));
        $this->post(route('domains.renew', $domain), ['years' => 1, 'total' => 180000])->assertSessionHasErrors('domain');
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_refused_actions_change_nothing(): void
    {
        $domain = $this->domain(['status' => DomainStatus::Pending, 'expires_at' => null, 'registered_at' => null]);

        $this->confirmed()->put(route('domains.lock', $domain), ['locked' => false])->assertSessionHasErrors('domain');
        $this->post(route('domains.code', $domain))->assertSessionHasErrors('domain');
        $this->post(route('domains.renew', $domain), ['years' => 1, 'total' => 180000])->assertSessionHasErrors('domain');

        $this->assertSame([], $this->registrar->calls);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertEquals($domain->only(['status', 'is_locked']), Domain::query()->find($domain->id)?->only(['status', 'is_locked']));
    }
}
