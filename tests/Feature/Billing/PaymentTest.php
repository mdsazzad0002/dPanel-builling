<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\GatewaySetting;
use App\Models\Invoice;
use App\Models\Payment;
use App\Notifications\PaymentNeedsAttention;
use App\Notifications\PaymentReceived;
use App\Services\Billing\PaymentRecorder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

class PaymentTest extends BillingTestCase
{
    private const SSL = 'sandbox.sslcommerz.com';

    private const PAYPAL = 'api-m.sandbox.paypal.com';

    private function startSsl(Invoice $invoice): Payment
    {
        $this->enable('sslcommerz', ['store_id' => 'shop', 'store_password' => 'secret']);
        Http::fake([self::SSL.'/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'sessionkey' => 'S1', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/1'])]);
        $this->actingAs($this->client)->post(route('invoices.pay', [$invoice, 'sslcommerz']))->assertRedirect('https://sandbox.sslcommerz.com/pay/1');

        return Payment::query()->latest('id')->firstOrFail();
    }

    /** @param array<string, string> $changes */
    private function sslSays(Payment $payment, array $changes = []): void
    {
        $data = $changes + [
            'status' => 'VALID', 'tran_id' => $payment->reference, 'val_id' => 'V1', 'bank_tran_id' => 'BANK1',
            'amount' => '1000.00', 'currency_type' => 'BDT', 'currency_amount' => '1000.00', 'risk_level' => '0',
        ];
        Http::fake([
            self::SSL.'/validator/api/merchantTransIDvalidationAPI.php*' => Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => 1, 'element' => [$data]]),
            self::SSL.'/validator/api/validationserverAPI.php*' => Http::response($data),
        ]);
    }

    private function startPayPal(Invoice $invoice): Payment
    {
        $this->enable('paypal', ['client_id' => 'id', 'client_secret' => 'secret']);
        Http::fake([
            self::PAYPAL.'/v1/oauth2/token' => Http::response(['access_token' => 'T']),
            self::PAYPAL.'/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]]),
        ]);
        $this->actingAs($this->client)->post(route('invoices.pay', [$invoice, 'paypal']))->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');

        return Payment::query()->latest('id')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function captured(Payment $payment, string $status = 'COMPLETED', string $value = '24.99'): array
    {
        return ['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['custom_id' => $payment->reference, 'payments' => ['captures' => [
            ['id' => 'CAP1', 'status' => $status, 'custom_id' => $payment->reference, 'amount' => ['currency_code' => 'USD', 'value' => $value]],
        ]]]]];
    }

    public function test_an_sslcommerz_payment_counts_once(): void
    {
        $invoice = $this->invoice();
        $payment = $this->startSsl($invoice);
        Http::assertSent(fn (Request $request) => $request['total_amount'] === '1000.00' && $request['tran_id'] === $payment->reference && strlen($request['tran_id']) <= 30);
        $this->sslSays($payment);

        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference, 'status' => 'VALID'])->assertNoContent();
        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference, 'status' => 'VALID'])->assertNoContent();
        $response = $this->post(route('payments.return', $payment->reference))->assertStatus(303)
            ->assertRedirect(route('invoices.show', ['invoice' => $invoice, 'payment' => 'completed']));

        $this->assertSame([], $response->headers->getCookies(), 'A new session cookie would log the customer out.');
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->assertSame(OrderStatus::Paid, $invoice->order?->status);
        $this->assertSame([100000, 'BANK1'], [$invoice->paidAmount(), $payment->refresh()->transaction_id]);
        Notification::assertSentToTimes($this->client, PaymentReceived::class, 1);
    }

    public function test_coming_back_or_a_forged_webhook_does_not_pay_an_invoice(): void
    {
        $invoice = $this->invoice();
        $payment = $this->startSsl($invoice);
        Http::fake([self::SSL.'/validator/*' => Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => 0, 'element' => []])]);

        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference, 'status' => 'VALID', 'amount' => '1000.00'])->assertNoContent();
        $this->post(route('payments.return', $payment->reference), ['status' => 'VALID'])->assertStatus(303);
        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => 'unknown'])->assertNoContent();
        $this->post(route('payments.webhook', 'manual'))->assertNotFound();

        $this->assertSame(InvoiceStatus::Unpaid, $invoice->refresh()->status);
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
    }

    public function test_a_wrong_amount_or_a_risky_payment_waits_for_the_staff(): void
    {
        $invoice = $this->invoice();
        $payment = $this->startSsl($invoice);
        $this->sslSays($payment, ['currency_amount' => '10.00']);
        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference]);

        $this->assertSame([PaymentStatus::Review, 1000], [$payment->refresh()->status, $payment->amount]);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->refresh()->status);
        Notification::assertSentTo($this->admin, PaymentNeedsAttention::class);

        $this->actingAs($this->admin)->post(route('admin.payments.approve', $payment))->assertSessionHasNoErrors();
        $this->assertSame([InvoiceStatus::Unpaid, 99000], [$invoice->refresh()->status, $invoice->balance()]);
    }

    public function test_a_risky_payment_is_not_accepted_by_itself(): void
    {
        $invoice = $this->invoice();
        $payment = $this->startSsl($invoice);
        $this->sslSays($payment, ['risk_level' => '1']);
        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference]);
        $this->assertSame(PaymentStatus::Review, $payment->refresh()->status);

        // After a refusal the gateway's answer does not bring it back.
        $this->actingAs($this->admin)->post(route('admin.payments.reject', $payment))->assertSessionHasNoErrors();
        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference]);
        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);
    }

    public function test_a_gateway_that_is_down_is_asked_again(): void
    {
        $invoice = $this->invoice();
        $payment = $this->startSsl($invoice);
        Http::fake([self::SSL.'/validator/*' => Http::sequence()->push('', 500)->push('', 500)
            ->push(['APIConnect' => 'DONE', 'element' => [['tran_id' => $payment->reference, 'status' => 'VALID', 'val_id' => 'V1']]])
            ->push(['status' => 'VALID', 'tran_id' => $payment->reference, 'val_id' => 'V1', 'bank_tran_id' => 'B', 'currency_type' => 'BDT', 'currency_amount' => '1000.00'])]);

        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference])->assertStatus(503);
        $this->post(route('payments.return', $payment->reference))->assertRedirect(route('invoices.show', ['invoice' => $invoice, 'payment' => 'pending']));

        $this->travel(10)->minutes();
        $this->artisan('billing:check-payments')->assertSuccessful();
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    public function test_paypal_takes_the_money_after_approval_and_only_once(): void
    {
        $invoice = $this->usdInvoice();
        $payment = $this->startPayPal($invoice);
        $this->assertSame('ORDER1', $payment->external_id);
        Http::fake([
            self::PAYPAL.'/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'APPROVED']),
            self::PAYPAL.'/v2/checkout/orders/ORDER1/capture' => Http::response($this->captured($payment), 201),
        ]);

        $this->get(route('payments.return', ['reference' => $payment->reference, 'token' => 'ORDER1', 'PayerID' => 'P']))
            ->assertRedirect(route('invoices.show', ['invoice' => $invoice, 'payment' => 'completed']));
        $this->postJson(route('payments.webhook', 'paypal'), ['event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => ['id' => 'ORDER1']])->assertNoContent();

        $this->assertSame([InvoiceStatus::Paid, 2499], [$invoice->refresh()->status, $invoice->paidAmount()]);
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/capture')));
    }

    public function test_paypal_takes_nothing_for_an_invoice_that_is_already_paid(): void
    {
        $invoice = $this->usdInvoice();
        $payment = $this->startPayPal($invoice);
        app(PaymentRecorder::class)->record($invoice, $this->admin, 2499, 'CASH', null);
        Http::fake([self::PAYPAL.'/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'APPROVED'])]);

        $this->get(route('payments.return', $payment->reference));
        $this->assertCount(0, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/capture')));
    }

    public function test_a_slow_paypal_payment_is_waited_for(): void
    {
        $invoice = $this->usdInvoice();
        $payment = $this->startPayPal($invoice);
        Http::fake([self::PAYPAL.'/v2/checkout/orders/ORDER1' => Http::sequence()
            ->push($this->captured($payment, 'PENDING'))->push($this->captured($payment, 'PENDING'))->push($this->captured($payment))]);

        $this->get(route('payments.return', $payment->reference));
        $this->post(route('invoices.cancel', $invoice))->assertSessionHasErrors('payment');
        $this->travel(3)->days();
        $this->artisan('billing:check-payments');
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);

        $this->postJson(route('payments.webhook', 'paypal'), ['event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['custom_id' => $payment->reference]]);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    public function test_a_left_checkout_is_given_up_after_a_day(): void
    {
        $payment = $this->startPayPal($this->usdInvoice());
        Http::fake([self::PAYPAL.'/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'PAYER_ACTION_REQUIRED'])]);

        $this->get(route('payments.return', ['reference' => $payment->reference, 'cancelled' => 1]))->assertRedirectContains('payment=cancelled');
        $this->travel(25)->hours();
        $this->artisan('billing:check-payments');
        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);
    }

    public function test_money_for_a_cancelled_invoice_is_kept_and_reported(): void
    {
        $invoice = $this->invoice();
        $payment = $this->startSsl($invoice);
        $this->post(route('invoices.cancel', $invoice))->assertSessionHasNoErrors();
        $this->sslSays($payment);
        $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->reference]);

        $this->assertSame([InvoiceStatus::Cancelled, PaymentStatus::Completed], [$invoice->refresh()->status, $payment->refresh()->status]);
        Notification::assertSentTo($this->admin, PaymentNeedsAttention::class);
    }

    public function test_a_manual_payment_needs_the_staff(): void
    {
        $this->enable('manual', ['instructions' => 'Send it to 017']);
        $invoice = $this->invoice();
        $this->get(route('invoices.show', $invoice))->assertInertia(fn ($page) => $page->where('manual_instructions', 'Send it to 017'));
        $this->post(route('invoices.claim', $invoice), ['transaction' => 'TRX1'])->assertSessionHasNoErrors();
        $this->post(route('invoices.claim', $invoice), ['transaction' => 'TRX1'])->assertSessionHasErrors('payment');
        $this->post(route('invoices.cancel', $invoice))->assertSessionHasErrors('payment');
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->refresh()->status);

        $payment = Payment::query()->sole();
        $this->post(route('admin.payments.approve', $payment))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.payments.approve', $payment), ['amount' => '400'])->assertSessionHasNoErrors();
        $this->post(route('admin.payments.approve', $payment))->assertSessionHasErrors('payment');
        $this->assertSame(60000, $invoice->refresh()->balance());

        $record = fn (array $data) => $this->post(route('admin.invoices.payments.store', $invoice), $data);
        $record(['amount' => '600', 'transaction_id' => 'TRX1'])->assertSessionHasErrors('payment');
        $record(['amount' => '600.01'])->assertSessionHasErrors('payment');
        $record(['amount' => '0'])->assertSessionHasErrors('amount');
        $record(['amount' => '600', 'transaction_id' => 'TRX2'])->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    public function test_only_enabled_gateways_with_the_right_currency_can_be_used(): void
    {
        $this->enable('paypal', ['client_id' => 'id', 'client_secret' => 'secret']);
        $invoice = $this->invoice();

        $this->get(route('invoices.show', $invoice))->assertInertia(fn ($page) => $page->has('gateways', 0)->where('manual_instructions', null));
        foreach (['paypal', 'sslcommerz', 'manual', 'nothing'] as $gateway) {
            $this->post(route('invoices.pay', [$invoice, $gateway]))->assertNotFound();
        }
        $this->post(route('invoices.claim', $invoice), ['transaction' => 'X'])->assertNotFound();
    }

    public function test_gateway_secrets_are_encrypted_and_stay_on_the_server(): void
    {
        $save = fn (array $data) => $this->actingAs($this->admin)->put(route('admin.billing.gateway', 'sslcommerz'), $data);
        $save(['is_enabled' => '1', 'currencies' => ['BDT'], 'config' => ['store_id' => 'shop']])->assertSessionHasErrors('config.store_password');
        $save(['is_enabled' => '1', 'currencies' => ['EUR'], 'config' => ['store_id' => 'shop', 'store_password' => 'hunter2']])->assertSessionHasErrors('currencies.0');
        $save(['is_enabled' => '1', 'is_sandbox' => '1', 'currencies' => ['BDT'], 'config' => ['store_id' => 'shop', 'store_password' => 'hunter2']])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('hunter2', (string) DB::table('payment_gateways')->value('config'));
        $this->get(route('admin.billing.edit'))->assertOk()->assertDontSee('hunter2');

        $save(['is_enabled' => '1', 'currencies' => ['BDT'], 'config' => ['store_id' => 'shop2', 'store_password' => '']])->assertSessionHasNoErrors();
        $setting = GatewaySetting::query()->findOrFail('sslcommerz');
        $this->assertSame(['shop2', 'hunter2', false], [$setting->value('store_id'), $setting->value('store_password'), $setting->is_sandbox]);
    }

    public function test_admin_pages_open_and_coupons_are_checked(): void
    {
        $invoice = $this->invoice();
        $this->actingAs($this->admin);
        $this->get(route('admin.invoices.index', ['filter' => 'unpaid', 'search' => $this->client->email]))->assertInertia(fn ($page) => $page->has('invoices.data', 1));
        $this->get(route('admin.invoices.index', ['filter' => 'overdue']))->assertInertia(fn ($page) => $page->has('invoices.data', 0));
        $this->get(route('admin.invoices.show', $invoice))->assertOk();
        $this->get(route('admin.invoices.pdf', $invoice))->assertOk();

        $coupon = fn (array $data) => $this->post(route('admin.coupons.store'), $data + ['code' => 'new-1', 'type' => 'percent', 'value' => '20', 'is_active' => '1']);
        $coupon(['value' => '101'])->assertSessionHasErrors('value');
        $coupon(['type' => 'BDT', 'value' => '0'])->assertSessionHasErrors('value');
        $coupon(['code' => 'has space'])->assertSessionHasErrors('code');
        $coupon([])->assertSessionHasNoErrors();
        $coupon(['code' => 'NEW-1'])->assertSessionHasErrors('code');
        $this->get(route('admin.coupons.index'))->assertInertia(fn ($page) => $page->where('coupons.0.code', 'NEW-1')->where('coupons.0.percent', 20));
    }
}
