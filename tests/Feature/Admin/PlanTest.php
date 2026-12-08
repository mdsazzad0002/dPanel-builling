<?php

namespace Tests\Feature\Admin;

use App\Enums\PlanCategory;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\Services\Provisioning\PackageSync;
use App\Support\Branding;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.require_staff_2fa' => false]);
        Http::preventStrayRequests();
        $this->admin = User::factory()->admin()->create();
    }

    /** @param array<string, mixed> $changes */
    private function server(array $changes = [], string $slug = 'starter'): Server
    {
        $server = Server::factory()->create();
        $server->packages()->create($changes + [
            'slug' => $slug, 'name' => 'Starter', 'storage_mb' => 5120, 'websites' => 1, 'databases' => 2, 'mailboxes' => 5, 'bandwidth_gb' => 100,
        ]);

        return $server;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(Server $server, array $changes = []): array
    {
        return $changes + [
            'name' => 'Basic', 'package_slug' => 'starter', 'features' => "Free SSL\n\n  Daily backup ", 'is_public' => '1',
            'server_ids' => [$server->id],
            'prices' => [
                'BDT' => ['monthly' => ['amount' => '250.5', 'setup_fee' => ''], 'annually' => ['amount' => '2500', 'setup_fee' => '100']],
            ],
        ];
    }

    public function test_amounts_are_exact(): void
    {
        foreach (['0' => 0, '0.5' => 50, '0.05' => 5, '19.99' => 1999, '1250.50' => 125050, '999999999.99' => 99999999999] as $text => $minor) {
            $this->assertSame($minor, Money::toMinor((string) $text));
        }
        $this->assertSame('19.09', Money::toDecimal(1909));
        $this->assertSame('0.05', Money::toDecimal(5));
    }

    public function test_an_admin_adds_a_plan_with_its_prices(): void
    {
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($this->server()))->assertSessionHasNoErrors();

        $plan = Plan::query()->sole();
        $this->assertSame(['Free SSL', 'Daily backup'], $plan->features);
        $this->assertSame(
            ['BDT annually 250000 10000', 'BDT monthly 25050 0'],
            $plan->prices->map(fn (PlanPrice $price) => "{$price->currency->value} {$price->cycle->value} {$price->amount} {$price->setup_fee}")->sort()->values()->all(),
        );
    }

    public function test_a_plan_gets_a_category_and_can_be_featured(): void
    {
        $server = $this->server();
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($server))->assertSessionHasNoErrors();
        $plan = Plan::query()->sole();
        $this->assertSame(PlanCategory::Shared, $plan->category);
        $this->assertFalse($plan->is_featured);

        $this->actingAs($this->admin)->put(route('admin.plans.update', $plan), $this->input($server, ['category' => 'vps', 'is_featured' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(PlanCategory::Vps, $plan->refresh()->category);
        $this->assertTrue($plan->is_featured);

        $this->actingAs($this->admin)->put(route('admin.plans.update', $plan), $this->input($server, ['category' => 'gaming']))->assertSessionHasErrors('category');
    }

    public function test_support_contact_is_saved_and_shared(): void
    {
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme']);

        $save(['support_email' => 'help@example.com', 'support_phone' => '+880 1700-000000'])->assertSessionHasNoErrors();
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('support.email', 'help@example.com')->where('support.phone', '+880 1700-000000'));

        $save(['support_email' => 'nope', 'support_phone' => '<script>'])->assertSessionHasErrors(['support_email', 'support_phone']);
    }

    public function test_clearing_a_price_stops_selling_that_cycle(): void
    {
        $server = $this->server();
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($server));
        $plan = Plan::query()->sole();

        $this->put(route('admin.plans.update', $plan), $this->input($server, ['prices' => ['BDT' => ['monthly' => ['amount' => '3']]]]))->assertSessionHasNoErrors();

        $this->assertSame([300], $plan->prices()->pluck('amount')->all());
    }

    public function test_wrong_prices_and_servers_are_refused(): void
    {
        $server = $this->server();
        $without = $this->server(slug: 'other');
        $price = fn (string $amount, string $fee = '') => ['prices' => ['BDT' => ['monthly' => ['amount' => $amount, 'setup_fee' => $fee]]]];
        $cases = [
            ['prices.BDT.monthly.amount', $price('0')],
            ['prices.BDT.monthly.amount', $price('-5')],
            ['prices.BDT.monthly.amount', $price('1.999')],
            ['prices.BDT.monthly.amount', $price('', '50')],
            ['prices', ['prices' => ['EUR' => ['monthly' => ['amount' => '5']]]]],
            ['server_ids', ['server_ids' => [$server->id, $without->id]]],
            ['package_slug', ['package_slug' => 'missing']],
            ['is_public', ['server_ids' => []]],
            ['is_public', ['prices' => []]],
        ];

        foreach ($cases as [$field, $changes]) {
            $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($server, $changes))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_the_package_sync_follows_the_server(): void
    {
        $package = fn (string $slug, int $storage) => ['id' => 'x', 'slug' => $slug, 'name' => ucfirst($slug), 'max_storage_mb' => $storage, 'max_mailboxes' => 1, 'max_websites' => 1, 'max_databases' => 1, 'max_bandwidth_gb' => 0];
        $server = $this->server(slug: 'removed');
        $server->packages()->create(['slug' => 'starter', 'name' => 'Old', 'storage_mb' => 1, 'websites' => 1, 'databases' => 1, 'mailboxes' => 1, 'bandwidth_gb' => 1]);
        Http::fake(['*/api/whmcs/v1/plans' => Http::sequence()
            ->push(['ok' => true, 'plans' => [$package('starter', 2048), $package('pro', 9000)]])
            ->push(['ok' => true, 'plans' => [['slug' => 'broken']]])]);

        $this->assertSame(2, app(PackageSync::class)->sync($server));
        $this->assertSame(['pro' => 9000, 'starter' => 2048], $server->packages()->pluck('storage_mb', 'slug')->sortKeys()->all());

        // An answer that makes no sense changes nothing.
        $this->actingAs($this->admin)->post(route('admin.servers.packages.sync', $server))->assertRedirect();
        $this->assertSame(2, $server->packages()->count());
    }

    public function test_branding_is_saved_and_the_old_logo_is_removed(): void
    {
        Storage::fake('public');
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme', 'primary_color' => '#0055ff']);

        $save(['logo' => UploadedFile::fake()->image('logo.png', 200, 80)])->assertSessionHasNoErrors();
        $first = (string) Setting::read('logo_path');
        Storage::disk('public')->assertExists($first);
        $this->get(route('home'))->assertSee('--primary: #0055ff', false)->assertInertia(fn ($page) => $page->where('brand.logo', '/storage/'.$first));

        $save([])->assertSessionHasNoErrors();
        $this->assertSame($first, Setting::read('logo_path'));

        $save(['remove_logo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(Setting::read('logo_path'));
        Storage::disk('public')->assertMissing($first);
    }

    public function test_unsafe_branding_is_refused(): void
    {
        Storage::fake('public');
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme']);

        $save(['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])->assertSessionHasErrors('logo');
        $save(['logo' => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')])->assertSessionHasErrors('logo');
        $save(['primary_color' => 'red;}</style><script>'])->assertSessionHasErrors('primary_color');
    }

    public function test_text_on_the_brand_colour_is_readable(): void
    {
        $this->assertSame('#ffffff', Branding::textOn('#1e3a8a'));
        $this->assertSame('#000000', Branding::textOn('#facc15'));
    }

    private const LIMITS = [
        'storage_mb' => '10240', 'websites' => '3', 'databases' => '3', 'mailboxes' => '10', 'bandwidth_gb' => '0',
        'cpu_percent' => '100', 'memory_mb' => '1024', 'processes' => '0', 'emails_per_hour' => '50', 'emails_per_day' => '0', 'enforce_storage' => '1',
    ];

    public function test_limits_that_are_set_here_go_to_the_servers(): void
    {
        Http::fake(['*/plans/save' => Http::response(['ok' => true])]);
        $server = Server::factory()->create();
        $input = $this->input($server, ['package_slug' => null, 'limits' => self::LIMITS]);
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $input)->assertSessionHasNoErrors();

        $plan = Plan::query()->sole();
        $slug = $plan->package_slug;
        $this->assertMatchesRegularExpression('/^billing_[a-z0-9]+$/', $slug);
        $this->assertSame(10240, $plan->load('servers.packages')->limits()['storage_mb'] ?? null);
        Http::assertSent(fn (Request $request) => $request->data() == [
            'slug' => $slug, 'name' => 'Basic', 'max_storage_mb' => 10240, 'max_websites' => 3, 'max_databases' => 3, 'max_mailboxes' => 10, 'max_bandwidth_gb' => 0,
            'max_cpu_percent' => 100, 'max_memory_mb' => 1024, 'max_processes' => 0, 'max_emails_per_hour' => 50, 'max_emails_per_day' => 0,
            'enforcement_mode' => 'enforce', 'over_bandwidth_action' => 'notify',
        ]);
        $this->get(route('admin.plans.edit', $plan))->assertInertia(fn ($page) => $page->where('plan.package_slug', '')->where('plan.limits.websites', 3)->where('servers.0.packages', []));

        // Also to a server that no longer sells it: customers are still there.
        $this->put(route('admin.plans.update', $plan), ['server_ids' => [], 'is_public' => '0', 'limits' => ['storage_mb' => '20480'] + self::LIMITS] + $input)->assertSessionHasNoErrors();
        $this->assertSame($slug, $plan->refresh()->package_slug);
        $this->assertSame([20480], $server->packages()->pluck('storage_mb')->all());

        // Another plan cannot sell the package of this one.
        $this->post(route('admin.plans.store'), $this->input($server, ['package_slug' => $slug]))->assertSessionHasErrors('package_slug');
        $this->post(route('admin.plans.store'), ['limits' => ['mailboxes' => '0'] + self::LIMITS] + $input)->assertSessionHasErrors('limits.mailboxes');
        $this->post(route('admin.plans.store'), $this->input($server, ['package_slug' => null]))->assertSessionHasErrors('limits');
        $this->post(route('admin.plans.store'), ['server_ids' => [Server::factory()->create(['type' => 'proxmox'])->id]] + $input)->assertSessionHasErrors('server_ids');
    }

    public function test_the_account_and_its_permissions_go_along(): void
    {
        Http::fake(['*/plans/save' => Http::response(['ok' => true])]);
        $input = $this->input(Server::factory()->create(), ['package_slug' => null, 'limits' => self::LIMITS]);
        $this->actingAs($this->admin);
        $this->post(route('admin.plans.store'), ['access' => ['role' => 'admin']] + $input)->assertSessionHasErrors('access.role');
        $this->post(route('admin.plans.store'), ['access' => ['role' => 'general', 'permissions' => ['manage_users']]] + $input)->assertSessionHasErrors('access.permissions.0');

        $access = ['role' => 'reseller', 'permissions' => ['manage_dns', 'manage_users']];
        $this->post(route('admin.plans.store'), ['access' => $access] + $input)->assertSessionHasNoErrors();
        $this->assertSame($access, Plan::query()->sole()->access);
        Http::assertSent(fn (Request $request) => $request['role'] === 'reseller' && $request['permissions'] === ['manage_dns', 'manage_users']);
    }

    public function test_the_sync_sends_limits_that_a_server_did_not_take(): void
    {
        Http::fake(['*/plans/save' => Http::sequence()->push(['message' => 'Not Found'], 404)->push(['ok' => true]), '*/v1/plans' => fn () => Http::response(['ok' => true, 'plans' => [[
            'slug' => Plan::query()->value('package_slug'), 'name' => 'Basic', 'max_storage_mb' => 10240, 'max_mailboxes' => 10, 'max_websites' => 3, 'max_databases' => 3, 'max_bandwidth_gb' => 0,
        ]]])]);
        $server = Server::factory()->create();
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($server, ['package_slug' => null, 'limits' => self::LIMITS]))->assertSessionHasNoErrors();
        $plan = Plan::query()->sole();
        $this->assertFalse($plan->load('servers.packages')->canBeMade());

        app(PackageSync::class)->sync($server);
        $this->assertTrue($plan->load('servers.packages')->canBeMade());
        Http::assertSentCount(3);
    }
}
