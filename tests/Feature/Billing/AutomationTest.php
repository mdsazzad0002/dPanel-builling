<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilOrderItem;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Notifications\AutomationNeedsAttention;
use App\Notifications\InvoiceCreated;
use App\Notifications\InvoiceReminder;
use App\Notifications\ServiceChanged;
use App\Services\Billing\PaymentRecorder;
use App\Services\Provisioning\ServiceManager;
use App\Support\EmailTemplates;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** The table "when it is overdue" in docs/PLAN.md, by moving the clock. */
class AutomationTest extends BillingTestCase
{
    private Server $server;

    /** @var list<string> dPanel actions, in order */
    private array $calls = [];

    private bool $panelDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        Setting::write(['tax_rate' => '10', 'tax_name' => 'VAT']);
        $this->server = Server::query()->sole();
        Http::fake([$this->server->url.'/api/whmcs/v1/*' => function (Request $request) {
            if ($this->panelDown) {
                return Http::response('down', 503);
            }
            $this->calls[] = basename($request->url());

            return Http::response(['ok' => true, 'account' => ['external_id' => $request['external_id'], 'user_id' => 7, 'delete_after' => null]]);
        }]);
    }

    /** @param array<string, mixed> $values */
    private function service(array $values = []): Service
    {
        return $this->client->services()->create($values + [
            'plan_id' => $this->plan->id, 'server_id' => $this->server->id, 'external_id' => 'ext-'.Str::random(20), 'panel_user_id' => 7,
            'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000,
            'status' => 'active', 'activated_at' => '2027-02-01', 'next_due_at' => '2027-04-01 00:00:00',
        ]);
    }

    private function automate(): void
    {
        $this->artisan('billing:automate')->assertSuccessful();
    }

    private function at(string $time): void
    {
        $this->travelTo($time);
        $this->automate();
    }

    private function renewal(Service $service): Invoice
    {
        return Invoice::query()->whereHas('order.items', fn ($query) => $query->where('service_id', $service->id)->where('kind', OrderItemKind::Renewal))->latest('id')->firstOrFail();
    }

    private function pay(Invoice $invoice): void
    {
        app(PaymentRecorder::class)->record($invoice, $this->admin, $invoice->balance(), null, null);
        // In this test base the job is faked; run it as the queue would.
        foreach (OrderItem::query()->where('order_id', $invoice->order_id)->get() as $item) {
            app()->call([new FulfilOrderItem($item), 'handle']);
        }
    }

    public function test_the_whole_timeline_of_an_unpaid_renewal(): void
    {
        $service = $this->service();

        // 15 days before: nothing yet.
        $this->at('2027-03-17 09:00:00');
        $this->assertSame(0, Invoice::query()->count());

        // 14 days before: the invoice, due on the day the paid time ends, with tax.
        $this->at('2027-03-18 09:00:00');
        $invoice = $this->renewal($service);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame('2027-04-01', $invoice->due_at?->toDateString());
        $this->assertSame(110000, $invoice->total);
        $this->assertSame('Hosting Basic, Apr 1, 2027 to May 1, 2027', $invoice->items()->sole()->description);
        Notification::assertSentToTimes($this->client, InvoiceCreated::class, 1);

        // Running again makes no second invoice.
        $this->at('2027-03-19 09:00:00');
        $this->assertSame(1, Invoice::query()->count());

        // 7 days and 1 day before: one reminder each.
        $this->at('2027-03-25 09:00:00');
        $this->automate();
        Notification::assertSentToTimes($this->client, InvoiceReminder::class, 1);
        $this->at('2027-03-31 09:00:00');
        Notification::assertSentToTimes($this->client, InvoiceReminder::class, 2);

        // After the due date: one overdue email, and the hosting still works.
        $this->at('2027-04-02 09:00:00');
        $this->automate();
        Notification::assertSentTo($this->client, InvoiceReminder::class, fn (InvoiceReminder $mail) => $mail->isOverdue);
        Notification::assertSentToTimes($this->client, InvoiceReminder::class, 3);
        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);

        // 3 days after: suspended once, for this invoice.
        $this->at('2027-04-03 23:00:00');
        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);
        $this->at('2027-04-04 00:00:00');
        $service->refresh();
        $this->assertSame(ServiceStatus::Suspended, $service->status);
        $this->assertSame($invoice->id, $service->suspended_for_invoice_id);
        $this->assertSame(['suspend'], $this->calls);
        Notification::assertSentTo($this->client, ServiceChanged::class);
        $this->at('2027-04-05 00:00:00');
        $this->assertSame(['suspend'], $this->calls);

        // 30 days after: the staff hear of it once, and nothing is terminated.
        $this->at('2027-04-30 09:00:00');
        Notification::assertNotSentTo($this->admin, AutomationNeedsAttention::class);
        $this->at('2027-05-01 00:00:00');
        $this->at('2027-05-02 00:00:00');
        Notification::assertSentToTimes($this->admin, AutomationNeedsAttention::class, 1);
        $this->assertSame(ServiceStatus::Suspended, $service->fresh()->status);
        $this->assertSame([$service->id], Service::query()->tap(Service::toTerminate(...))->pluck('id')->all());
        $this->assertSame(['suspend'], $this->calls);
        // No second renewal while this one is open.
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_paying_late_opens_the_hosting_and_adds_one_cycle_from_the_old_due_date(): void
    {
        $service = $this->service();
        $this->at('2027-03-18 09:00:00');
        $invoice = $this->renewal($service);
        $this->at('2027-04-04 09:00:00');
        $this->assertSame(ServiceStatus::Suspended, $service->fresh()->status);

        $this->travelTo('2027-04-10 09:00:00');
        $this->pay($invoice);

        $service->refresh();
        $this->assertSame(ServiceStatus::Active, $service->status);
        $this->assertNull($service->suspended_for_invoice_id);
        $this->assertNull($service->suspend_reason);
        $this->assertSame('2027-05-01', $service->next_due_at?->toDateString());
        $this->assertSame(['suspend', 'unsuspend'], $this->calls);
        $this->assertSame(['suspended', 'restored', 'renewed'], $service->events()->orderBy('id')->pluck('action')->all());
        Notification::assertSentTo($this->client, ServiceChanged::class, fn (ServiceChanged $mail) => $mail->event === 'restored');

        // The next renewal comes 14 days before the new date.
        $this->at('2027-04-16 09:00:00');
        $this->assertSame(1, Invoice::query()->count());
        $this->at('2027-04-17 09:00:00');
        $this->assertSame('2027-05-01', $this->renewal($service)->due_at?->toDateString());
    }

    public function test_paying_in_time_only_extends(): void
    {
        $service = $this->service();
        $this->at('2027-03-18 09:00:00');
        $this->pay($this->renewal($service));

        $this->assertSame('2027-05-01', $service->fresh()->next_due_at?->toDateString());
        $this->assertSame([], $this->calls);

        // Paid: no reminders, no suspension.
        foreach (['2027-03-25', '2027-03-31', '2027-04-02', '2027-04-05'] as $day) {
            $this->at("{$day} 09:00:00");
        }
        Notification::assertNotSentTo($this->client, InvoiceReminder::class);
        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);
    }

    public function test_hosting_that_the_staff_restored_is_not_suspended_again_for_the_same_invoice(): void
    {
        $service = $this->service();
        $this->at('2027-03-18 09:00:00');
        $invoice = $this->renewal($service);
        $this->at('2027-04-04 09:00:00');
        app(ServiceManager::class)->restore($service, $this->admin);

        $this->at('2027-04-05 09:00:00');
        $this->at('2027-04-06 09:00:00');
        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);
        $this->assertSame(['suspend', 'unsuspend'], $this->calls);

        // Paid later: one cycle more, and nothing at dPanel.
        $this->pay($invoice);
        $this->assertSame('2027-05-01', $service->fresh()->next_due_at?->toDateString());
        $this->assertSame(['suspend', 'unsuspend'], $this->calls);
    }

    public function test_a_failing_panel_is_tried_again_in_the_next_run(): void
    {
        $service = $this->service();
        $this->at('2027-03-18 09:00:00');
        $this->panelDown = true;
        $this->at('2027-04-04 09:00:00');
        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);

        $this->panelDown = false;
        $this->at('2027-04-04 10:00:00');
        $this->assertSame(ServiceStatus::Suspended, $service->fresh()->status);
    }

    public function test_the_settings_change_the_days_and_suspension_can_be_switched_off(): void
    {
        Setting::write(['renew_days' => '5', 'reminder_days' => '2', 'auto_suspend' => '0']);
        $service = $this->service();

        $this->at('2027-03-26 09:00:00');
        $this->assertSame(0, Invoice::query()->count());
        $this->at('2027-03-27 09:00:00');
        $this->assertSame(1, Invoice::query()->count());
        $this->at('2027-03-29 09:00:00');
        Notification::assertNotSentTo($this->client, InvoiceReminder::class);
        $this->at('2027-03-30 09:00:00');
        Notification::assertSentToTimes($this->client, InvoiceReminder::class, 1);

        $this->at('2027-04-20 09:00:00');
        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);
        $this->assertSame([], $this->calls);
    }

    public function test_an_invoice_made_after_a_reminder_day_gets_no_reminder_for_it(): void
    {
        // A first order on 31 March, due 7 days later: the 7-day reminder would come a minute after the invoice.
        $this->travelTo('2027-03-31 09:00:00');
        $invoice = $this->client->invoices()->create([
            'number' => 'INV-X', 'status' => InvoiceStatus::Unpaid, 'currency' => 'BDT', 'subtotal' => 1000, 'total' => 1000,
            'seller' => [], 'client' => [], 'due_at' => now()->addDays(7),
        ]);
        $this->automate();
        $this->at('2027-04-06 10:00:00');
        Notification::assertSentToTimes($this->client, InvoiceReminder::class, 1);
        $this->assertSame(['before-1'], $invoice->notices()->pluck('kind')->all());
    }

    public function test_terminated_and_pending_services_get_no_renewal(): void
    {
        $this->service(['status' => 'terminated']);
        $this->service(['status' => 'pending', 'next_due_at' => null, 'activated_at' => null]);

        $this->at('2027-03-31 09:00:00');
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_terminating_cancels_the_unpaid_renewal(): void
    {
        $service = $this->service();
        $this->at('2027-03-18 09:00:00');
        app(ServiceManager::class)->terminate($service, $this->admin, null);

        $this->assertSame(InvoiceStatus::Cancelled, $this->renewal($service)->status);
    }

    public function test_the_staff_can_change_an_email_and_a_paragraph_with_an_empty_placeholder_is_left_out(): void
    {
        EmailTemplate::query()->create(['key' => 'payment_received', 'subject' => 'Thanks, {name}!', 'body' => "Got {amount} from [you](x).\n\nOpen: {balance}"]);
        $this->client->update(['name' => 'Evil [link](https://bad.test)']);

        $mail = EmailTemplates::mail('payment_received', ['name' => $this->client->name, 'amount' => '৳100', 'balance' => null], ['Open', 'https://example.test']);

        $this->assertSame('Thanks, Evil [link](https://bad.test)!', $mail->subject);
        $this->assertSame(['Got ৳100 from [you](x).'], $mail->introLines);
        $mail = EmailTemplates::mail('invoice_reminder', ['name' => $this->client->name, 'invoice_number' => 'INV-1', 'balance' => '৳1', 'due_date' => 'Apr 1'], ['Open', 'https://example.test']);
        $this->assertStringContainsString('Evil \\[link\\]\\(https://bad.test\\)', $mail->introLines[0]);
        $this->assertSame([], EmailTemplates::unknown('invoice_reminder', 'Pay {balance} by {due_date}'));
        $this->assertSame(['password'], EmailTemplates::unknown('invoice_reminder', 'Your {password}'));
    }
}
