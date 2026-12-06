<?php

namespace Tests\Feature\Domains;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Models\Invoice;
use App\Notifications\AutomationNeedsAttention;
use Illuminate\Support\Facades\Notification;

class DomainAutoRenewTest extends DomainTestCase
{
    public function test_a_domain_with_automatic_renewal_gets_one_invoice_30_days_before_it_ends(): void
    {
        $domain = $this->domain(['expires_at' => now()->addDays(31)]);
        $this->domain(['name' => 'off.com', 'auto_renew' => false, 'expires_at' => now()->addDays(10)]);
        $this->domain(['name' => 'gone.com', 'status' => DomainStatus::Closed, 'expires_at' => now()->addDays(10)]);

        $this->artisan('billing:automate')->assertSuccessful();
        $this->assertSame(0, Invoice::query()->count());

        $this->travel(2)->days();
        $this->artisan('billing:automate')->assertSuccessful();
        $this->artisan('billing:automate')->assertSuccessful();

        $invoice = Invoice::query()->sole();
        $this->assertSame($this->client->id, $invoice->user_id);
        $this->assertSame(180000, $invoice->total);
        $order = $domain->orders()->sole();
        $this->assertSame(DomainAction::Renew, $order->action);
        $this->assertSame(1, $order->years);
    }

    public function test_the_staff_hear_once_when_there_is_no_renewal_price(): void
    {
        $this->domain(['currency' => 'USD', 'expires_at' => now()->addDays(5)]);
        $this->com->prices()->where('currency', 'USD')->delete();

        $this->artisan('billing:automate')->assertSuccessful();
        $this->artisan('billing:automate')->assertSuccessful();

        $this->assertSame(0, Invoice::query()->count());
        Notification::assertSentToTimes($this->admin, AutomationNeedsAttention::class, 1);
    }
}
