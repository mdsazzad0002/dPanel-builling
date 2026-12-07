<?php

namespace Tests\Feature\Billing;

use App\Enums\ServiceStatus;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Billing\ServiceRenewer;
use Inertia\Testing\AssertableInertia as Assert;

class TaxTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::write(['tax_name' => 'VAT', 'tax_rate' => '15']);
        TaxRate::query()->create(['country' => 'DE', 'name' => 'MwSt', 'rate' => 1900]);
        TaxRate::query()->create(['country' => 'US', 'rate' => 0]);
    }

    public function test_the_country_in_the_order_form_decides(): void
    {
        $quote = fn (array $query) => $this->actingAs($this->client)->get(route('checkout.show', [$this->plan, ...$query]));
        $quote([])->assertInertia(fn (Assert $page) => $page->where('quote.total', 115000));
        $quote(['country' => 'DE'])->assertInertia(fn (Assert $page) => $page->where('quote.total', 119000)->where('quote.tax_name', 'MwSt'));
        $quote(['country' => 'US'])->assertInertia(fn (Assert $page) => $page->where('quote.total', 100000)->where('quote.tax_name', null));
        $quote(['country' => 'XX'])->assertInertia(fn (Assert $page) => $page->where('quote.total', 115000));

        $this->order(['country' => 'DE', 'total' => 115000])->assertSessionHasErrors('order');
        $this->order(['country' => 'DE', 'total' => 119000])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame(['MwSt', 1900, 19000], [$invoice->tax_name, $invoice->tax_rate, $invoice->tax]);
        // A new request loads the customer again.
        $this->client->refresh();
        $quote([])->assertInertia(fn (Assert $page) => $page->where('quote.total', 119000));
    }

    public function test_a_renewal_uses_the_country_of_the_customer(): void
    {
        $this->client->profile()->create(['phone' => '+491700000000', 'address' => 'x', 'city' => 'Berlin', 'country' => 'DE']);
        $service = new Service(['status' => ServiceStatus::Active, 'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000, 'external_id' => 'x-1', 'next_due_at' => now()->addDays(3)]);
        $service->user_id = $this->client->id;
        $service->save();

        $this->assertSame(119000, app(ServiceRenewer::class)->invoice($service)?->total);
    }

    public function test_admins_set_the_tax_of_a_country(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('admin.tax-rates.store'), ['country' => 'FR', 'rate' => '101'])->assertSessionHasErrors('rate');
        $this->post(route('admin.tax-rates.store'), ['country' => 'XX', 'rate' => '1'])->assertSessionHasErrors('country');
        $this->post(route('admin.tax-rates.store'), ['country' => 'DE', 'rate' => '7.5'])->assertSessionHasNoErrors();
        $this->assertSame(['name' => 'VAT', 'rate' => 750], TaxRate::in('DE'));
        $this->get(route('admin.billing.edit'))->assertInertia(fn (Assert $page) => $page->where('tax_rates.0', ['country' => 'DE', 'name' => null, 'rate' => '7.50']));
        $this->delete(route('admin.tax-rates.destroy', 'DE'))->assertSessionHasNoErrors();
        $this->assertSame(1500, TaxRate::in('DE')['rate']);
    }
}
