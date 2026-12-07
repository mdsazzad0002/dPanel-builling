<?php

namespace Tests\Feature\Billing;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ServiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Service;
use App\Models\User;
use App\Notifications\PaymentRefunded;
use App\Services\Billing\BillingAutomation;
use App\Services\Billing\CreditLedger;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class RefundTest extends BillingTestCase
{
    private function credit(?User $user = null, Currency $currency = Currency::BDT): int
    {
        return app(CreditLedger::class)->balance($user ?? $this->client, $currency);
    }

    private function give(int $amount): void
    {
        app(CreditLedger::class)->change($this->client, Currency::BDT, $amount, 'Gift');
    }

    private function paid(string $gateway = 'manual', ?Invoice $invoice = null, string $transaction = 'T1'): Payment
    {
        $invoice ??= $this->invoice();
        $this->actingAs($this->admin)->post(route('admin.invoices.payments.store', $invoice), ['amount' => Money::toDecimal($invoice->total), 'transaction_id' => $transaction])->assertSessionHasNoErrors();
        $payment = Payment::query()->latest('id')->firstOrFail();
        $payment->update(['gateway' => $gateway]);

        return $payment;
    }

    private function refund(Payment $payment, string $amount, string $to): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.payments.refund', $payment), ['amount' => $amount, 'to' => $to, 'reason' => 'Sorry']);
    }

    public function test_a_refund_to_credit_pays_the_next_invoice(): void
    {
        $payment = $this->paid();
        $this->refund($payment, '400', 'credit')->assertSessionHasNoErrors();
        $this->assertSame([40000, 40000, InvoiceStatus::Paid], [$this->credit(), $payment->refresh()->refunded, $payment->invoice->refresh()->status]);
        $this->refund($payment, '600.01', 'credit')->assertSessionHasErrors('amount');
        $this->refund($payment, '600', 'credit')->assertSessionHasNoErrors();
        $this->assertSame([100000, InvoiceStatus::Refunded], [$this->credit(), $payment->invoice->refresh()->status]);
        $this->refund($payment, '1', 'credit')->assertSessionHasErrors('amount');
        Notification::assertSentToTimes($this->client, PaymentRefunded::class, 2);

        $mail = (string) (new PaymentRefunded($payment->invoice, Refund::query()->firstOrFail()))->toMail($this->client)->render();
        $this->assertStringContainsString('BDT 400.00', $mail);
        $this->assertStringContainsString('now credit in your account', $mail);

        $next = Invoice::query()->findOrFail($payment->invoice_id)->replicate(['number', 'order_id', 'paid_at', 'status']);
        $next->user_id = $this->client->id;
        $next->fill(['number' => 'INV-NEXT', 'status' => InvoiceStatus::Unpaid])->save();
        $this->actingAs($this->client)->get(route('invoices.show', $next))->assertInertia(fn (Assert $page) => $page->where('credit', 100000));
        $this->post(route('invoices.credit', $next))->assertSessionHasNoErrors();
        $this->assertSame([0, InvoiceStatus::Paid], [$this->credit(), $next->refresh()->status]);
        $this->post(route('invoices.credit', $next))->assertSessionHasErrors('payment');
    }

    public function test_part_credit_leaves_the_rest_to_pay_and_can_go_back_before_cancelling(): void
    {
        $invoice = $this->invoice();
        $this->give(30000);
        $this->actingAs($this->client)->post(route('invoices.credit', $invoice))->assertSessionHasNoErrors();
        $this->assertSame([0, 70000], [$this->credit(), $invoice->balance()]);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('invoices.0.balance', 70000));

        $this->post(route('invoices.cancel', $invoice))->assertSessionHasErrors('payment');
        $payment = $invoice->payments()->firstOrFail();
        $this->refund($payment, '300', 'outside')->assertSessionHasErrors('amount');
        $this->refund($payment, '300', 'credit')->assertSessionHasNoErrors();
        $this->assertSame([30000, 100000, InvoiceStatus::Unpaid], [$this->credit(), $invoice->balance(), $invoice->refresh()->status]);
        $this->get(route('dashboard'));
        $this->post(route('admin.invoices.cancel', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->refresh()->status);
    }

    public function test_customers_use_only_their_own_credit_on_their_own_invoices(): void
    {
        $invoice = $this->invoice();
        $other = User::factory()->create();
        app(CreditLedger::class)->change($other, Currency::BDT, 100000, 'Gift');

        $this->actingAs($this->client)->post(route('invoices.credit', $invoice))->assertSessionHasErrors('payment');
        $this->actingAs($other)->post(route('invoices.credit', $invoice))->assertNotFound();
        $this->post(route('admin.customers.credit', $other), ['amount' => '5', 'currency' => 'BDT', 'direction' => 'add', 'reason' => 'x'])->assertForbidden();
        $this->assertSame(100000, $this->credit($other));
    }

    public function test_an_admin_changes_credit_but_not_below_zero(): void
    {
        $change = fn (string $direction, string $amount) => $this->actingAs($this->admin)->post(route('admin.customers.credit', $this->client), ['amount' => $amount, 'currency' => 'BDT', 'direction' => $direction, 'reason' => 'Late']);
        $change('add', '50.50')->assertSessionHasNoErrors();
        $change('take', '50.51')->assertSessionHasErrors('amount');
        $change('add', '0')->assertSessionHasErrors('amount');
        $change('take', '20')->assertSessionHasNoErrors();
        $this->assertSame(3050, $this->credit());
        $this->get(route('admin.customers.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('credit', ['BDT' => 3050])->has('credits', 2));
    }

    public function test_paypal_sends_money_back(): void
    {
        $this->enable('paypal', ['client_id' => 'id', 'client_secret' => 'secret']);
        $payment = $this->paid('paypal', $this->usdInvoice(), 'CAP1');
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'T']),
            'api-m.sandbox.paypal.com/v2/payments/captures/CAP1/refund' => Http::response(['id' => 'R1', 'status' => 'COMPLETED'], 201),
        ]);
        $this->refund($payment, '10.50', 'gateway')->assertSessionHasNoErrors();

        $refund = Refund::query()->firstOrFail();
        $this->assertSame([RefundStatus::Completed, 'R1', 1050], [$refund->status, $refund->external_id, $payment->refresh()->refunded]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/refund') && $request['amount'] === ['currency_code' => 'USD', 'value' => '10.50']
            && $request->hasHeader('PayPal-Request-Id', 'refund-'.$refund->reference));
    }

    public function test_a_refused_refund_can_be_tried_again(): void
    {
        $this->enable('sslcommerz', ['store_id' => 'shop', 'store_password' => 'secret']);
        $payment = $this->paid('sslcommerz', transaction: 'BANK1');
        Http::fake(['sandbox.sslcommerz.com/*' => Http::sequence()
            ->push(['APIConnect' => 'INVALID_REQUEST'])
            ->push(['APIConnect' => 'DONE', 'status' => 'success', 'refund_ref_id' => 'REF1'])]);

        $this->refund($payment, '1000', 'gateway')->assertInertiaFlash('toast.type', 'error');
        $this->assertSame([0, InvoiceStatus::Paid], [$payment->refresh()->refunded, $payment->invoice->refresh()->status]);
        $this->refund($payment, '1000', 'gateway')->assertInertiaFlash('toast.type', 'success');
        $this->assertSame([100000, InvoiceStatus::Refunded], [$payment->refresh()->refunded, $payment->invoice->refresh()->status]);
        Http::assertSent(fn ($request) => $request['bank_tran_id'] === 'BANK1' && $request['refund_amount'] === '1000.00');
        Notification::assertSentToTimes($this->client, PaymentRefunded::class, 1);
    }

    public function test_an_unclear_answer_keeps_the_money_set_aside_until_someone_decides(): void
    {
        $this->enable('sslcommerz', ['store_id' => 'shop', 'store_password' => 'secret']);
        $payment = $this->paid('sslcommerz', transaction: 'BANK1');
        Http::fake(['sandbox.sslcommerz.com/*' => Http::failedConnection()]);
        $this->refund($payment, '1000', 'gateway');
        $refund = Refund::query()->firstOrFail();
        $this->assertSame([RefundStatus::Pending, 100000], [$refund->status, $payment->refresh()->refunded]);
        $this->assertStringNotContainsString('secret', (string) $refund->problem);
        $this->refund($payment, '1', 'credit')->assertSessionHasErrors('amount');

        $this->post(route('admin.refunds.decide', $refund), ['done' => '0'])->assertSessionHasNoErrors();
        $this->assertSame([RefundStatus::Failed, 0], [$refund->refresh()->status, $payment->refresh()->refunded]);
        $this->post(route('admin.refunds.decide', $refund), ['done' => '1'])->assertSessionHasErrors('payment');
    }

    public function test_a_renewal_uses_the_credit(): void
    {
        $this->give(150000);
        $service = new Service(['status' => ServiceStatus::Active, 'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000, 'external_id' => 'x-1', 'next_due_at' => now()->addDays(3)]);
        $service->user_id = $this->client->id;
        $service->save();

        app(BillingAutomation::class)->run();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame([InvoiceStatus::Paid, 50000], [$invoice->status, $this->credit()]);
        $this->assertSame(PaymentStatus::Completed, $invoice->payments()->firstOrFail()->status);
    }
}
