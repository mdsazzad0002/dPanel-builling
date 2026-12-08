<?php

namespace Tests\Feature;

use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Domains\DomainTestCase;

class AdminAreaTest extends DomainTestCase
{
    public function test_the_search_finds_things_of_every_customer_by_name_too(): void
    {
        $karim = User::factory()->create(['name' => 'Karim Uddin', 'email' => 'karim@shop.test']);
        $domain = $this->domain(['name' => 'karim.com'], $karim);
        $this->domain(['name' => 'else.com']);
        $invoice = $this->bill($karim);

        $this->actingAs($this->admin)->getJson(route('admin.search', ['search' => 'Karim U']))->assertOk()
            ->assertJsonFragment(['type' => 'domain', 'title' => 'karim.com', 'detail' => 'Karim Uddin, karim@shop.test', 'url' => "/admin/domains/{$domain->id}"])
            ->assertJsonFragment(['type' => 'invoice', 'title' => $invoice->number, 'detail' => 'Karim Uddin, karim@shop.test', 'url' => "/admin/invoices/{$invoice->id}"])
            ->assertJsonMissing(['title' => 'else.com']);
        $this->getJson(route('admin.search', ['search' => '%%']))->assertExactJson([]);
        $this->getJson(route('admin.search', ['search' => 'k']))->assertExactJson([]);
    }

    public function test_only_admins_get_the_search_and_the_numbers_of_the_staff(): void
    {
        $this->domain();

        $this->getJson(route('admin.search', ['search' => 'example']))->assertUnauthorized();
        $this->actingAs($this->client)->getJson(route('admin.search', ['search' => 'example']))->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('staff_todo', null)->where('latest', null));
        $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('staff_todo', ['services' => 0, 'domains' => 0, 'invoices' => 0, 'transfers' => 0])->has('latest.invoices', 0)->has('latest.servers'));
    }

    public function test_the_menu_counts_payments_to_check_and_the_list_marks_them(): void
    {
        $invoice = $this->bill($this->client);
        $invoice->payments()->create(['gateway' => 'manual', 'reference' => 'ref-1', 'status' => 'review', 'currency' => 'BDT', 'amount' => 100000]);

        $this->actingAs($this->admin)->get(route('admin.invoices.index', ['filter' => 'review']))->assertInertia(fn (Assert $page) => $page
            ->where('staff_todo.invoices', 1)->has('invoices.data', 1)->where('invoices.data.0.in_review', true)
            ->where('counts', ['' => 1, 'review' => 1, 'unpaid' => 1, 'overdue' => 0, 'paid' => 0, 'refunded' => 0, 'cancelled' => 0]));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('latest.invoices.0.number', $invoice->number)->where('latest.invoices.0.customer', $this->client->name));
    }

    public function test_the_lists_can_be_sorted(): void
    {
        $this->domain(['name' => 'b.com', 'expires_at' => now()->addYear()]);
        $this->domain(['name' => 'a.com', 'status' => DomainStatus::Closed]);
        $this->domain(['name' => 'c.com']);
        $this->actingAs($this->admin);
        $names = fn (array $query) => array_column($this->get(route('admin.domains.index', $query))->assertOk()->inertiaProps('domains.data'), 'name');

        $this->assertSame(['c.com', 'a.com', 'b.com'], $names([]));
        $this->assertSame(['a.com', 'b.com', 'c.com'], $names(['sort' => 'name']));
        $this->assertSame(['c.com', 'b.com', 'a.com'], $names(['sort' => 'name', 'direction' => 'desc']));
        $this->assertSame(['c.com', 'a.com', 'b.com'], $names(['sort' => 'user_id']));
    }

    private function bill(User $user): Invoice
    {
        return $user->invoices()->create([
            'number' => 'INV-1', 'status' => InvoiceStatus::Unpaid, 'currency' => 'BDT', 'subtotal' => 100000, 'total' => 100000,
            'seller' => [], 'client' => [], 'due_at' => now()->addWeek(),
        ]);
    }
}
