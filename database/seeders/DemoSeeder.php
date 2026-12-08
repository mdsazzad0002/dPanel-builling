<?php

namespace Database\Seeders;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ServerStatus;
use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Models\ClientProfile;
use App\Models\Coupon;
use App\Models\CurrencyRate;
use App\Models\Domain;
use App\Models\GatewaySetting;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Models\RegistrarSetting;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\User;
use App\Services\Billing\Quote;
use App\Support\Currencies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * A shop that has been open for half a year, to look at and to show.
 *
 * It only adds rows, and keeps settings that exist. Run again, it only adds
 * the demo plans that are missing. Nothing is sent and no
 * server or registrar is asked: all addresses end in .test, which never exists.
 * Everybody's password is `password`, so it refuses to run in production.
 */
class DemoSeeder extends Seeder
{
    public const ADMIN = 'admin@demo.test';

    public const CLIENT = 'client@demo.test';

    /** Storage in GB, websites, databases, mailboxes and bandwidth in GB (0 is unlimited), by plan. */
    private const PACKAGES = [
        'Starter' => [5, 1, 1, 5, 100],
        'Plus' => [10, 2, 3, 10, 250],
        'Pro' => [20, 4, 8, 20, 500],
        'Business' => [25, 5, 10, 25, 0],
        'Business Plus' => [50, 10, 20, 50, 0],
        'Business Max' => [80, 20, 40, 80, 0],
        'Agency' => [100, 30, 60, 100, 0],
        'Agency Plus' => [200, 60, 120, 200, 0],
        'Agency Max' => [400, 120, 240, 400, 0],
    ];

    private const NAMESERVERS = ['ns1.demo.test', 'ns2.demo.test'];

    /** @var array<string, Plan> by name */
    private array $plans = [];

    /** @var array<string, Server> by name */
    private array $servers = [];

    /** @var array<string, Tld> by name */
    private array $tlds = [];

    private User $admin;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error('Demo data has known passwords, so it is only for APP_ENV=local.');

            return;
        }
        if (! in_array(Currencies::main(), [Currency::BDT, Currency::USD], true)) {
            $this->command?->error('The demo prices are in BDT and USD, so one of them must be the main currency.');

            return;
        }
        if (User::query()->where('email', self::ADMIN)->exists()) {
            $this->servers = Server::query()->whereIn('url', array_map($this->serverUrl(...), ['Dhaka 1', 'Singapore 1']))->get()->keyBy('name')->all();
            if ($this->servers !== []) {
                DB::transaction($this->plans(...));
            }
            $this->command?->warn('The demo data is already there. Only missing demo plans were added.');

            return;
        }

        try {
            DB::transaction(function (): void {
                $this->shop();
                $this->servers();
                $this->plans();
                $this->domainPrices();
                $this->customers();
            });
        } finally {
            Date::setTestNow();
        }
        $this->command?->info('Log in as '.self::ADMIN.' or '.self::CLIENT.', password: password');
    }

    private function shop(): void
    {
        $this->admin = $this->user('Demo Admin', self::ADMIN, 200, UserRole::Admin);

        $settings = [
            'company_name' => 'Demo Host', 'tagline' => 'Fast hosting and domains for your business',
            'company_address' => "12 Demo Avenue\nDhaka 1205, Bangladesh", 'tax_name' => 'VAT', 'tax_rate' => '5',
            'nameservers' => implode("\n", self::NAMESERVERS),
        ];
        Setting::write(array_filter($settings, fn (string $key) => Setting::read($key) === null, ARRAY_FILTER_USE_KEY));

        $isTaka = Currencies::main() === Currency::BDT;
        CurrencyRate::query()->firstOrCreate(['code' => $isTaka ? 'USD' : 'BDT'], ['rate' => $isTaka ? '120' : '0.008333333333']);
        Currencies::forget();

        GatewaySetting::query()->firstOrCreate(['key' => 'manual'], [
            'is_enabled' => true, 'currencies' => ['BDT', 'USD'],
            'config' => ['instructions' => "This is a demo: do not send money.\nBank: Demo Bank, account 000-000-000\nWrite the invoice number as the reference."],
        ]);
        Coupon::query()->firstOrCreate(['code' => 'DEMO10'], ['percent' => 10, 'is_active' => true, 'once_per_client' => true]);
    }

    private function servers(): void
    {
        foreach (['Dhaka 1' => [ServerStatus::Up, 41, 58], 'Singapore 1' => [ServerStatus::Degraded, 67, 93]] as $name => [$status, $memory, $disk]) {
            $server = Server::query()->create([
                'name' => $name, 'url' => $this->serverUrl($name), 'client_id' => 'demo', 'secret' => Str::random(64), 'max_accounts' => 200,
            ]);
            $server->forceFill(['status' => $status, 'status_changed_at' => now()->subDays(9), 'last_checked_at' => now(), 'packages_synced_at' => now()])->save();
            for ($hours = 12; $hours >= 0; $hours--) {
                $server->checks()->make([
                    'status' => $status, 'response_ms' => 80 + ($hours * 37) % 60,
                    'metrics' => [
                        'version' => 'demo', 'cpu_load_percent' => 18 + ($hours * 13) % 30,
                        'memory' => ['used_mb' => (int) (163.84 * $memory), 'total_mb' => 16384], 'disk' => ['used_gb' => $disk * 5, 'total_gb' => 500],
                        'services' => ['nginx' => 'up', 'mysql' => 'up', 'postfix' => 'up'],
                    ],
                    'problems' => $status === ServerStatus::Degraded ? ["Disk is {$disk}% full."] : [],
                ])->forceFill(['created_at' => now()->subHours($hours)])->save();
            }
            $this->servers[$name] = $server;
        }
    }

    private function serverUrl(string $name): string
    {
        return 'https://'.Str::slug($name).'.demo.test';
    }

    /** Three for each of the main categories. Plans that exist stay as they are. */
    private function plans(): void
    {
        $ssl = 'Free SSL certificates';
        $backups = 'Daily backups';
        $support = 'Priority support';
        $plans = [
            // description, features, a month in BDT and in USD, category, featured
            'Starter' => ['For your first website', [$ssl], 25000, 299, 'shared', false],
            'Plus' => ['For a blog and a small shop', [$ssl, 'Weekly backups'], 40000, 449, 'shared', true],
            'Pro' => ['For a few busy websites', [$ssl, $backups], 55000, 599, 'shared', false],
            'Business' => ['For shops and growing companies', [$ssl, $backups], 60000, 699, 'business', true],
            'Business Plus' => ['For companies with several websites', [$ssl, $backups, $support], 90000, 999, 'business', false],
            'Business Max' => ['For large shops with many visitors', [$ssl, $backups, $support], 130000, 1499, 'business', false],
            'Agency' => ['For people who host many customers', [$ssl, $backups, $support], 150000, 1799, 'reseller', false],
            'Agency Plus' => ['For agencies that keep growing', [$ssl, $backups, $support], 250000, 2899, 'reseller', true],
            'Agency Max' => ['For a hosting company of your own', [$ssl, $backups, $support], 400000, 4599, 'reseller', false],
        ];
        foreach (array_keys($plans) as $index => $name) {
            [$description, $features, $bdt, $usd, $category, $featured] = $plans[$name];
            $slug = 'demo-'.Str::slug($name);
            $plan = Plan::query()->firstOrCreate(['package_slug' => $slug], [
                'name' => $name, 'description' => $description, 'features' => $features, 'category' => $category,
                'is_featured' => $featured, 'is_public' => true, 'sort_order' => $index + 1,
            ]);
            if ($plan->wasRecentlyCreated) {
                $this->sell($plan, self::PACKAGES[$name], ['BDT' => $bdt, 'USD' => $usd]);
            }
            $this->plans[$name] = $plan->load('prices');
        }
    }

    /**
     * @param  array{int, int, int, int, int}  $package
     * @param  array<string, int>  $amounts  a month, by currency
     */
    private function sell(Plan $plan, array $package, array $amounts): void
    {
        [$storage, $websites, $databases, $mailboxes, $bandwidth] = $package;
        foreach ($this->servers as $server) {
            $server->packages()->firstOrCreate(['slug' => $plan->package_slug], [
                'name' => $plan->name, 'storage_mb' => $storage * 1024, 'websites' => $websites,
                'databases' => $databases, 'mailboxes' => $mailboxes, 'bandwidth_gb' => $bandwidth,
            ]);
        }
        $currency = Currencies::main()->value;
        // Two months for free when somebody pays for a year.
        foreach (['monthly' => 1, 'quarterly' => 3, 'annually' => 10] as $cycle => $times) {
            $plan->prices()->create(['currency' => $currency, 'cycle' => $cycle, 'amount' => $amounts[$currency] * $times]);
        }
        $plan->servers()->attach(array_column($this->servers, 'id'));
    }

    private function domainPrices(): void
    {
        RegistrarSetting::query()->firstOrCreate(['key' => 'manual'], ['is_enabled' => true]);
        $prices = [
            // register, renew and transfer for a year, in BDT and in USD
            'com' => [[150000, 170000, 150000], [1299, 1499, 1299]],
            'net' => [[170000, 190000, 170000], [1499, 1699, 1499]],
            'org' => [[160000, 180000, 160000], [1399, 1599, 1399]],
            'xyz' => [[40000, 160000, 150000], [299, 1399, 1299]],
            'com.bd' => [[120000, 120000, null], [999, 999, null]],
        ];
        foreach ($prices as $name => $amounts) {
            $tld = Tld::query()->firstOrCreate(['name' => $name], ['registrar' => 'manual', 'max_years' => $name === 'com.bd' ? 2 : 10, 'sort_order' => count($this->tlds) + 1]);
            [$register, $renew, $transfer] = $amounts[Currencies::main() === Currency::BDT ? 0 : 1];
            $tld->prices()->firstOrCreate(['currency' => Currencies::main()], ['register' => $register, 'renew' => $renew, 'transfer' => $transfer]);
            $this->tlds[$name] = $tld->load('prices');
        }
    }

    private function customers(): void
    {
        $client = $this->user('Demo Customer', self::CLIENT, 170);
        $business = $this->hosting($client, 'Business', 'Dhaka 1', BillingCycle::Annually, Currency::BDT, 160);
        $this->event($business, 'activated', 160);
        $this->hosting($client, 'Starter', 'Singapore 1', BillingCycle::Monthly, Currency::BDT, 25);
        $this->domain($client, 'demo-shop.com', 160);
        $this->domain($client, 'demo-cafe.com.bd', 345);
        $this->unpaidDomain($client, 'demo-blog.xyz', 1);
        $this->invoice($client, $this->order($client, Currency::BDT, 25000, 12), 'Agency advice, 1 hour', 25000, 12);

        $rahim = $this->user('Rahim Demo', 'rahim@demo.test', 120);
        $this->hosting($rahim, 'Starter', 'Dhaka 1', BillingCycle::Monthly, Currency::BDT, 20);
        $this->domain($rahim, 'rahim-demo.net', 118);
        $this->unpaidHosting($rahim, 'Agency', 2, claimed: 'DEMO-TRX-1001');

        $sara = $this->user('Sara Demo', 'sara@demo.test', 95, country: 'GB');
        $suspended = $this->hosting($sara, 'Business', 'Singapore 1', BillingCycle::Monthly, Currency::USD, 45);
        $suspended->update(['status' => ServiceStatus::Suspended, 'suspend_reason' => 'The invoice was not paid.']);
        $this->event($suspended, 'suspended', 8, 'The invoice was not paid.');

        $karim = $this->user('Karim Demo', 'karim@demo.test', 60);
        $failed = $this->hosting($karim, 'Starter', 'Dhaka 1', BillingCycle::Quarterly, Currency::BDT, 1, 'This email is already used on the server.');
        $this->event($failed, 'failed', 1, 'This email is already used on the server.');
        $this->waitingDomain($karim, 'karim-demo.org', 1);

        $emma = $this->user('Emma Demo', 'emma@demo.test', 180, country: 'US');
        $closed = $this->hosting($emma, 'Starter', 'Singapore 1', BillingCycle::Monthly, Currency::USD, 170);
        $closed->update(['status' => ServiceStatus::Terminated]);
        $this->event($closed, 'terminated', 60);

        $this->unpaidHosting($this->user('New Demo', 'new@demo.test', 3), 'Starter', 3);
    }

    private function user(string $name, string $email, int $daysAgo, UserRole $role = UserRole::Client, string $country = 'BD'): User
    {
        return $this->daysAgo($daysAgo, function () use ($name, $email, $role, $country): User {
            $user = new User;
            $user->forceFill(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => $role, 'email_verified_at' => now()])->save();
            $user->profile()->create(match ($country) {
                'GB' => ['phone' => '+44 20 7946 0000', 'address' => '1 Demo Street', 'city' => 'London', 'postcode' => 'N1 1AA', 'country' => 'GB'],
                'US' => ['phone' => '+1 202 555 0100', 'address' => '1 Demo Street', 'city' => 'Springfield', 'state' => 'Illinois', 'postcode' => '62701', 'country' => 'US'],
                default => ['phone' => '+880 1700 000000', 'address' => '1 Demo Road', 'city' => 'Dhaka', 'postcode' => '1205', 'country' => 'BD'],
            });

            return $user;
        });
    }

    /** @param string|null $problem paid, but the account could not be made */
    private function hosting(User $user, string $plan, string $server, BillingCycle $cycle, Currency $currency, int $daysAgo, ?string $problem = null): Service
    {
        return $this->daysAgo($daysAgo, function () use ($user, $plan, $server, $cycle, $currency, $daysAgo, $problem): Service {
            $price = $this->plans[$plan]->priceIn($currency, $cycle) ?? throw new LogicException("{$plan} has no price.");
            $due = now()->toImmutable()->addMonthsNoOverflow($cycle->months());
            while ($due->lessThan(now()->addDays($daysAgo)->subDays(20))) {
                $due = $due->addMonthsNoOverflow($cycle->months());
            }
            $service = $user->services()->create([
                'plan_id' => $this->plans[$plan]->id, 'server_id' => $this->servers[$server]->id, 'external_id' => 'demo-'.Str::lower((string) Str::ulid()),
                'plan_name' => $plan, 'package_slug' => $this->plans[$plan]->package_slug, 'cycle' => $cycle, 'currency' => $currency, 'amount' => $price->amount,
                'status' => $problem === null ? ServiceStatus::Active : ServiceStatus::Failed,
                'activated_at' => $problem === null ? now() : null, 'next_due_at' => $problem === null ? $due : null,
            ]);
            $order = $this->order($user, $currency, $price->amount, $daysAgo, OrderStatus::Paid);
            $order->items()->create([
                'service_id' => $service->id, 'plan_id' => $service->plan_id, 'server_id' => $service->server_id, 'plan_name' => $plan,
                'package_slug' => $service->package_slug, 'cycle' => $cycle, 'amount' => $price->amount,
                'fulfilled_at' => $problem === null ? now() : null, 'error' => $problem,
            ]);
            $this->invoice($user, $order, "{$plan}, {$cycle->months()} ".($cycle->months() === 1 ? 'month' : 'months'), $price->amount, $daysAgo);

            return $service;
        });
    }

    /** @param string|null $claimed the customer says they have paid with this transaction */
    private function unpaidHosting(User $user, string $plan, int $daysAgo, ?string $claimed = null): void
    {
        $this->daysAgo($daysAgo, function () use ($user, $plan, $daysAgo, $claimed): void {
            $price = $this->plans[$plan]->priceIn(Currency::BDT, BillingCycle::Monthly) ?? throw new LogicException("{$plan} has no price.");
            $order = $this->order($user, Currency::BDT, $price->amount, $daysAgo);
            $order->items()->create([
                'plan_id' => $this->plans[$plan]->id, 'server_id' => $this->servers['Dhaka 1']->id, 'plan_name' => $plan,
                'package_slug' => $this->plans[$plan]->package_slug, 'cycle' => BillingCycle::Monthly, 'amount' => $price->amount,
            ]);
            $invoice = $this->invoice($user, $order, "{$plan}, 1 month", $price->amount, $daysAgo);
            if ($claimed !== null) {
                $invoice->payments()->create([
                    'gateway' => 'manual', 'reference' => (string) Str::ulid(), 'customer_reference' => $claimed,
                    'status' => PaymentStatus::Review, 'currency' => $invoice->currency, 'amount' => $invoice->total,
                ]);
            }
        });
    }

    private function domain(User $user, string $name, int $daysAgo): void
    {
        $this->daysAgo($daysAgo, function () use ($user, $name, $daysAgo): void {
            $domain = $this->newDomain($user, $name, [
                'status' => DomainStatus::Active, 'claim' => $name, 'nameservers' => self::NAMESERVERS,
                'registered_at' => now(), 'expires_at' => now()->addYear(), 'synced_at' => now(),
            ]);
            $domain->events()->create(['action' => 'registered', 'user_id' => $this->admin->id, 'note' => 'By hand']);
            $this->domainOrder($user, $name, $daysAgo, $domain, ['fulfilled_at' => now()]);
        });
    }

    /** Paid, and the staff still have to register it. */
    private function waitingDomain(User $user, string $name, int $daysAgo): void
    {
        $this->daysAgo($daysAgo, function () use ($user, $name, $daysAgo): void {
            $problem = 'Do this by hand at the registrar, then mark it as done.';
            $domain = $this->newDomain($user, $name, ['status' => DomainStatus::Pending, 'claim' => $name]);
            $domain->events()->create(['action' => 'waiting', 'note' => $problem]);
            $this->domainOrder($user, $name, $daysAgo, $domain, ['error' => $problem]);
        });
    }

    private function unpaidDomain(User $user, string $name, int $daysAgo): void
    {
        $this->daysAgo($daysAgo, fn () => $this->domainOrder($user, $name, $daysAgo, null, []));
    }

    /** @param array<string, mixed> $values */
    private function newDomain(User $user, string $name, array $values): Domain
    {
        return $user->domains()->create($values + ['name' => $name, 'tld_id' => $this->tldOf($name)->id, 'registrar' => 'manual', 'currency' => Currency::BDT]);
    }

    /** @param array<string, mixed> $values */
    private function domainOrder(User $user, string $name, int $daysAgo, ?Domain $domain, array $values): void
    {
        $tld = $this->tldOf($name);
        $amount = $tld->priceIn(Currency::BDT)->register ?? 0;
        $order = $this->order($user, Currency::BDT, $amount, $daysAgo, $domain === null ? OrderStatus::Pending : OrderStatus::Paid);
        $order->domainOrders()->create($values + [
            'domain_id' => $domain?->id, 'tld_id' => $tld->id, 'action' => DomainAction::Register, 'name' => $name, 'registrar' => 'manual', 'years' => 1, 'amount' => $amount,
            'nameservers' => self::NAMESERVERS, 'contact' => ['name' => $user->name, 'email' => $user->email, ...$this->details($user)],
        ]);
        $this->invoice($user, $order, "Registration of {$name}, 1 year", $amount, $daysAgo);
    }

    private function tldOf(string $name): Tld
    {
        return $this->tlds[explode('.', $name, 2)[1]];
    }

    private function order(User $user, Currency $currency, int $amount, int $daysAgo, OrderStatus $status = OrderStatus::Pending): Order
    {
        return $this->daysAgo($daysAgo, fn () => $user->orders()->create(['status' => $status, 'currency' => $currency, 'total' => Quote::of($amount, $currency, $user->profile?->country)->total]));
    }

    /** With its payment when the order is paid. */
    private function invoice(User $user, Order $order, string $description, int $amount, int $daysAgo): Invoice
    {
        return $this->daysAgo($daysAgo, function () use ($user, $order, $description, $amount): Invoice {
            $isPaid = $order->status === OrderStatus::Paid;
            $quote = Quote::of($amount, $order->currency, $user->profile?->country);
            $invoice = $user->invoices()->create([
                'order_id' => $order->id, 'status' => $isPaid ? InvoiceStatus::Paid : InvoiceStatus::Unpaid, 'currency' => $order->currency,
                'subtotal' => $quote->subtotal, 'tax_name' => $quote->taxName, 'tax_rate' => $quote->taxRate, 'tax' => $quote->tax, 'total' => $quote->total,
                'seller' => ['name' => Setting::read('company_name'), 'address' => Setting::read('company_address'), 'tax_number' => Setting::read('company_tax_number')],
                'client' => ['name' => $user->name, 'email' => $user->email, ...$this->details($user)],
                'due_at' => now()->addDays(7), 'paid_at' => $isPaid ? now() : null,
            ]);
            $invoice->update(['number' => Setting::read('invoice_prefix', 'INV-').str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)]);
            $invoice->items()->create(['description' => $description, 'amount' => $amount]);
            if ($isPaid) {
                $invoice->payments()->create([
                    'gateway' => 'manual', 'reference' => (string) Str::ulid(), 'transaction_id' => 'DEMO-'.$invoice->id, 'status' => PaymentStatus::Completed,
                    'currency' => $invoice->currency, 'amount' => $invoice->total, 'paid_at' => now(), 'decided_by' => $this->admin->id, 'decided_at' => now(),
                ]);
            }

            return $invoice;
        });
    }

    /** @return array<string, string|null> */
    private function details(User $user): array
    {
        return $user->profile?->only(ClientProfile::FIELDS) ?? [];
    }

    private function event(Service $service, string $action, int $daysAgo, ?string $note = null): void
    {
        $this->daysAgo($daysAgo, fn () => $service->events()->create(['action' => $action, 'note' => $note]));
    }

    /**
     * Everything made in it is that old.
     *
     * @template T
     *
     * @param  callable(): T  $make
     * @return T
     */
    private function daysAgo(int $days, callable $make): mixed
    {
        $outer = CarbonImmutable::getTestNow();
        Date::setTestNow();
        Date::setTestNow(now()->subDays($days));
        try {
            return $make();
        } finally {
            Date::setTestNow($outer);
        }
    }
}
