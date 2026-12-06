<?php

namespace Tests\Feature\Admin;

use App\Enums\ServerStatus;
use App\Models\Server;
use App\Models\ServerCheck;
use App\Models\User;
use App\Notifications\ServerStatusChanged;
use App\Services\Monitoring\CertificateInspector;
use App\Services\Monitoring\ServerMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ServerTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> what the fake dPanel answers */
    private array $panel = [];

    private ?CarbonImmutable $certificateExpiry = null;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.require_staff_2fa' => false, 'billing.hostname' => 'billing.example.com']);
        Notification::fake();
        Http::preventStrayRequests();
        $this->admin = User::factory()->admin()->create();
        $this->panel = ['handshake' => [['ok' => true], 200], 'health' => [['data' => $this->metrics()], 200]];
        Http::fake(function (Request $request) {
            $answer = $this->panel[str_ends_with($request->url(), '/handshake') ? 'handshake' : 'health'];

            return $answer === null ? Http::failedConnection() : Http::response(...$answer);
        });
        $this->mock(CertificateInspector::class)->shouldReceive('expiresAt')->andReturnUsing(fn () => $this->certificateExpiry);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function metrics(array $changes = []): array
    {
        return $changes + [
            'status' => 'ok', 'cpu_load_percent' => 12.5, 'services' => ['mariadb' => 'running'],
            'memory' => ['used_mb' => 2048, 'total_mb' => 8192], 'disk' => ['used_gb' => 20, 'total_gb' => 100],
        ];
    }

    private function check(Server $server): ServerCheck
    {
        return app(ServerMonitor::class)->check($server);
    }

    public function test_an_admin_adds_a_server_and_it_is_checked_at_once(): void
    {
        $this->actingAs($this->admin)->post(route('admin.servers.store'), [
            'name' => 'Dhaka 1', 'url' => 'https://panel.example.com:2083/', 'client_id' => 'billing',
            'secret' => str_repeat('a', 64), 'api_token' => 'dp-api-abc', 'verify_tls' => '1', 'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $server = Server::query()->sole();
        $this->assertSame('https://panel.example.com:2083', $server->url);
        $this->assertSame(ServerStatus::Up, $server->status);
        $raw = (array) DB::table('servers')->first();
        $this->assertStringNotContainsString('aaaa', $raw['secret']);
        $this->assertStringNotContainsString('dp-api-abc', $raw['api_token']);
        Notification::assertNothingSent();
    }

    public function test_the_handshake_is_signed_the_way_dpanel_checks_it(): void
    {
        $server = Server::factory()->create();
        $this->check($server);

        Http::assertSent(function (Request $request) use ($server) {
            if (! str_ends_with($request->url(), '/api/whmcs/v1/handshake')) {
                return false;
            }
            $header = fn (string $name) => $request->header($name)[0];
            $canonical = implode("\n", ['POST', '/api/whmcs/v1/handshake', 'billing.example.com', $header('X-DPanel-Timestamp'), $header('X-DPanel-Nonce'), hash('sha256', $request->body())]);

            return $header('X-WHMCS-Domain') === 'billing.example.com'
                && $header('X-DPanel-Signature') === hash_hmac('sha256', $canonical, $server->secret);
        });
    }

    public function test_credentials_never_reach_the_browser(): void
    {
        $server = Server::factory()->create(['secret' => str_repeat('z', 64), 'api_token' => 'dp-api-hidden']);

        foreach (['index', 'show', 'edit'] as $page) {
            $this->actingAs($this->admin)->get(route("admin.servers.{$page}", $page === 'index' ? [] : $server))
                ->assertOk()->assertDontSee(str_repeat('z', 64))->assertDontSee('dp-api-hidden');
        }
    }

    public function test_empty_credentials_keep_the_stored_ones(): void
    {
        $server = Server::factory()->create();

        $this->actingAs($this->admin)->put(route('admin.servers.update', $server), [
            'name' => 'Renamed', 'url' => $server->url, 'client_id' => 'billing', 'secret' => '', 'api_token' => '', 'is_active' => '1', 'verify_tls' => '1',
        ])->assertSessionHasNoErrors();

        $server->refresh();
        $this->assertSame('Renamed', $server->name);
        $this->assertSame(str_repeat('s', 64), $server->secret);
        $this->assertSame('dp-api-test', $server->api_token);
    }

    public function test_addresses_that_would_leak_credentials_are_refused(): void
    {
        foreach (['http://panel.example.com', 'https://user:pass@panel.example.com', 'https://panel.example.com/path', 'ftp://panel.example.com'] as $url) {
            $this->actingAs($this->admin)->post(route('admin.servers.store'), [
                'name' => 'X', 'url' => $url, 'client_id' => 'billing', 'secret' => str_repeat('a', 64),
            ])->assertSessionHasErrors('url');
        }
    }

    public function test_one_failed_check_is_not_an_alert_and_an_outage_sends_exactly_one(): void
    {
        $server = Server::factory()->create();
        $other = Server::factory()->create();
        $this->check($server);
        $this->check($other);

        $this->panel['handshake'] = null;
        $this->check($server);
        $this->assertSame(ServerStatus::Up, $server->status);
        Notification::assertNothingSent();

        $this->check($server);
        $this->check($server);
        $this->check($server);
        $this->assertSame(ServerStatus::Down, $server->status);
        $this->assertSame(ServerStatus::Up, $other->refresh()->status);
        Notification::assertSentToTimes($this->admin, ServerStatusChanged::class, 1);

        $this->panel['handshake'] = [['ok' => true], 200];
        $this->check($server);
        $this->check($server);
        $this->assertSame(ServerStatus::Up, $server->status);
        Notification::assertSentToTimes($this->admin, ServerStatusChanged::class, 2);
    }

    public function test_it_tells_a_stopped_panel_from_one_that_refuses_us(): void
    {
        $this->panel['handshake'] = ['<html>Bad gateway</html>', 502];
        $this->assertSame(ServerStatus::Down, $this->check(Server::factory()->create())->status);

        $this->panel['handshake'] = [['ok' => false, 'message' => 'WHMCS integration is not configured.'], 503];
        $check = $this->check(Server::factory()->create());
        $this->assertSame(ServerStatus::Degraded, $check->status);
        $this->assertSame(['Provisioning API: WHMCS integration is not configured.'], $check->problems);
    }

    public function test_full_disks_stopped_services_and_old_certificates_are_problems(): void
    {
        $this->panel['health'] = [['data' => $this->metrics([
            'status' => 'degraded', 'services' => ['mariadb' => 'running', 'postfix' => 'down'], 'disk' => ['used_gb' => 95, 'total_gb' => 100],
        ])], 200];
        $this->certificateExpiry = CarbonImmutable::now()->addDays(3);

        $check = $this->check(Server::factory()->create());

        $this->assertSame(ServerStatus::Degraded, $check->status);
        $this->assertSame(['Stopped: postfix.', 'Disk is 95% full.', 'The TLS certificate expires on '.$this->certificateExpiry->toDateString().'.'], $check->problems);
    }

    public function test_an_older_dpanel_without_the_health_endpoint_is_still_up(): void
    {
        $this->panel['health'] = [['message' => 'Not found.'], 404];

        $this->assertSame(ServerStatus::Up, $this->check(Server::factory()->create())->status);
    }

    public function test_the_scheduled_command_skips_inactive_servers(): void
    {
        Server::factory()->create();
        $inactive = Server::factory()->create(['is_active' => false]);

        $this->artisan('billing:check-servers')->assertSuccessful();

        $this->assertSame(1, ServerCheck::query()->count());
        $this->assertSame(0, $inactive->checks()->count());
    }

    public function test_old_checks_are_pruned(): void
    {
        $server = Server::factory()->create();
        $this->check($server);
        $this->travel(31)->days();
        $this->check($server);

        $this->artisan('model:prune', ['--model' => [ServerCheck::class]]);

        $this->assertSame(1, ServerCheck::query()->count());
    }
}
