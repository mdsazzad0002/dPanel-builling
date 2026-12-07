<?php

namespace Tests\Feature\Services;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilOrderItem;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PaymentNeedsAttention;
use App\Notifications\ServiceChanged;
use App\Notifications\ServiceNeedsAttention;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use App\Services\Billing\ServiceUpgrader;
use App\Services\Payments\GatewayResult;
use App\Services\Provisioning\DpanelException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Billing\BillingTestCase;
use Throwable;

/** From a paid invoice to a closed account, against a dPanel that answers like its WhmcsController. */
class ServiceLifecycleTest extends BillingTestCase
{
    private const NOT_FOUND = ['ok' => false, 'message' => 'Account not found.'];

    private ServiceManager $services;

    private PaymentRecorder $payments;

    private Server $server;

    /** @var list<array{string, array<string, mixed>}> every request dPanel got: the action and its data */
    private array $calls = [];

    /** @var (Closure(Request): PromiseInterface)|null instead of the normal answer */
    private ?Closure $problem = null;

    /** @var array<string, mixed> changes of the normal answer */
    private array $account = [];

    private string $loginUrl = 'https://panel.test/whmcs/sso/abc';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-01 00:00:00');
        $this->services = app(ServiceManager::class);
        $this->payments = app(PaymentRecorder::class);
        $this->server = Server::query()->sole();

        Http::fake([$this->server->url.'/api/whmcs/v1/*' => function (Request $request) {
            $action = basename($request->url());
            $this->calls[] = [$action, $request->data()];

            return $this->problem !== null ? ($this->problem)($request) : Http::response(['ok' => true] + ($action === 'sso'
                ? ['url' => $this->loginUrl, 'expires_in' => 60]
                : ['account' => $this->account + [
                    'external_id' => $request['external_id'], 'user_id' => 77,
                    'delete_after' => $action === 'terminate' ? now()->addDays(30)->toIso8601String() : null,
                ]]));
        }]);
    }

    /** @param array<string, mixed>|string $body */
    private function panelFails(?int $status, array|string $body = ''): void
    {
        $this->problem = fn (Request $request) => $status === null ? Http::failedConnection('Timed out')($request) : Http::response($body, $status);
    }

    /** @param list<string> $actions */
    private function assertCalls(array $actions): void
    {
        $this->assertSame($actions, array_column($this->calls, 0));
    }

    private function pay(Invoice $invoice): OrderItem
    {
        $this->payments->record($invoice, $this->admin, $invoice->balance(), null, null);

        return OrderItem::query()->where('order_id', $invoice->order_id)->sole();
    }

    private function runJob(OrderItem $item): void
    {
        app()->call([new FulfilOrderItem(OrderItem::query()->findOrFail($item->id)), 'handle']);
    }

    private function service(ServiceStatus $status = ServiceStatus::Active): Service
    {
        $item = $this->pay($this->invoice());
        if ($status === ServiceStatus::Failed) {
            (new FulfilOrderItem($item))->failed(new DpanelException('Unknown plan slug.', 422, true));
        } elseif ($status !== ServiceStatus::Pending) {
            $this->runJob($item);
        }
        $service = Service::query()->latest('id')->firstOrFail();
        match ($status) {
            ServiceStatus::Suspended => $this->services->suspend($service, $this->admin, 'Not paid'),
            ServiceStatus::Terminated => $this->services->terminate($service, $this->admin, null),
            default => null,
        };
        $this->calls = [];

        return $service->refresh();
    }

    private function bigger(int $amount = 200000): Plan
    {
        $this->server->packages()->firstOrCreate(['slug' => 'pro'], ['name' => 'Pro', 'storage_mb' => 9999, 'websites' => 9, 'databases' => 9, 'mailboxes' => 9, 'bandwidth_gb' => 0]);
        $plan = Plan::factory()->create(['name' => 'Pro', 'package_slug' => 'pro']);
        $plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => $amount]);
        $plan->servers()->attach($this->server);

        return $plan;
    }

    private function upgrade(Service $service, Plan $plan): Invoice
    {
        $total = app(ServiceUpgrader::class)->options($service)->firstOrFail(fn (array $option) => $option['plan']->is($plan))['quote']->total;

        return app(ServiceUpgrader::class)->order($service, $plan, $total);
    }

    /** @param class-string<Throwable> $exception */
    private function assertRefused(string $exception, Closure $action): void
    {
        try {
            $action();
        } catch (Throwable $e) {
            $this->assertInstanceOf($exception, $e, $e->getMessage());

            return;
        }
        $this->fail('It was not refused.');
    }

    /** The real queue instead of the fake one, so retries are Laravel's own. */
    private function useRealQueue(): void
    {
        Exceptions::fake();
        app()->forgetInstance('queue');
        Queue::clearResolvedInstances();
        config(['queue.default' => 'database']);
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--once' => true, '--sleep' => 0, '--tries' => 3]);
    }

    public function test_a_paid_invoice_makes_one_service_and_one_job(): void
    {
        $invoice = $this->invoice();
        [$first, $second] = [$this->payments->start($invoice, 'paypal'), $this->payments->start($invoice, 'paypal')];
        $this->assertSame(0, Service::query()->count());

        $this->payments->settle($first, GatewayResult::paid('T1', '1000.00', 'BDT'));
        $this->payments->settle($first, GatewayResult::paid('T1', '1000.00', 'BDT'));
        $this->payments->settle($second, GatewayResult::paid('T2', '1000.00', 'BDT'));

        $service = Service::query()->sole();
        $this->assertSame(ServiceStatus::Pending, $service->status);
        $this->assertSame([$this->client->id, $this->server->id, 'starter', 100000], [$service->user_id, $service->server_id, $service->package_slug, $service->amount]);
        $this->assertSame($service->id, OrderItem::query()->sole()->service_id);
        Queue::assertPushedTimes(FulfilOrderItem::class, 1);
        Notification::assertSentToTimes($this->admin, PaymentNeedsAttention::class, 1);
        $this->assertCalls([]);
    }

    public function test_a_part_of_the_money_makes_no_service(): void
    {
        $invoice = $this->invoice();
        $this->payments->record($invoice, $this->admin, 99999, null, null);
        $this->assertSame(0, Service::query()->count());
        Queue::assertNothingPushed();

        $this->payments->record($invoice, $this->admin, 1, null, null);
        $this->assertSame(1, Service::query()->count());
        Queue::assertPushedTimes(FulfilOrderItem::class, 1);
    }

    public function test_a_free_order_makes_a_service_too(): void
    {
        Coupon::query()->create(['code' => 'FREE', 'percent' => 100, 'is_active' => true]);
        $this->order(['coupon' => 'FREE', 'total' => 0])->assertSessionHasNoErrors();

        // The discount is for the first time only.
        $this->assertSame([ServiceStatus::Pending, 100000], [Service::query()->sole()->status, Service::query()->sole()->amount]);
        Queue::assertPushedTimes(FulfilOrderItem::class, 1);
    }

    #[DataProvider('dueDates')]
    public function test_the_job_makes_the_account_once(string $start, string $cycle, string $due): void
    {
        $this->plan->prices()->where('cycle', '!=', 'monthly')->delete();
        $this->plan->prices()->update(['cycle' => $cycle]);
        $this->order(['cycle' => $cycle])->assertSessionHasNoErrors();
        $item = $this->pay(Invoice::query()->sole());
        // The time starts with the account, not with the payment.
        $this->travelTo($start);
        $this->runJob($item);
        $this->runJob($item);

        $service = Service::query()->sole();
        $this->assertSame([['provision', [
            'external_id' => $service->external_id, 'name' => $this->client->name, 'email' => $this->client->email, 'plan_slug' => 'starter',
        ]]], $this->calls);
        $this->assertSame([ServiceStatus::Active, 77, $start, $due], [
            $service->status, $service->panel_user_id, $service->activated_at?->toDateTimeString(), $service->next_due_at?->toDateTimeString(),
        ]);
        $this->assertNotNull($item->refresh()->fulfilled_at);
        $this->assertSame(['activated'], $service->events()->pluck('action')->all());
        Notification::assertSentToTimes($this->client, ServiceChanged::class, 1);
    }

    /** @return array<string, array{string, string, string}> */
    public static function dueDates(): array
    {
        return [
            'end of January' => ['2028-01-31 10:00:00', 'monthly', '2028-02-29 10:00:00'],
            'end of November' => ['2027-11-30 10:00:00', 'quarterly', '2028-02-29 10:00:00'],
            'leap day' => ['2028-02-29 10:00:00', 'annually', '2029-02-28 10:00:00'],
        ];
    }

    public function test_a_late_job_never_opens_a_closed_account(): void
    {
        $service = $this->service(ServiceStatus::Suspended);
        $item = $service->orderItems()->sole();
        $this->runJob($item);
        // Even when it was never written down that the order is done.
        $item->update(['fulfilled_at' => null]);
        $this->runJob($item);
        $this->assertSame(ServiceStatus::Suspended, $service->refresh()->status);

        $this->services->terminate($service, $this->admin, null);
        $this->runJob($item);
        $this->assertSame(ServiceStatus::Terminated, $service->refresh()->status);
        $this->assertCalls(['terminate']);
    }

    public function test_an_order_that_is_not_paid_is_never_provisioned(): void
    {
        $item = $this->pay($this->invoice());
        foreach ([OrderStatus::Pending, OrderStatus::Cancelled] as $status) {
            $item->order->update(['status' => $status]);
            $this->runJob($item);
        }
        $this->assertCalls([]);
        $this->assertSame(ServiceStatus::Pending, Service::query()->sole()->status);
    }

    #[DataProvider('refusals')]
    public function test_when_the_panel_says_no_the_staff_must_look(int $status, string $message): void
    {
        $this->useRealQueue();
        $this->panelFails($status, ['ok' => false, 'message' => $message]);
        $item = $this->pay($this->invoice());
        $this->work();
        $this->travel(2)->hours();
        $this->work();

        $this->assertCalls(['provision']);
        $this->assertSame(0, DB::table('jobs')->count());
        $service = Service::query()->sole();
        $this->assertSame([ServiceStatus::Failed, $message, null], [$service->status, $item->refresh()->error, $item->fulfilled_at]);
        $this->assertSame([['failed', $message]], $service->events->map(fn ($event) => [$event->action, $event->note])->all());
        Notification::assertSentToTimes($this->admin, ServiceNeedsAttention::class, 1);
        Notification::assertNotSentTo($this->client, ServiceChanged::class);

        // After the staff solved it, the same account is asked for again.
        $this->problem = null;
        $this->runJob($item);
        $this->assertSame([ServiceStatus::Active, null], [$service->refresh()->status, $item->refresh()->error]);
        $this->assertSame($this->calls[0], $this->calls[1]);
    }

    /** @return array<string, array{int, string}> */
    public static function refusals(): array
    {
        return [
            'email taken' => [409, 'Email already belongs to a non-WHMCS account.'],
            'package gone' => [422, 'Unknown plan slug.'],
        ];
    }

    /** @param array<string, mixed>|string $body */
    #[DataProvider('passingProblems')]
    public function test_a_passing_problem_is_tried_again(?int $status, array|string $body): void
    {
        $this->useRealQueue();
        $this->panelFails($status, $body);
        $item = $this->pay($this->invoice());
        $this->work();
        $this->work();

        $this->assertCalls(['provision']);
        $this->assertSame([ServiceStatus::Pending, null], [Service::query()->sole()->status, $item->refresh()->error]);
        Notification::assertNotSentTo($this->admin, ServiceNeedsAttention::class);

        $this->problem = null;
        $this->travel(61)->seconds();
        $this->work();
        $this->assertSame(ServiceStatus::Active, Service::query()->sole()->status);
        $this->assertSame($this->calls[0], $this->calls[1]);
    }

    /** @return array<string, array{int|null, array<string, mixed>|string}> */
    public static function passingProblems(): array
    {
        return [
            'timeout' => [null, ''],
            'error in the panel' => [500, ['message' => 'Server Error']],
            'gateway error' => [502, '<h1>Bad Gateway</h1>'],
            'too many requests' => [429, ['message' => 'Too Many Attempts.']],
            'not the panel' => [404, '<h1>Not Found</h1>'],
        ];
    }

    public function test_after_the_last_try_the_staff_are_told_once(): void
    {
        $this->useRealQueue();
        $this->panelFails(null);
        $item = $this->pay($this->invoice());
        for ($try = 1; $try <= 6; $try++) {
            $this->assertSame($try <= 5 ? ServiceStatus::Pending : ServiceStatus::Failed, Service::query()->sole()->status, "Before try {$try}");
            $this->work();
            $this->travel(31)->minutes();
        }
        $this->artisan('billing:fulfil-orders')->assertSuccessful();

        $this->assertCount(5, $this->calls);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertStringContainsString('No connection', (string) $item->refresh()->error);
        Notification::assertSentToTimes($this->admin, ServiceNeedsAttention::class, 1);
    }

    public function test_suspend_and_restore(): void
    {
        $service = $this->service();
        $due = $service->next_due_at;
        $this->services->suspend($service, $this->admin, 'Not paid');
        $this->assertSame([ServiceStatus::Suspended, 'Not paid'], [$service->refresh()->status, $service->suspend_reason]);
        $this->assertRefused(BillingException::class, fn () => $this->services->suspend($service, $this->admin, null));

        $this->services->restore($service, $this->admin);
        $this->assertSame([ServiceStatus::Active, null], [$service->refresh()->status, $service->suspend_reason]);
        $this->assertEquals($due, $service->next_due_at);
        $this->assertRefused(BillingException::class, fn () => $this->services->restore($service, $this->admin));

        $this->assertSame([['suspend', ['external_id' => $service->external_id]], ['unsuspend', ['external_id' => $service->external_id]]], $this->calls);
        $this->assertSame([['activated', null], ['suspended', $this->admin->id], ['restored', $this->admin->id]], $service->events->map(fn ($event) => [$event->action, $event->user_id])->all());
    }

    public function test_a_terminated_service_can_be_restored_until_its_data_is_deleted(): void
    {
        $service = $this->service(ServiceStatus::Terminated);
        $this->assertSame('2027-07-01 00:00:00', $service->delete_after?->toDateTimeString());

        $this->travelTo('2027-06-30 23:59:59');
        $this->services->restore($service, $this->admin);
        $this->assertSame([ServiceStatus::Active, null], [$service->refresh()->status, $service->delete_after]);

        $this->services->terminate($service, $this->admin, null);
        $this->travelTo($service->refresh()->delete_after);
        $this->assertRefused(BillingException::class, fn () => $this->services->restore($service, $this->admin));
        $this->assertSame(ServiceStatus::Terminated, $service->refresh()->status);
        $this->assertCalls(['unsuspend', 'terminate']);
    }

    public function test_delete_after_is_the_same_moment_in_any_time_zone(): void
    {
        $service = $this->service();
        $this->account = ['delete_after' => '2027-07-01T06:00:00+06:00'];
        $this->services->terminate($service, $this->admin, null);
        $this->assertSame('2027-07-01 00:00:00', $service->refresh()->delete_after?->toDateTimeString());
    }

    public function test_a_failed_service_without_an_account_can_be_closed(): void
    {
        $service = $this->service(ServiceStatus::Failed);
        $this->panelFails(404, self::NOT_FOUND);
        $this->services->terminate($service, $this->admin, null);

        $this->assertSame([ServiceStatus::Terminated, null], [$service->refresh()->status, $service->delete_after]);
        $this->assertFalse($service->canBeRestored());
        Notification::assertNotSentTo($this->client, ServiceChanged::class);
        $this->order()->assertSessionHasNoErrors();
    }

    /** @param array<string, mixed>|string $body */
    #[DataProvider('strangers')]
    public function test_not_found_only_counts_when_the_panel_says_it(array|string $body): void
    {
        $service = $this->service(ServiceStatus::Failed);
        $this->panelFails(404, $body);
        $this->assertRefused(DpanelException::class, fn () => $this->services->terminate($service, $this->admin, null));
        $this->assertSame(ServiceStatus::Failed, $service->refresh()->status);
    }

    /** @return array<string, array{array<string, mixed>|string}> */
    public static function strangers(): array
    {
        return [
            'web server' => ['<h1>Not Found</h1>'],
            // dPanel itself always sends "ok": false.
            'another application' => [['message' => 'The route api/whmcs/v1/account/terminate could not be found.']],
        ];
    }

    /** The first answer got lost, so the account exists, but the service was never started here. */
    public function test_a_service_that_never_started_does_not_become_free_hosting(): void
    {
        $service = $this->service(ServiceStatus::Failed);
        $this->services->terminate($service, $this->admin, null);
        try {
            $this->services->restore($service, $this->admin);
        } catch (BillingException) {
            // Refusing it is fine too.
        }
        $service->refresh();
        $this->assertFalse($service->status === ServiceStatus::Active && $service->next_due_at === null, 'It is active, but will never be due.');
    }

    /** @param array<string, mixed>|string $body */
    #[DataProvider('passingProblems')]
    public function test_a_problem_on_the_panel_changes_nothing_here(?int $status, array|string $body): void
    {
        $service = $this->service();
        $plan = $this->bigger();
        $try = function (Closure $action) use ($service, $status, $body): void {
            $before = [$service->refresh()->getAttributes(), $service->events()->count()];
            $this->panelFails($status, $body);
            $this->assertRefused(DpanelException::class, $action);
            $this->assertSame($before, [$service->refresh()->getAttributes(), $service->events()->count()]);
            $this->problem = null;
        };

        $try(fn () => $this->services->suspend($service, $this->admin, 'x'));
        $try(fn () => $this->services->changePlan($service, $plan, $this->admin));
        $try(fn () => $this->services->terminate($service, $this->admin, null));
        $try(fn () => $this->services->loginUrl($service));
        $this->services->suspend($service, $this->admin, 'x');
        $try(fn () => $this->services->restore($service, $this->admin));
        $this->services->terminate($service, $this->admin, null);
        $try(fn () => $this->services->restore($service, $this->admin));
    }

    public function test_only_one_change_runs_at_a_time(): void
    {
        $service = $this->service();
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock("service:{$service->id}", 120);
        $this->assertTrue($lock->get());
        $this->assertRefused(ProvisioningException::class, fn () => $this->services->suspend($service, $this->admin, null));
        $this->assertCalls([]);

        // The one that waited looks at the status as it is now.
        $lock->release();
        $stale = Service::query()->findOrFail($service->id);
        $this->services->suspend($service, $this->admin, null);
        $this->assertRefused(BillingException::class, fn () => $this->services->suspend($stale, $this->admin, null));
        $this->assertCalls(['suspend']);
    }

    #[DataProvider('upgradeCharges')]
    public function test_an_upgrade_costs_the_difference_for_the_days_left(string $when, int $subtotal, int $tax): void
    {
        $service = $this->service(); // 1 June to 1 July: 30 days
        Setting::write(['tax_name' => 'VAT', 'tax_rate' => '7.5']);
        $plan = $this->bigger();
        $this->travelTo($when);
        $this->assertRefused(BillingException::class, fn () => app(ServiceUpgrader::class)->order($service, $plan, $subtotal + $tax - 1));

        $invoice = $this->upgrade($service, $plan);
        $this->assertSame([$subtotal, $tax, $subtotal + $tax], [$invoice->subtotal, $invoice->tax, $invoice->total]);
        $this->assertSame([$subtotal], $invoice->items->pluck('amount')->all());
        $this->assertTrue($invoice->due_at?->lessThanOrEqualTo($service->next_due_at));
    }

    /** @return array<string, array{string, int, int}> */
    public static function upgradeCharges(): array
    {
        return [
            'at once' => ['2027-06-01 00:00:00', 100000, 7500],
            'half the period' => ['2027-06-16 00:00:00', 50000, 3750],
            'later that day' => ['2027-06-16 23:59:59', 50000, 3750],
            'rounded up' => ['2027-06-11 00:00:00', 66667, 5000],
            'last day' => ['2027-06-30 12:00:00', 3334, 250],
        ];
    }

    public function test_a_paid_upgrade_is_done_once(): void
    {
        $service = $this->service();
        $due = $service->next_due_at;
        $this->travel(10)->days();
        $invoice = $this->upgrade($service, $this->bigger());
        $item = OrderItem::query()->latest('id')->firstOrFail();
        $this->runJob($item);
        $this->assertCalls([]);

        $this->pay($invoice);
        Queue::assertPushedTimes(FulfilOrderItem::class, 2);
        $this->runJob($item);
        $this->runJob($item);

        $this->assertSame([['change-plan', ['external_id' => $service->external_id, 'plan_slug' => 'pro']]], $this->calls);
        $service = Service::query()->sole();
        $this->assertSame(['Pro', 'pro', 200000, ServiceStatus::Active], [$service->plan_name, $service->package_slug, $service->amount, $service->status]);
        $this->assertEquals($due, $service->next_due_at);
        $this->assertSame('Basic to Pro', $service->events()->where('action', 'upgraded')->sole()->note);
    }

    public function test_a_paid_upgrade_that_fails_leaves_the_service_as_it_is(): void
    {
        $this->useRealQueue();
        $service = $this->service();
        DB::table('jobs')->delete();
        $item = $this->pay($this->upgrade($service, $this->bigger()));
        $this->panelFails(422, ['ok' => false, 'message' => 'Unknown plan slug.']);
        $this->work();

        $this->assertSame([ServiceStatus::Active, 'starter', 100000], [$service->refresh()->status, $service->package_slug, $service->amount]);
        $this->assertSame('Unknown plan slug.', $item->refresh()->error);
        Notification::assertSentToTimes($this->admin, ServiceNeedsAttention::class, 1);

        // Closed in the meantime: dPanel is not asked again.
        $this->problem = null;
        $this->services->terminate($service, $this->admin, null);
        $this->calls = [];
        $this->assertRefused(BillingException::class, fn () => $this->services->fulfil($item));
        $this->assertCalls([]);
        $this->assertSame(ServiceStatus::Terminated, $service->refresh()->status);
    }

    public function test_one_upgrade_at_a_time(): void
    {
        $service = $this->service();
        $plan = $this->bigger();
        $refused = function () use ($service, $plan): void {
            $this->assertRefused(BillingException::class, fn () => app(ServiceUpgrader::class)->order($service, $plan, 100000));
            $this->assertRefused(BillingException::class, fn () => $this->services->changePlan($service, $plan, $this->admin));
        };
        $first = $this->upgrade($service, $plan);
        $refused();
        $this->payments->cancel($first);

        // Paid, but not done yet.
        $this->pay($this->upgrade($service, $plan));
        $refused();
        $this->assertCalls([]);
    }

    public function test_upgrades_that_are_not_possible(): void
    {
        $service = $this->service();
        $plan = $this->bigger();
        $same = $this->bigger(100000);
        $cheaper = $this->bigger(50000);
        $hidden = $this->bigger();
        $hidden->update(['is_public' => false]);
        $elsewhere = $this->bigger();
        $elsewhere->servers()->sync([$this->addServer()->id]);
        $gone = $this->bigger();
        $gone->update(['package_slug' => 'gone']);
        $yearly = $this->bigger();
        $yearly->prices()->update(['cycle' => 'annually']);
        $dollars = $this->bigger();
        $dollars->prices()->update(['currency' => 'USD']);

        $options = fn (): array => app(ServiceUpgrader::class)->options($service->refresh())->map(fn (array $option) => $option['plan']->id)->all();
        $this->assertSame([$plan->id], $options());
        foreach ([$same, $cheaper, $hidden, $elsewhere, $gone, $yearly, $dollars, $this->plan] as $other) {
            $this->assertRefused(BillingException::class, fn () => app(ServiceUpgrader::class)->order($service, $other, 100000));
        }

        $this->services->suspend($service, $this->admin, null);
        $this->assertSame([], $options());
        $this->services->restore($service, $this->admin);
        $this->travelTo($service->refresh()->next_due_at);
        $this->assertSame([], $options());
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_the_staff_change_a_plan_without_an_invoice(): void
    {
        $service = $this->service(ServiceStatus::Suspended);
        $this->services->changePlan($service, $this->bigger(50000), $this->admin);
        $this->assertSame(['pro', 50000, ServiceStatus::Suspended], [$service->refresh()->package_slug, $service->amount, $service->status]);
        $this->assertSame([1, 'Basic to Pro'], [Invoice::query()->count(), $service->events()->latest('id')->firstOrFail()->note]);

        $noPrice = $this->bigger();
        $noPrice->prices()->delete();
        $this->assertRefused(BillingException::class, fn () => $this->services->changePlan($service, $noPrice, $this->admin));
        $this->assertCalls(['change-plan']);
    }

    public function test_closing_hosting_cancels_its_unpaid_upgrade(): void
    {
        $service = $this->service();
        $invoice = $this->upgrade($service, $this->bigger());
        $this->services->terminate($service, $this->admin, null);
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->refresh()->status);
        $this->assertNull($this->services->openUpgrade($service));
    }

    public function test_a_closed_account_keeps_its_server_until_its_data_is_deleted(): void
    {
        $service = $this->service(ServiceStatus::Terminated);
        $this->server->update(['max_accounts' => 1]);
        // dPanel deletes once a day, so the server stays taken for two more days.
        $this->travelTo($service->delete_after?->addDays(2)->subSecond());
        $this->order()->assertSessionHasErrors('order');
        $this->order(user: User::factory()->create())->assertSessionHasErrors('order');

        $this->travel(2)->seconds();
        $this->order()->assertSessionHasNoErrors();
    }

    public function test_an_upgrade_is_not_a_second_account(): void
    {
        $service = $this->service();
        $this->server->update(['max_accounts' => 2]);
        $this->runJob($this->pay($this->upgrade($service, $this->bigger())));
        $this->assertSame(1, OrderItem::holdingPlace()->count());

        $this->order(user: User::factory()->create())->assertSessionHasNoErrors();
        $this->order(user: User::factory()->create())->assertSessionHasErrors('order');

        // Nor does it keep the place of an account that is gone.
        $this->services->terminate($service, $this->admin, null);
        $this->travel(33)->days();
        $this->order(user: User::factory()->create())->assertSessionHasNoErrors();
    }

    public function test_lost_jobs_are_queued_again(): void
    {
        $this->server->update(['max_accounts' => null]);
        $orders = [];
        foreach (['lost', 'error', 'done', 'unpaid'] as $name) {
            $this->order(user: User::factory()->create())->assertSessionHasNoErrors();
            $invoice = Invoice::query()->latest('id')->firstOrFail();
            $orders[$name] = $name === 'unpaid' ? $invoice->order?->items()->sole() : $this->pay($invoice);
        }
        $orders['error']->update(['error' => 'Email already in use.']);
        $orders['done']->update(['fulfilled_at' => now()]);
        Queue::assertPushedTimes(FulfilOrderItem::class, 3);

        // It may still wait in the queue: then it is not doubled.
        $this->travel(11)->minutes();
        $this->artisan('billing:fulfil-orders')->assertSuccessful();
        Queue::assertPushedTimes(FulfilOrderItem::class, 3);

        $this->travel(2)->hours();
        $new = $this->pay($this->invoice());
        $this->artisan('billing:fulfil-orders')->assertSuccessful();
        $this->assertSame(
            [$orders['lost']->id, $orders['error']->id, $orders['done']->id, $new->id, $orders['lost']->id],
            Queue::pushed(FulfilOrderItem::class)->map(fn (FulfilOrderItem $job) => $job->item->id)->all(),
        );
    }

    public function test_a_server_with_customers_cannot_be_deleted(): void
    {
        $delete = fn () => $this->actingAs($this->admin)->delete(route('admin.servers.destroy', $this->server));
        $refused = function () use ($delete): void {
            $delete()->assertRedirect(route('admin.servers.revoke.show', $this->server));
            $this->assertModelExists($this->server);
        };

        $invoice = $this->invoice();
        $refused();
        $item = $this->pay($invoice);
        $refused();
        $this->runJob($item);
        $refused();
        $service = Service::query()->sole();
        $this->services->terminate($service, $this->admin, null);
        $refused();

        $this->travel(33)->days();
        $delete()->assertRedirect(route('admin.servers.index'));
        $this->assertModelMissing($this->server);
        $this->assertNull($service->refresh()->server_id);
    }

    public function test_the_login_link_must_be_safe(): void
    {
        $service = $this->service();
        $this->assertSame($this->loginUrl, $this->services->loginUrl($service));
        foreach (['http://panel.test/whmcs/sso/abc', 'javascript:alert(1)', '//panel.test/sso', '/sso', ''] as $this->loginUrl) {
            $this->assertRefused(DpanelException::class, fn () => $this->services->loginUrl($service));
        }

        $this->calls = [];
        $this->services->suspend($service, $this->admin, null);
        $this->assertRefused(BillingException::class, fn () => $this->services->loginUrl($service));
        $this->assertCalls(['suspend']);
    }
}
