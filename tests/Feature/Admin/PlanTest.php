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
                'USD' => ['monthly' => ['amount' => '2.29', 'setup_fee' => ''], 'annually' => ['amount' => '', 'setup_fee' => '']],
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

    public function test_an_admin_adds_a_plan_priced_in_both_currencies(): void
    {
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($this->server()))->assertSessionHasNoErrors();

        $plan = Plan::query()->sole();
        $this->assertSame(['Free SSL', 'Daily backup'], $plan->features);
        $this->assertSame(
            ['BDT annually 250000 10000', 'BDT monthly 25050 0', 'USD monthly 229 0'],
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
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme', 'default_currency' => 'USD']);

        $save(['support_email' => 'help@example.com', 'support_phone' => '+880 1700-000000'])->assertSessionHasNoErrors();
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('support.email', 'help@example.com')->where('support.phone', '+880 1700-000000'));

        $save(['support_email' => 'nope', 'support_phone' => '<script>'])->assertSessionHasErrors(['support_email', 'support_phone']);
    }

    public function test_clearing_a_price_stops_selling_that_cycle(): void
    {
        $server = $this->server();
        $this->actingAs($this->admin)->post(route('admin.plans.store'), $this->input($server));
        $plan = Plan::query()->sole();

        $this->put(route('admin.plans.update', $plan), $this->input($server, ['prices' => ['USD' => ['monthly' => ['amount' => '3']]]]))->assertSessionHasNoErrors();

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
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme', 'default_currency' => 'USD', 'primary_color' => '#0055ff']);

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
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme', 'default_currency' => 'USD']);

        $save(['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])->assertSessionHasErrors('logo');
        $save(['logo' => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')])->assertSessionHasErrors('logo');
        $save(['primary_color' => 'red;}</style><script>'])->assertSessionHasErrors('primary_color');
        $save(['default_currency' => 'EUR'])->assertSessionHasErrors('default_currency');
    }

    public function test_text_on_the_brand_colour_is_readable(): void
    {
        $this->assertSame('#ffffff', Branding::textOn('#1e3a8a'));
        $this->assertSame('#000000', Branding::textOn('#facc15'));
    }
}
