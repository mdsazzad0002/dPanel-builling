<?php

namespace Tests\Feature\Domains;

use App\Enums\Availability;
use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Jobs\FulfilDomainOrder;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\User;
use App\Notifications\DomainChanged;
use App\Notifications\DomainNeedsAttention;
use App\Notifications\InvoiceCreated;
use App\Notifications\PaymentReceived;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use App\Services\Domains\DomainManager;
use App\Services\Domains\DomainName;
use App\Services\Domains\DomainOrderer;
use App\Services\Domains\DomainSearch;
use App\Services\Domains\RegistrarDomain;
use App\Services\Domains\RegistrarException;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Fakes\FakeRegistrar;
use Throwable;

/** From a paid invoice to a closed domain, against a registrar that can lose its answers. */
class DomainLifecycleTest extends DomainTestCase
{
    private const CODE = 'epp-Top-Secret-1';

    private const NAMESERVERS = ['ns1.demo.test', 'ns2.demo.test'];

    private DomainManager $domains;

    private DomainOrderer $orders;

    private PaymentRecorder $payments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-01 10:00:00');
        // Payments only queue the work; each test says when it runs.
        Queue::fake([FulfilDomainOrder::class]);
        $this->domains = app(DomainManager::class);
        $this->orders = app(DomainOrderer::class);
        $this->payments = app(PaymentRecorder::class);
    }

    private function order(string $name = 'example.com', int $years = 1, ?string $code = null, ?User $user = null, ?int $total = null, Currency $currency = Currency::BDT): Invoice
    {
        $parsed = DomainName::full($name, Tld::query()->with('prices')->get()) ?? throw new RuntimeException("{$name} is not for sale.");
        $action = $code === null ? DomainAction::Register : DomainAction::Transfer;
        $total ??= $parsed->tld === null ? 0 : (int) $this->orders->quote($parsed->tld, $action, $years, $currency)?->total;

        return $this->orders->order($user ?? $this->client, $parsed, $years, $currency, self::NAMESERVERS, $code, $this->details(), $total);
    }

    private function pay(Invoice $invoice): DomainOrder
    {
        $this->payments->record($invoice, $this->admin, $invoice->balance(), null, null);

        return $this->item($invoice);
    }

    private function item(Invoice $invoice): DomainOrder
    {
        return DomainOrder::query()->where('order_id', $invoice->order_id)->sole();
    }

    private function renewal(Domain $domain, int $years = 1): Invoice
    {
        return $this->orders->renew($domain, $years, null);
    }

    /** A worker that gets this job once; a problem that can pass comes back as an exception. */
    private function runJob(DomainOrder $item): void
    {
        $this->domains->fulfil(DomainOrder::query()->findOrFail($item->id));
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

    private function lost(): RegistrarException
    {
        return new RegistrarException('The registrar did not answer.');
    }

    private function refusal(): RegistrarException
    {
        return new RegistrarException('Not enough money in the account.', true);
    }

    /** @param class-string<Throwable> $exception */
    private function assertRefused(string $exception, Closure $action, string $message = ''): void
    {
        try {
            $action();
        } catch (Throwable $e) {
            $this->assertInstanceOf($exception, $e, $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('It was not refused.');
    }

    /** @param list<string> $changes */
    private function assertCalls(array $changes): void
    {
        $this->assertSame($changes, array_column($this->registrar->calls, 0));
    }

    /** @param list<string> $actions */
    private function assertEvents(Domain $domain, array $actions): void
    {
        $this->assertSame($actions, $domain->events()->orderBy('id')->pluck('action')->all());
    }

    /** @param list<string> $actions what the customer was told about their domains */
    private function assertTold(array $actions, ?User $user = null): void
    {
        $this->assertSame($actions, Notification::sent($user ?? $this->client, DomainChanged::class)->map(fn (DomainChanged $mail) => $mail->action)->values()->all());
    }

    // From an order to a domain.

    public function test_a_paid_invoice_becomes_a_registered_domain(): void
    {
        $this->useRealQueue();
        config(['queue.default' => 'sync']);
        $invoice = $this->order(years: 2);
        $this->assertSame([InvoiceStatus::Unpaid, 300000], [$invoice->status, $invoice->total]);
        $this->assertSame('Registration of example.com, 2 years', $invoice->items()->sole()->description);
        $this->assertSame([0, []], [Domain::query()->count(), $this->registrar->calls]);

        $this->payments->record($invoice, $this->admin, 299999, null, null);
        $this->assertSame([0, []], [Domain::query()->count(), $this->registrar->calls]);
        $this->payments->record($invoice, $this->admin, 1, null, null);

        $domain = Domain::query()->sole();
        $this->assertSame([['register', 'example.com', 2]], $this->registrar->calls);
        $this->assertSame(
            [$this->client->id, 'example.com', 'example.com', 'fake', DomainStatus::Active, Currency::BDT, self::NAMESERVERS, true, true],
            [$domain->user_id, $domain->name, $domain->claim, $domain->registrar, $domain->status, $domain->currency, $domain->nameservers, $domain->is_locked, $domain->auto_renew],
        );
        $this->assertSame(['2027-06-01', '2029-06-01'], [$domain->registered_at?->toDateString(), $domain->expires_at?->toDateString()]);
        $item = $this->item($invoice);
        $this->assertSame([$domain->id, null], [$item->domain_id, $item->error]);
        $this->assertNotNull($item->fulfilled_at);
        $this->assertEvents($domain, ['registered']);
        $this->assertTold(['registered']);
        Notification::assertSentToTimes($this->client, InvoiceCreated::class, 1);
        Notification::assertSentToTimes($this->client, PaymentReceived::class, 2);
        Notification::assertNothingSentTo($this->admin);
    }

    public function test_the_work_is_queued_once(): void
    {
        $invoice = $this->order();
        Queue::assertNothingPushed();
        $this->pay($invoice);
        $this->assertRefused(BillingException::class, fn () => $this->payments->record($invoice, $this->admin, 1, null, null));

        Queue::assertPushedTimes(FulfilDomainOrder::class, 1);
        $this->assertSame([DomainStatus::Pending, null], [Domain::query()->sole()->status, Domain::query()->sole()->claim]);
    }

    public function test_a_free_order_is_done_too(): void
    {
        $this->com->prices()->where('currency', 'BDT')->update(['register' => 0]);
        $this->runJob($this->item($this->order()));
        $this->assertSame(DomainStatus::Active, Domain::query()->sole()->status);
    }

    public function test_the_same_job_twice_does_the_work_once(): void
    {
        $item = $this->pay($this->order());
        $this->runJob($item);
        $this->runJob($item);
        $renewal = $this->pay($this->renewal(Domain::query()->sole()));
        $this->runJob($renewal);
        $this->runJob($renewal);
        $this->runJob($item);
        $transfer = $this->pay($this->order('moving.com', code: self::CODE));
        $this->runJob($transfer);
        $this->runJob($transfer);

        $this->assertCalls(['register', 'renew', 'transfer']);
        $this->assertTold(['registered', 'renewed', 'transfer_started']);
    }

    public function test_an_order_that_is_not_paid_does_nothing(): void
    {
        $domain = $this->domain();
        $new = $this->domain(['name' => 'new.com', 'status' => DomainStatus::Pending, 'expires_at' => null]);
        foreach (['pending', 'cancelled'] as $status) {
            $renewal = $this->domainOrder($domain, DomainAction::Renew, orderStatus: $status);
            $registration = $this->domainOrder($new, DomainAction::Register, orderStatus: $status);
            $this->runJob($renewal);
            $this->runJob($registration);
            $this->assertNull($registration->refresh()->started_at);
            $this->assertRefused(BillingException::class, fn () => $this->domains->markDone($renewal, $this->admin, now()->addYears(5)->toImmutable()), 'not waiting');
        }
        $this->assertCalls([]);
        $this->assertTold([]);
    }

    // Lost answers: never pay the registrar twice.

    /** @param Closure(self): Invoice $order */
    #[DataProvider('actions')]
    public function test_a_lost_answer_is_not_paid_for_twice(Closure $order, string $change, string $told): void
    {
        $this->useRealQueue();
        $item = $this->pay($order($this));
        $this->registrar->failAfter = $this->lost();
        $this->work();
        $this->assertSame([null, null], [$item->refresh()->fulfilled_at, $item->error]);
        $this->assertNotNull($item->started_at);
        $this->assertTold([]);

        // In between, the date of the registrar is taken over.
        $this->domains->sync($item->domain ?? throw new RuntimeException);
        $this->travel(61)->seconds();
        $this->work();

        $this->assertCalls([$change]);
        $this->assertNotNull($item->refresh()->fulfilled_at);
        $this->assertNull($item->auth_code);
        $this->assertTold([$told]);
        $this->assertSame(0, DB::table('jobs')->count());
        Notification::assertNotSentTo($this->admin, DomainNeedsAttention::class);
        if ($change === 'renew') {
            $this->assertSame('2028-12-01', Domain::query()->sole()->expires_at?->toDateString());
        }
    }

    /** @return array<string, array{Closure(self): Invoice, string, string}> */
    public static function actions(): array
    {
        return [
            'register' => [fn (self $test) => $test->order(), 'register', 'registered'],
            'transfer' => [fn (self $test) => $test->order(code: self::CODE), 'transfer', 'transfer_started'],
            'renew' => [fn (self $test) => $test->renewal($test->domain(['expires_at' => '2027-12-01 00:00:00'])), 'renew', 'renewed'],
        ];
    }

    /** @param Closure(self): Invoice $order */
    #[DataProvider('actions')]
    public function test_what_never_arrived_is_asked_again(Closure $order, string $change, string $told): void
    {
        $item = $this->pay($order($this));
        $this->registrar->failBefore = $this->lost();
        $this->assertRefused(RegistrarException::class, fn () => $this->runJob($item));
        $this->runJob($item);

        $this->assertCalls([$change, $change]);
        $this->assertSame($this->registrar->calls[0], $this->registrar->calls[1]);
        $this->assertTold([$told]);
    }

    public function test_a_second_renewal_order_is_not_taken_for_the_first(): void
    {
        $domain = $this->domain(['expires_at' => '2027-12-01 00:00:00']);
        foreach (['2028-12-01', '2029-12-01'] as $date) {
            $this->runJob($this->pay($this->renewal($domain->refresh())));
            $this->assertSame($date, $domain->refresh()->expires_at?->toDateString());
        }
        $this->assertCalls(['renew', 'renew']);
    }

    public function test_a_renewal_starts_at_the_date_of_the_registrar(): void
    {
        $domain = $this->domain(['expires_at' => '2027-12-01 00:00:00']);
        $this->registrar->put('example.com', CarbonImmutable::parse('2028-03-05 00:00:00'));
        $item = $this->pay($this->renewal($domain, 2));
        $this->runJob($item);

        $this->assertSame(['2028-03-05', '2030-03-05'], [$item->refresh()->expires_before?->toDateString(), $domain->refresh()->expires_at?->toDateString()]);
    }

    // Problems.

    /** @param Closure(self): Invoice $order */
    #[DataProvider('actions')]
    public function test_when_the_registrar_says_no_the_staff_must_look(Closure $order, string $change, string $told): void
    {
        $this->useRealQueue();
        $item = $this->pay($order($this));
        $this->registrar->failBefore = $this->refusal();
        $this->work();
        $this->travel(3)->hours();
        $this->artisan('billing:fulfil-orders');
        $this->work();

        $this->assertCalls([$change]);
        $this->assertSame(['Not enough money in the account.', null], [$item->refresh()->error, $item->fulfilled_at]);
        $domain = Domain::query()->tap(Domain::needingAttention(...))->sole();
        $this->assertEvents($domain, ['waiting']);
        $this->assertTold([]);
        Notification::assertSentToTimes($this->admin, DomainNeedsAttention::class, 1);

        // The staff solved it and try again.
        FulfilDomainOrder::dispatch($item);
        $this->work();
        $this->assertCalls([$change, $change]);
        $this->assertNull($item->refresh()->error);
        $this->assertNotNull($item->fulfilled_at);
        $this->assertTold([$told]);
        $this->assertSame(0, Domain::query()->tap(Domain::needingAttention(...))->count());
    }

    public function test_a_problem_that_stays_is_tried_five_times(): void
    {
        $this->useRealQueue();
        $item = $this->pay($this->order());
        foreach ([60, 300, 900, 1800, 7200] as $try => $wait) {
            $this->registrar->failBefore = $this->lost();
            $this->work();
            $this->assertCount($try + 1, $this->registrar->calls);
            Notification::assertSentToTimes($this->admin, DomainNeedsAttention::class, $try === 4 ? 1 : 0);
            // Waiting jobs are not doubled, and not done too early.
            $this->artisan('billing:fulfil-orders');
            $this->travel($wait - 1)->seconds();
            $this->work();
            $this->assertCount($try + 1, $this->registrar->calls);
            $this->travel(1)->seconds();
        }
        $this->work();

        $this->assertCount(5, $this->registrar->calls);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame('The registrar did not answer.', $item->refresh()->error);
        $this->assertSame(DomainStatus::Pending, Domain::query()->sole()->status);
    }

    public function test_a_registration_that_is_not_active_yet_is_not_ordered_again(): void
    {
        $item = $this->pay($this->order());
        $this->registrar->failAfter = $this->lost();
        $this->assertRefused(RegistrarException::class, fn () => $this->runJob($item));
        $this->registrar->domains['example.com'] = new RegistrarDomain(false, null);
        $this->assertRefused(RegistrarException::class, fn () => $this->runJob($item), 'not active yet');
        $this->assertSame(DomainStatus::Pending, Domain::query()->sole()->status);

        $this->registrar->put('example.com', CarbonImmutable::parse('2028-06-01'));
        $this->runJob($item);
        $this->assertSame(DomainStatus::Active, Domain::query()->sole()->status);
        $this->assertCalls(['register']);
    }

    public function test_a_renewal_without_a_new_date_is_not_done(): void
    {
        $domain = $this->domain(['expires_at' => '2027-12-01 00:00:00']);
        $registrar = new class extends FakeRegistrar
        {
            public function renew(string $name, int $years, CarbonImmutable $expiresAt): void
            {
                $this->calls[] = ['renew', $name, $expiresAt->toDateTimeString()];
            }
        };
        $registrar->put('example.com', CarbonImmutable::parse('2027-12-01'));
        $this->app->instance(FakeRegistrar::class, $registrar);
        $item = $this->pay($this->renewal($domain));
        $this->assertRefused(RegistrarException::class, fn () => $this->runJob($item), 'still the old one');
        $this->assertRefused(RegistrarException::class, fn () => $this->runJob($item), 'still the old one');
        $this->assertSame('2027-12-01', $domain->refresh()->expires_at?->toDateString());

        // The registrar gets the same end date each time, so it can see that it is a repeat.
        $this->assertSame(array_fill(0, 2, ['renew', 'example.com', '2027-12-01 00:00:00']), $registrar->calls);
        $registrar->put('example.com', CarbonImmutable::parse('2028-12-01'));
        $this->runJob($item);
        $this->assertCount(2, $registrar->calls);
        $this->assertSame('2028-12-01', $domain->refresh()->expires_at?->toDateString());
    }

    public function test_a_domain_that_was_already_in_the_account_is_not_given_away(): void
    {
        foreach ([null, self::CODE] as $i => $code) {
            $item = $this->pay($this->order("there{$i}.com", code: $code));
            $this->registrar->put("there{$i}.com", CarbonImmutable::parse('2030-01-01'));
            $this->assertRefused(BillingException::class, fn () => $this->runJob($item), 'already in our account');
            $this->assertRefused(BillingException::class, fn () => $this->runJob($item), 'already in our account');
            $this->assertNull($item->refresh()->started_at);
        }
        $this->assertCalls([]);
        $this->assertTold([]);
    }

    public function test_a_renewal_of_a_domain_that_is_gone_is_for_the_staff(): void
    {
        $item = $this->pay($this->renewal($this->domain()));
        $this->registrar->domains = [];
        $this->assertRefused(BillingException::class, fn () => $this->runJob($item), 'not in our account');
        $this->assertCalls([]);
    }

    public function test_two_customers_paid_for_the_same_name(): void
    {
        $this->useRealQueue();
        $other = User::factory()->create();
        $invoices = [$this->order(), $this->order(user: $other)];
        // The one who paid first gets it, not the one who ordered first.
        $first = $this->pay($invoices[1]);
        $second = $this->pay($invoices[0]);
        $this->work();
        $this->work();

        $this->assertCalls(['register']);
        $this->assertSame([DomainStatus::Active, $other->id], [$first->refresh()->domain?->status, $first->domain?->user_id]);
        $this->assertSame([DomainStatus::Pending, null], [$second->refresh()->domain?->status, $second->domain?->claim]);
        $this->assertStringContainsString('Another customer got this domain first', (string) $second->error);
        Notification::assertSentToTimes($this->admin, DomainNeedsAttention::class, 1);
        $this->assertTold(['registered'], $other);
        $this->assertTold([]);
        $this->assertRefused(BillingException::class, fn () => $this->domains->markDone($second, $this->admin, now()->addYear()->toImmutable()), 'Another customer');

        // Closing the one that never came leaves the other alone.
        $this->domains->close($second->domain ?? throw new RuntimeException, $this->admin, 'Refunded');
        $this->assertSame('example.com', $first->domain?->refresh()->claim);
    }

    public function test_a_phone_number_without_a_country_code_stops_before_the_registrar(): void
    {
        $this->useRealQueue();
        foreach ([DomainAction::Register, DomainAction::Transfer] as $action) {
            $domain = $this->domain(['name' => $action->value.'.com', 'status' => DomainStatus::Pending, 'expires_at' => null]);
            $item = $this->domainOrder($domain, $action, ['contact' => ['phone' => '01700-000000'] + $this->owner(), 'auth_code' => self::CODE]);
            FulfilDomainOrder::dispatch($item);
            $this->work();
            $this->assertSame(['The phone number of the customer has no country code.', null], [$item->refresh()->error, $item->started_at]);
        }
        $this->assertCalls([]);
        Notification::assertSentToTimes($this->admin, DomainNeedsAttention::class, 2);
    }

    public function test_a_lost_job_is_queued_again(): void
    {
        $item = $this->pay($this->order());
        $domain = $this->domain(['name' => 'other.com']);
        $this->domainOrder($domain, DomainAction::Renew, ['error' => 'For the staff']);
        $this->domainOrder($domain, DomainAction::Renew, ['fulfilled_at' => now()]);
        $this->domainOrder($domain, DomainAction::Renew, orderStatus: 'cancelled');
        $this->order('unpaid.com');
        // The worker that had the job is gone, and so is its lock.
        Queue::fake([FulfilDomainOrder::class]);
        Cache::flush();
        $this->artisan('billing:fulfil-orders')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travel(11)->minutes();
        $this->artisan('billing:fulfil-orders')->assertSuccessful();
        $this->artisan('billing:fulfil-orders')->assertSuccessful();
        Queue::assertPushedTimes(FulfilDomainOrder::class, 1);
        Queue::assertPushed(fn (FulfilDomainOrder $job) => $job->item->is($item));
    }

    public function test_only_one_change_of_a_name_at_a_time(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $item = $this->pay($this->order());
        $lock = Cache::lock('domain:example.com', 180);
        $lock->get();
        $this->assertRefused(RegistrarException::class, fn () => $this->runJob($item), 'still running');
        $this->assertCalls([]);

        $lock->release();
        $this->runJob($item);
        $this->assertCalls(['register']);
    }

    // By hand.

    public function test_the_staff_register_it_by_hand(): void
    {
        $this->useRealQueue();
        $item = $this->pay($this->order('example.com.bd', 2));
        $this->work();
        $domain = Domain::query()->sole();
        $this->assertSame([DomainStatus::Pending, 'example.com.bd'], [$domain->status, $domain->claim]);
        $this->assertStringContainsString('by hand', (string) $item->refresh()->error);
        Notification::assertSentToTimes($this->admin, DomainNeedsAttention::class, 1);
        $this->assertTold([]);

        $this->domains->markDone($item, $this->admin, CarbonImmutable::parse('2029-06-03'));
        $domain->refresh();
        $this->assertSame([DomainStatus::Active, '2029-06-03', self::NAMESERVERS], [$domain->status, $domain->expires_at?->toDateString(), $domain->nameservers]);
        $this->assertSame([null, $this->admin->id], [$item->refresh()->error, $domain->events()->where('action', 'registered')->sole()->user_id]);
        $this->assertEvents($domain, ['waiting', 'registered']);
        $this->assertTold(['registered']);

        $this->assertRefused(BillingException::class, fn () => $this->domains->markDone($item, $this->admin, CarbonImmutable::parse('2035-01-01')), 'not waiting');
        $this->assertSame('2029-06-03', $domain->refresh()->expires_at?->toDateString());
        $this->assertFalse($this->domains->canBeManaged($domain));
        $this->assertRefused(BillingException::class, fn () => $this->domains->setNameservers($domain, self::NAMESERVERS, $this->client), 'by hand');
        $this->assertCalls([]);
    }

    public function test_the_staff_renew_it_by_hand(): void
    {
        $domain = $this->domain(['name' => 'example.com.bd', 'tld_id' => $this->bd->id, 'registrar' => 'manual', 'status' => DomainStatus::Expired, 'expires_at' => '2027-05-20 00:00:00', 'nameservers' => ['ns1.own.test', 'ns2.own.test']]);
        $item = $this->pay($this->renewal($domain));
        $this->assertRefused(BillingException::class, fn () => $this->runJob($item), 'by hand');
        $this->domains->markDone($item, $this->admin, CarbonImmutable::parse('2028-05-20'));

        $domain->refresh();
        $this->assertSame([DomainStatus::Active, '2028-05-20', ['ns1.own.test', 'ns2.own.test']], [$domain->status, $domain->expires_at?->toDateString(), $domain->nameservers]);
        $this->assertTold(['renewed']);
    }

    public function test_a_job_after_the_staff_did_it_does_nothing(): void
    {
        $item = $this->pay($this->order());
        $this->domains->markDone($item, $this->admin, CarbonImmutable::parse('2028-06-01'));
        $this->runJob($item);
        $this->assertCalls([]);
        $this->assertTold(['registered']);
    }

    // Renewals.

    public function test_an_expired_domain_is_renewed(): void
    {
        $domain = $this->domain(['expires_at' => '2027-05-20 00:00:00']);
        $this->domains->sync($domain);
        $this->assertSame(DomainStatus::Expired, $domain->refresh()->status);
        $this->runJob($this->pay($this->renewal($domain)));

        $this->assertSame([DomainStatus::Active, '2028-05-20'], [$domain->refresh()->status, $domain->expires_at?->toDateString()]);
        $this->assertTold(['expired', 'renewed']);
    }

    public function test_only_one_renewal_can_wait(): void
    {
        $domain = $this->domain();
        $invoice = $this->renewal($domain);
        $again = fn () => $this->renewal($domain);
        $this->assertSame([], $this->orders->renewals($domain));
        $this->assertRefused(BillingException::class, $again);

        $this->payments->cancel($invoice);
        $item = $this->pay($this->renewal($domain));
        // Paid but not done: the end date is still the old one.
        $this->assertRefused(BillingException::class, $again);

        $this->runJob($item);
        $this->assertNotSame([], $this->orders->renewals($domain->refresh()));
        $this->assertCalls(['renew']);
    }

    #[DataProvider('yearsLeft')]
    public function test_a_domain_is_never_renewed_more_than_ten_years_ahead(string $expiresAt, int $most, string $status = 'active'): void
    {
        $domain = $this->domain(['expires_at' => $expiresAt, 'status' => $status]);
        $quotes = $this->orders->renewals($domain);

        $this->assertSame($most === 0 ? [] : range(1, $most), array_keys($quotes));
        foreach ([0, -1, $most + 1] as $years) {
            $this->assertRefused(BillingException::class, fn () => $this->renewal($domain, $years), 'not possible');
        }
        if ($most > 0) {
            $this->assertSame($most * 180000, $this->renewal($domain, $most)->total);
        }
    }

    /** @return array<string, array{0: string, 1: int, 2?: string}> */
    public static function yearsLeft(): array
    {
        return [
            'expired' => ['2027-05-20 00:00:00', 10, 'expired'],
            'some months' => ['2027-12-01 00:00:00', 9],
            'exactly one year' => ['2028-06-01 10:00:00', 9],
            'a day more than one year' => ['2028-06-02 10:00:00', 8],
            'nine years' => ['2036-06-01 10:00:00', 1],
            'more than nine years' => ['2036-06-02 10:00:00', 0],
            'ten years' => ['2037-06-01 10:00:00', 0],
        ];
    }

    public function test_a_renewal_follows_the_ending_and_the_currency_of_the_domain(): void
    {
        $domain = $this->domain(['currency' => 'USD']);
        $this->com->update(['max_years' => 3, 'is_active' => false]);
        $this->assertSame([1 => 1499, 2 => 2998, 3 => 4497], array_map(fn ($quote) => $quote->total, $this->orders->renewals($domain)));

        foreach (['status' => DomainStatus::Transferring, 'expires_at' => null, 'tld_id' => null] as $key => $value) {
            $this->assertSame([], $this->orders->renewals($this->domain([$key => $value, 'name' => "{$key}.com"])), $key);
        }
        $this->com->prices()->where('currency', 'USD')->delete();
        $this->assertSame([], $this->orders->renewals($domain->refresh()));
    }

    // What can be ordered.

    public function test_the_price_is_the_one_that_the_customer_saw(): void
    {
        $this->com->prices()->where('currency', 'BDT')->update(['register' => 170000, 'renew' => 190000, 'transfer' => 180000]);
        $domain = $this->domain(['name' => 'mine.com']);
        $this->assertRefused(BillingException::class, fn () => $this->order(total: 150000), 'price has changed');
        $this->assertRefused(BillingException::class, fn () => $this->order(code: self::CODE, total: 160000), 'price has changed');
        $this->assertRefused(BillingException::class, fn () => $this->orders->renew($domain, 1, 180000), 'price has changed');
        $this->assertSame([0, 0, null], [Invoice::query()->count(), DomainOrder::query()->count(), $this->client->profile()->first()]);

        // A price in the invoice stays, also when it changes before the payment.
        Setting::write(['tax_rate' => '15']);
        $invoice = $this->order(years: 2);
        $this->com->prices()->update(['register' => 999999]);
        $this->assertSame([340000, 51000, 391000, 340000], [$invoice->subtotal, $invoice->tax, $invoice->total, $this->item($invoice)->amount]);
    }

    public function test_the_years_and_prices_of_an_ending_are_the_limit(): void
    {
        foreach ([0, -1, 11] as $years) {
            $this->assertRefused(BillingException::class, fn () => $this->order(years: $years, total: 150000 * $years), 'not possible');
        }
        $this->assertRefused(BillingException::class, fn () => $this->order('example.com.bd', 3), 'not possible');
        $this->assertRefused(BillingException::class, fn () => $this->order('example.com.bd', currency: Currency::USD), 'not possible');
        // A transfer is one year, and only where it has a price.
        $this->assertRefused(BillingException::class, fn () => $this->order(years: 2, code: self::CODE, total: 320000), 'not possible');
        $this->assertRefused(BillingException::class, fn () => $this->order('example.com.bd', code: self::CODE), 'not possible');
        $this->assertSame(0, Invoice::query()->count());

        $this->assertSame(1500000, $this->order(years: 10)->total);
    }

    public function test_a_name_that_is_not_free_is_not_sold(): void
    {
        Exceptions::fake();
        $other = User::factory()->create();
        $this->registrar->taken = ['example.com'];
        $this->assertRefused(BillingException::class, fn () => $this->order(), 'cannot be registered');
        $this->assertRefused(BillingException::class, fn () => $this->order('taken.com.bd'), 'cannot be registered');
        // Registered elsewhere is what a transfer needs.
        $this->order(code: self::CODE);

        $this->registrar->taken = [];
        $this->registrar->checkFails = $this->lost();
        $this->assertRefused(BillingException::class, fn () => $this->order('new.com'), 'cannot be registered');
        Exceptions::assertReported(RegistrarException::class);
        $this->registrar->checkFails = null;

        $this->domain(['name' => 'mine.com']);
        foreach ([$this->client, $other] as $user) {
            $this->assertRefused(BillingException::class, fn () => $this->order('mine.com', user: $user), 'cannot be registered');
            $this->assertRefused(BillingException::class, fn () => $this->order('mine.com', code: self::CODE, user: $user), 'already with us');
        }
    }

    public function test_an_order_asks_the_registrar_again(): void
    {
        $search = app(DomainSearch::class);
        $this->assertSame(Availability::Available, $search->check('example', collect([$this->com]))['com']);
        $this->registrar->taken = ['example.com'];
        $this->assertSame(Availability::Available, $search->check('example', collect([$this->com]))['com']);
        $this->assertRefused(BillingException::class, fn () => $this->order(), 'cannot be registered');
        $this->assertSame(Availability::Taken, $search->check('example', collect([$this->com]))['com']);
    }

    public function test_a_search_mixes_registrars_and_knows_our_own_domains(): void
    {
        Exceptions::fake();
        $search = app(DomainSearch::class);
        $tlds = collect([$this->com, $this->bd]);
        $this->assertSame(['com' => Availability::Available, 'com.bd' => Availability::Likely], $search->check('example', $tlds));
        $this->domain();
        $this->assertSame(['com' => Availability::Taken, 'com.bd' => Availability::Likely], $search->check('example', $tlds));

        // One registrar that is down does not stop the others, and is asked again next time.
        $this->registrar->checkFails = $this->lost();
        $this->assertSame(['com' => Availability::Unknown, 'com.bd' => Availability::Taken], $search->check('taken', $tlds));
        $this->registrar->checkFails = null;
        $this->assertSame(Availability::Available, $search->check('taken', $tlds)['com']);
    }

    public function test_a_customer_orders_a_name_once(): void
    {
        $invoice = $this->order();
        $this->assertRefused(BillingException::class, fn () => $this->order(), 'already ordered');
        $this->assertRefused(BillingException::class, fn () => $this->order(code: self::CODE), 'already ordered');

        $this->payments->cancel($invoice);
        $this->pay($this->order());
        $this->assertRefused(BillingException::class, fn () => $this->order(), 'already ordered');
    }

    // The daily comparison with the registrar.

    public function test_a_transfer_arrives(): void
    {
        $item = $this->pay($this->order(code: self::CODE));
        $this->runJob($item);
        $domain = Domain::query()->sole();
        $this->assertSame([['transfer', 'example.com', self::CODE]], $this->registrar->calls);
        $this->assertSame([DomainStatus::Transferring, 'example.com', null], [$domain->status, $domain->claim, $domain->expires_at]);

        $this->artisan('billing:sync-domains')->assertSuccessful();
        $this->registrar->domains = [];
        $this->artisan('billing:sync-domains')->assertSuccessful();
        $this->assertSame(DomainStatus::Transferring, $domain->refresh()->status);

        $this->registrar->domains['example.com'] = new RegistrarDomain(true, CarbonImmutable::parse('2029-02-03'), ['ns1.old.test', 'ns2.old.test'], false, CarbonImmutable::parse('2015-02-03'));
        $this->artisan('billing:sync-domains')->assertSuccessful();
        $this->artisan('billing:sync-domains')->assertSuccessful();
        $domain->refresh();
        $this->assertSame(
            [DomainStatus::Active, '2029-02-03', '2015-02-03', ['ns1.old.test', 'ns2.old.test'], false],
            [$domain->status, $domain->expires_at?->toDateString(), $domain->registered_at?->toDateString(), $domain->nameservers, $domain->is_locked],
        );
        $this->assertEvents($domain, ['transfer_started', 'active']);
        $this->assertTold(['transfer_started', 'active']);
    }

    public function test_the_end_date_passes_and_is_moved(): void
    {
        $domain = $this->domain(['expires_at' => '2027-06-10 00:00:00']);
        $byHand = $this->domain(['name' => 'example.com.bd', 'registrar' => 'manual', 'expires_at' => '2027-06-10 00:00:00']);
        $this->artisan('billing:sync-domains');
        $this->travelTo('2027-06-09 23:00:00');
        $this->artisan('billing:sync-domains');
        $this->assertTold([]);
        $this->travelTo('2027-06-11 00:00:00');
        $this->artisan('billing:sync-domains');
        $this->artisan('billing:sync-domains');
        $this->assertSame([DomainStatus::Expired, DomainStatus::Expired], [$domain->refresh()->status, $byHand->refresh()->status]);
        $this->assertTold(['expired', 'expired']);

        // Somebody renewed it at the registrar itself.
        $this->registrar->put('example.com', CarbonImmutable::parse('2028-06-10'));
        $this->artisan('billing:sync-domains');
        $this->assertSame(DomainStatus::Expired, $domain->refresh()->status);
        $this->travel(21)->hours();
        $this->artisan('billing:sync-domains');
        $this->assertSame([DomainStatus::Active, '2028-06-10'], [$domain->refresh()->status, $domain->expires_at?->toDateString()]);
        $this->assertSame('example.com', $domain->claim);
        $this->assertTold(['expired', 'expired', 'active']);
        $this->assertCalls([]);
    }

    public function test_what_the_registrar_does_not_know_stays_as_it_is(): void
    {
        $domain = $this->domain();
        $before = $domain->refresh()->only(['status', 'claim', 'expires_at', 'nameservers', 'is_locked']);
        $this->registrar->domains = [];
        $this->domains->sync($domain);
        $this->registrar->domains['example.com'] = new RegistrarDomain(true, null);
        $this->domains->sync($domain);

        $this->assertEquals($before, $domain->refresh()->only(array_keys($before)));
        $this->assertNotNull($domain->synced_at);
        $this->assertEvents($domain, []);
        $this->assertTold([]);
    }

    public function test_one_domain_that_cannot_be_read_does_not_stop_the_others(): void
    {
        Exceptions::fake();
        $registrar = new class extends FakeRegistrar
        {
            public function find(string $name): ?RegistrarDomain
            {
                return $name === 'down.com' ? throw new RegistrarException('Down') : parent::find($name);
            }
        };
        $this->app->instance(FakeRegistrar::class, $this->registrar = $registrar);
        $down = $this->domain(['name' => 'down.com', 'expires_at' => '2027-05-01 00:00:00']);
        $fine = $this->domain(['name' => 'fine.com']);
        $this->registrar->put('fine.com', CarbonImmutable::parse('2031-01-01'));
        $this->artisan('billing:sync-domains')->assertSuccessful();

        $this->assertSame([DomainStatus::Active, null], [$down->refresh()->status, $down->synced_at]);
        $this->assertSame('2031-01-01', $fine->refresh()->expires_at?->toDateString());
        Exceptions::assertReportedCount(1);
        $this->assertTold([]);
    }

    public function test_closed_and_waiting_domains_are_not_compared(): void
    {
        foreach ([DomainStatus::Closed, DomainStatus::Pending] as $status) {
            $domain = $this->domain(['name' => "{$status->value}.com", 'status' => $status]);
            $this->registrar->put($domain->name, CarbonImmutable::parse('2031-01-01'));
            $this->domains->sync($domain);
            $this->artisan('billing:sync-domains');
            $this->assertSame([$status, null], [$domain->refresh()->status, $domain->synced_at]);
        }
    }

    // Closing.

    public function test_closing_cancels_the_renewal_and_frees_the_name(): void
    {
        $other = User::factory()->create();
        $domain = $this->domain();
        $invoice = $this->renewal($domain);
        $unrelated = $this->order('another.com');
        $this->domains->close($domain, $this->admin, 'Moved away');

        $this->assertSame([DomainStatus::Closed, null, false], [$domain->refresh()->status, $domain->claim, $domain->auto_renew]);
        $this->assertSame([InvoiceStatus::Cancelled, OrderStatus::Cancelled], [$invoice->refresh()->status, $invoice->order?->status]);
        $this->assertSame(InvoiceStatus::Unpaid, $unrelated->refresh()->status);
        $event = $domain->events()->sole();
        $this->assertSame(['closed', 'Moved away', $this->admin->id], [$event->action, $event->note, $event->user_id]);
        $this->assertRefused(BillingException::class, fn () => $this->domains->close($domain, $this->admin, null), 'already closed');
        $this->assertRefused(BillingException::class, fn () => $this->renewal($domain));
        $this->assertCalls([]);

        $this->registrar->domains = [];
        $this->runJob($this->pay($this->order(user: $other)));
        $this->assertSame($other->id, Domain::query()->where('claim', 'example.com')->sole()->user_id);
        $this->assertSame(DomainStatus::Closed, $domain->refresh()->status);
    }

    public function test_the_same_customer_can_order_a_closed_name_again(): void
    {
        $item = $this->pay($this->order());
        $this->domains->close(Domain::query()->sole(), $this->admin, 'Refunded');
        $this->assertRefused(BillingException::class, fn () => $this->runJob($item), 'closed');
        $this->assertCalls([]);

        $this->runJob($this->pay($this->order()));
        $this->assertSame(['closed', 'active'], DB::table('domains')->orderBy('id')->pluck('status')->all());
        $this->assertCalls(['register']);
    }

    public function test_a_renewal_with_money_on_it_stays_for_the_staff(): void
    {
        $this->useRealQueue();
        $domain = $this->domain();
        $invoice = $this->renewal($domain);
        $payment = $this->payments->claim($invoice, 'TRX1');
        $this->domains->close($domain, $this->admin, null);
        $this->assertSame([DomainStatus::Closed, InvoiceStatus::Unpaid], [$domain->refresh()->status, $invoice->refresh()->status]);

        $this->payments->approve($payment, $this->admin);
        $this->work();
        $this->assertCalls([]);
        $this->assertSame(DomainStatus::Closed, $domain->refresh()->status);
        $this->assertStringContainsString('closed', (string) $this->item($invoice)->error);
        Notification::assertSentToTimes($this->admin, DomainNeedsAttention::class, 1);
    }

    // Settings, secrets and messages.

    public function test_the_owner_hears_of_changes_that_can_take_the_domain_away(): void
    {
        $domain = $this->domain();
        $this->domains->setNameservers($domain, ['ns1.new.test', 'ns2.new.test'], $this->client);
        $this->domains->setLock($domain, false, $this->admin);
        $this->assertSame('SECRET-CODE', $this->domains->authCode($domain, $this->admin));
        $this->assertTold(['nameservers_changed', 'unlocked', 'code_shown']);
        $this->domains->setLock($domain, true, $this->client);
        $this->domains->setAutoRenew($domain, false, $this->client);

        $this->assertTold(['nameservers_changed', 'unlocked', 'code_shown']);
        $this->assertEvents($domain, ['nameservers_changed', 'unlocked', 'code_shown', 'locked', 'renewal_off']);
        $this->assertSame([['ns1.new.test', 'ns2.new.test'], true, false], [$domain->refresh()->nameservers, $domain->is_locked, $domain->auto_renew]);
        $this->assertStringNotContainsString('SECRET-CODE', $this->everythingWrittenDown());
        Notification::assertNothingSentTo($this->admin);
    }

    public function test_a_change_that_failed_is_not_written_down(): void
    {
        $domain = $this->domain();
        foreach ([
            fn () => $this->domains->setNameservers($domain, ['ns1.new.test', 'ns2.new.test'], $this->client),
            fn () => $this->domains->setLock($domain, false, $this->client),
            fn () => $this->domains->authCode($domain, $this->client),
        ] as $change) {
            $this->registrar->failBefore = $this->refusal();
            $this->assertRefused(RegistrarException::class, $change);
        }
        $this->assertSame([self::NAMESERVERS, true], [$domain->refresh()->nameservers, $domain->is_locked]);
        $this->assertEvents($domain, []);
        $this->assertTold([]);

        $domain->update(['status' => DomainStatus::Expired]);
        $this->assertRefused(BillingException::class, fn () => $this->domains->authCode($domain, $this->client), 'expired');
        $this->assertCalls(['nameservers', 'lock', 'code']);
    }

    /** Also when something else than the registrar breaks, with the code in its message. */
    public function test_the_code_of_a_transfer_is_never_written_down_and_removed_after_use(): void
    {
        $this->useRealQueue();
        $registrar = new class extends FakeRegistrar
        {
            public bool $isBroken = true;

            public function transfer(string $name, string $authCode, array $nameservers, $owner): void
            {
                $this->isBroken ? throw new RuntimeException("Cannot send {$authCode}") : parent::transfer($name, $authCode, $nameservers, $owner);
            }
        };
        $this->app->instance(FakeRegistrar::class, $registrar);
        $item = $this->pay($this->order(code: self::CODE));
        $this->assertStringNotContainsString(self::CODE, (string) json_encode(DB::table('jobs')->get()));
        foreach ([60, 300, 900, 1800, 0] as $wait) {
            $this->work();
            $this->travel($wait)->seconds();
        }
        $this->assertSame(['Something went wrong; see the log.', self::CODE], [$item->refresh()->error, $item->auth_code]);
        $this->assertStringNotContainsString(self::CODE, $this->everythingWrittenDown());
        $this->assertArrayNotHasKey('auth_code', $item->toArray());
        $this->assertArrayNotHasKey('contact', $item->toArray());

        $registrar->isBroken = false;
        $this->runJob($item);
        $this->assertNull(DB::table('domain_orders')->value('auth_code'));
        $this->assertStringNotContainsString(self::CODE, $this->everythingWrittenDown());
        $this->assertTold(['transfer_started']);
    }

    public function test_the_code_is_removed_when_the_staff_did_the_transfer(): void
    {
        $item = $this->pay($this->order(code: self::CODE));
        $this->domains->markDone($item, $this->admin, CarbonImmutable::parse('2029-01-01'));
        $this->assertNull(DB::table('domain_orders')->value('auth_code'));
        $this->assertSame(DomainStatus::Active, Domain::query()->sole()->status);
        $this->assertTold(['active']);
    }

    public function test_problems_go_to_the_alert_address(): void
    {
        Setting::write(['alert_email' => 'alerts@example.test']);
        $item = $this->pay($this->order(years: 2));
        (new FulfilDomainOrder($item))->failed($this->refusal());

        Notification::assertSentOnDemand(DomainNeedsAttention::class, function (DomainNeedsAttention $mail, array $channels, object $to): bool {
            $text = (string) $mail->toMail($to)->render();

            return $to->routes['mail'] === 'alerts@example.test' && str_contains($text, '2 years') && str_contains($text, 'Not enough money in the account.');
        });
        Notification::assertNothingSentTo($this->admin);
        $this->assertTold([]);
    }

    /** Every mail, and all tables in which the staff or customers can look. */
    private function everythingWrittenDown(): string
    {
        $text = '';
        foreach ([$this->client, $this->admin] as $user) {
            foreach ([DomainChanged::class, DomainNeedsAttention::class, InvoiceCreated::class, PaymentReceived::class] as $class) {
                foreach (Notification::sent($user, $class) as $mail) {
                    $message = $mail->toMail($user);
                    $text .= $message->subject.$message->render();
                }
            }
        }
        $this->assertNotSame('', $text);
        foreach (['domains', 'domain_orders', 'domain_events', 'invoices', 'invoice_items', 'orders'] as $table) {
            $text .= DB::table($table)->get()->toJson();
        }

        return $text;
    }
}
