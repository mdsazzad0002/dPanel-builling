<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\Services\Billing\PaymentRecorder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

class CheckoutTest extends BillingTestCase
{
    public function test_an_order_makes_an_invoice_that_later_changes_do_not_touch(): void
    {
        Setting::write(['company_name' => 'Acme', 'invoice_prefix' => 'AC/', 'tax_name' => 'VAT', 'tax_rate' => '7.5', 'invoice_due_days' => '3']);
        $this->order(['currency' => 'USD', 'cycle' => 'annually', 'total' => 2686])->assertSessionHasNoErrors();

        $invoice = Invoice::query()->sole();
        $this->assertSame([2499, 0, 187, 2686], [$invoice->subtotal, $invoice->discount, $invoice->tax, $invoice->total]);
        $this->assertSame('AC/'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT), $invoice->number);
        $this->assertTrue($invoice->due_at?->isSameDay(now()->addDays(3)));
        $this->assertSame([1999, 500], $invoice->items->pluck('amount')->all());
        $this->assertSame(Server::query()->value('id'), $invoice->order?->items[0]->server_id);
        Notification::assertSentTo($this->client, InvoiceCreated::class);

        Setting::write(['company_name' => 'Other']);
        $this->plan->delete();
        $this->assertSame('Acme', $invoice->refresh()->seller['name']);
        $this->assertSame('Basic', $invoice->order?->items()->sole()->plan_name);
    }

    public function test_the_customer_never_pays_another_price_than_they_saw(): void
    {
        $this->plan->prices()->where('currency', 'BDT')->update(['amount' => 120000]);
        $this->order()->assertSessionHasErrors('order');
        $this->order(['cycle' => 'annually'])->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_one_customer_gets_one_account_on_a_server(): void
    {
        $first = $this->invoice();
        $this->order()->assertSessionHasErrors('order');

        $second = $this->addServer();
        $this->order()->assertSessionHasNoErrors();
        $this->assertSame($second->id, Order::query()->latest('id')->firstOrFail()->items[0]->server_id);

        // A cancelled order frees its server again.
        app(PaymentRecorder::class)->cancel($first);
        $this->order()->assertSessionHasNoErrors();
    }

    public function test_full_and_dead_servers_get_no_orders(): void
    {
        Server::query()->update(['max_accounts' => 1]);
        $this->order()->assertSessionHasNoErrors();
        $this->order(user: User::factory()->create())->assertSessionHasErrors('order');

        $this->addServer()->forceFill(['status' => 'down'])->save();
        $this->order(user: User::factory()->create())->assertSessionHasErrors('order');
    }

    public function test_plans_that_are_not_for_sale_cannot_be_ordered(): void
    {
        $this->plan->update(['is_public' => false]);
        $this->order()->assertNotFound();
        $this->actingAs($this->client)->get(route('checkout.show', $this->plan))->assertNotFound();
    }

    public function test_coupons(): void
    {
        $this->addServer();
        $coupon = Coupon::query()->create(['code' => 'TEN', 'percent' => 10, 'max_uses' => 2, 'once_per_client' => true, 'is_active' => true]);
        Coupon::query()->create(['code' => 'DOLLAR', 'amount' => 500, 'currency' => 'USD', 'is_active' => true]);

        $this->actingAs($this->client)->get(route('checkout.show', ['plan' => $this->plan, 'currency' => 'BDT', 'coupon' => ' ten ']))
            ->assertInertia(fn ($page) => $page->component('store/Checkout', false)->where('coupon', 'TEN')->where('quote.total', 90000));
        $this->order(['coupon' => 'dollar'])->assertSessionHasErrors('order');
        $this->order(['coupon' => 'nothing'])->assertSessionHasErrors('order');

        $this->order(['coupon' => 'ten', 'total' => 90000])->assertSessionHasNoErrors();
        $this->order(['coupon' => 'ten', 'total' => 90000])->assertSessionHasErrors('order');
        $this->order(['coupon' => 'ten', 'total' => 90000], User::factory()->create())->assertSessionHasNoErrors();
        $this->order(['coupon' => 'ten', 'total' => 90000], User::factory()->create())->assertSessionHasErrors('order');

        $coupon->update(['max_uses' => null, 'expires_at' => now()->subMinute()]);
        $this->order(['coupon' => 'ten', 'total' => 90000], User::factory()->create())->assertSessionHasErrors('order');
    }

    public function test_a_free_order_is_paid_at_once(): void
    {
        Coupon::query()->create(['code' => 'FREE', 'percent' => 100, 'is_active' => true]);
        $this->order(['coupon' => 'FREE', 'total' => 0])->assertSessionHasNoErrors();

        $invoice = Invoice::query()->sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(OrderStatus::Paid, $invoice->order?->status);
    }

    public function test_visitors_must_log_in_to_order(): void
    {
        Auth::logout();
        $this->get(route('checkout.show', $this->plan))->assertRedirect(route('login'));
    }

    public function test_someone_elses_invoice_does_not_exist(): void
    {
        $this->enable('manual', ['instructions' => 'Send it']);
        $invoice = $this->invoice();
        $this->actingAs(User::factory()->create());

        $this->get(route('invoices.show', $invoice))->assertNotFound();
        $this->get(route('invoices.pdf', $invoice))->assertNotFound();
        $this->post(route('invoices.claim', $invoice), ['transaction' => 'X'])->assertNotFound();
        $this->post(route('invoices.cancel', $invoice))->assertNotFound();
        $this->post(route('invoices.pay', [$invoice, 'paypal']))->assertNotFound();
        $this->get(route('admin.invoices.show', $invoice))->assertForbidden();
        $this->get(route('invoices.index'))->assertInertia(fn ($page) => $page->has('invoices.data', 0));
    }

    public function test_the_invoice_comes_as_pdf(): void
    {
        $response = $this->actingAs($this->client)->get(route('invoices.pdf', $this->invoice()))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_the_invoice_comes_as_a_page_to_print(): void
    {
        $invoice = $this->invoice();
        $invoice->update(['client' => [...$invoice->client, 'name' => 'করিম <b>']]);
        $this->actingAs($this->client)->get(route('invoices.pdf', [$invoice, 'print' => 1]))->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('করিম <b>')->assertSee('print()', false);
    }
}
