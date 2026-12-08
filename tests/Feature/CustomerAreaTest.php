<?php

namespace Tests\Feature;

use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Domains\DomainTestCase;

class CustomerAreaTest extends DomainTestCase
{
    public function test_hosting_can_be_filtered_searched_and_sorted(): void
    {
        $this->hosting('Beta');
        $this->hosting('Alpha');
        $this->hosting('Gamma', 'failed');
        $this->hosting('Not yours', 'active', User::factory()->create());
        $this->actingAs($this->client);

        $this->assertSame(['Gamma', 'Alpha', 'Beta'], $this->names('services', 'plan_name'));
        $this->assertSame(['Alpha', 'Beta'], $this->names('services', 'plan_name', ['filter' => 'active', 'sort' => 'plan_name']));
        $this->assertSame(['Gamma', 'Beta', 'Alpha'], $this->names('services', 'plan_name', ['sort' => 'plan_name', 'direction' => 'desc']));
        // To the customer, one that failed is still being set up.
        $this->assertSame(['Gamma'], $this->names('services', 'plan_name', ['filter' => 'pending']));
        $this->assertSame(['Alpha'], $this->names('services', 'plan_name', ['search' => 'lph']));
        $this->assertSame([], $this->names('services', 'plan_name', ['search' => '%']));
        $this->assertSame([], $this->names('services', 'plan_name', ['search' => 'Not yours']));

        $this->get(route('services.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['' => 3, 'active' => 2, 'pending' => 1, 'suspended' => 0, 'terminated' => 0]));
    }

    public function test_domains_can_be_filtered_searched_and_sorted(): void
    {
        $this->domain(['name' => 'beta.com']);
        $this->domain(['name' => 'alpha.com', 'expires_at' => now()->addDays(5)]);
        $this->domain(['name' => 'closed.com', 'status' => DomainStatus::Closed]);
        $this->domain(['name' => 'other.com'], User::factory()->create());
        $this->actingAs($this->client);

        $this->assertSame(['alpha.com', 'beta.com', 'closed.com'], $this->names('domains', 'name'));
        $this->assertSame(['closed.com', 'beta.com', 'alpha.com'], $this->names('domains', 'name', ['sort' => 'name', 'direction' => 'desc']));
        $this->assertSame(['closed.com'], $this->names('domains', 'name', ['filter' => 'closed']));
        $this->assertSame(['beta.com'], $this->names('domains', 'name', ['search' => 'bet']));
        $this->assertSame([], $this->names('domains', 'name', ['search' => 'other']));

        $this->get(route('domains.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['' => 3, 'active' => 2, 'pending' => 0, 'expired' => 0, 'closed' => 1])
            ->where('domains.data.0.can_renew', true)->where('domains.data.2.can_renew', false));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('counts', ['services' => 0, 'domains' => 2, 'ending' => 1]));
    }

    public function test_invoices_can_be_filtered_and_searched(): void
    {
        $this->bill('INV-1', InvoiceStatus::Unpaid, 5);
        $this->bill('INV-2', InvoiceStatus::Unpaid, -5);
        $this->bill('INV-3', InvoiceStatus::Paid, -9);
        $this->bill('INV-4', InvoiceStatus::Unpaid, -5, User::factory()->create());
        $this->actingAs($this->client);

        $this->assertSame(['INV-3', 'INV-2', 'INV-1'], $this->names('invoices', 'number'));
        $this->assertSame(['INV-2', 'INV-1'], $this->names('invoices', 'number', ['filter' => 'unpaid']));
        $this->assertSame(['INV-2'], $this->names('invoices', 'number', ['filter' => 'overdue']));
        $this->assertSame(['INV-3', 'INV-2', 'INV-1'], $this->names('invoices', 'number', ['sort' => 'due_at']));
        $this->assertSame(['INV-1'], $this->names('invoices', 'number', ['search' => 'Plan of INV-1']));
        $this->assertSame([], $this->names('invoices', 'number', ['search' => 'INV-4']));

        $this->get(route('invoices.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['' => 3, 'unpaid' => 2, 'overdue' => 1, 'paid' => 1, 'refunded' => 0, 'cancelled' => 0])
            ->where('unpaid_invoices', 2));
    }

    public function test_a_strange_address_shows_the_whole_list(): void
    {
        $this->hosting('Basic');
        $this->actingAs($this->client);

        $this->assertSame(['Basic'], $this->names('services', 'plan_name', ['filter' => 'x', 'sort' => 'user_id', 'direction' => 'x', 'search' => ['a']]));
    }

    public function test_the_search_finds_only_what_is_your_own(): void
    {
        $service = $this->hosting('Shop plan');
        $domain = $this->domain(['name' => 'shop.com']);
        $invoice = $this->bill('SHOP-1', InvoiceStatus::Paid, 5);
        $other = User::factory()->create();
        $this->hosting('Shop of another', 'active', $other);
        $this->domain(['name' => 'shop-other.com'], $other);
        $this->bill('SHOP-2', InvoiceStatus::Paid, 5, $other);

        $this->getJson(route('search', ['search' => 'shop']))->assertUnauthorized();
        $this->actingAs($this->client)->getJson(route('search', ['search' => 'shop']))->assertOk()->assertExactJson([
            ['type' => 'service', 'title' => 'Shop plan', 'detail' => null, 'url' => "/services/{$service->id}"],
            ['type' => 'domain', 'title' => 'shop.com', 'detail' => null, 'url' => "/domains/{$domain->id}"],
            ['type' => 'invoice', 'title' => 'SHOP-1', 'detail' => 'Plan of SHOP-1', 'url' => "/invoices/{$invoice->id}"],
        ]);
        $this->getJson(route('search', ['search' => 's']))->assertExactJson([]);
    }

    public function test_automatic_renewal_can_be_switched_in_the_list(): void
    {
        $domain = $this->domain();
        $list = route('domains.index', ['filter' => 'active']);

        $this->actingAs($this->client)->from($list)->put(route('domains.auto-renew', $domain), ['auto_renew' => false, 'stay' => true])->assertRedirect($list);
        $this->assertFalse($domain->fresh()->auto_renew);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function names(string $list, string $column, array $query = []): array
    {
        return array_column($this->get(route("{$list}.index", $query))->assertOk()->inertiaProps("{$list}.data"), $column);
    }

    private function hosting(string $plan, string $status = 'active', ?User $user = null): Service
    {
        return ($user ?? $this->client)->services()->create([
            'external_id' => Str::uuid()->toString(), 'plan_name' => $plan, 'package_slug' => 'starter',
            'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000, 'status' => $status,
        ]);
    }

    private function bill(string $number, InvoiceStatus $status, int $dueInDays, ?User $user = null): Invoice
    {
        $invoice = ($user ?? $this->client)->invoices()->create([
            'number' => $number, 'status' => $status, 'currency' => 'BDT', 'subtotal' => 100000, 'total' => 100000,
            'seller' => [], 'client' => [], 'due_at' => now()->addDays($dueInDays),
        ]);
        $invoice->items()->create(['description' => "Plan of {$number}", 'amount' => 100000]);

        return $invoice;
    }
}
