<?php

namespace Tests\Feature\Services;

use App\Enums\ServiceStatus;
use App\Jobs\FulfilOrderItem;
use App\Models\Invoice;
use App\Models\IpAddress;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Feature\Billing\BillingTestCase;

/** A VPS from the order to its deletion, against a Proxmox VE that keeps its VMs in memory. */
class VpsTest extends BillingTestCase
{
    private const SECRET = '8a1f3c2e-1d4b-4c6a-9e2f-0b7d5a3c1e9f';

    private Server $pve;

    /** @var array<int, array{status: string, config: array<string, mixed>}> */
    private array $vms = [9000 => ['status' => 'stopped', 'config' => ['name' => 'ubuntu-template', 'description' => 'template', 'scsi0' => 'local-lvm:base-9000-disk-0,size=10G', 'template' => 1]]];

    /** @var list<string> "METHOD /path" of every request */
    private array $calls = [];

    private int $nextId = 101;

    /** A copy keeps running this many status checks. */
    private int $slowCopy = 0;

    /** @var array<string, int> running tasks: checks left */
    private array $tasks = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $this->pve = Server::factory()->create([
            'name' => 'PVE 1', 'type' => 'proxmox', 'url' => 'https://pve.test:8006', 'client_id' => 'billing@pve!vps', 'secret' => self::SECRET,
            'api_token' => null, 'verify_tls' => false,
            'config' => ['node' => 'pve', 'templates' => [
                ['key' => 'ubuntu-24-04', 'name' => 'Ubuntu 24.04', 'vmid' => 9000],
                ['key' => 'debian-12', 'name' => 'Debian 12', 'vmid' => 9000],
            ]],
        ]);
        $this->pve->packages()->create(['slug' => 'vps-2g', 'name' => 'VPS 2 GB', 'cpu_cores' => 2, 'memory_mb' => 2048, 'storage_mb' => 40 * 1024, 'websites' => 0, 'databases' => 0, 'mailboxes' => 0, 'bandwidth_gb' => 1000]);
        $this->pve->ipAddresses()->create(['address' => '203.0.113.10', 'prefix' => 24, 'gateway' => '203.0.113.1']);

        $this->plan = Plan::factory()->create(['name' => 'VPS S', 'package_slug' => 'vps-2g', 'category' => 'vps', 'is_public' => true]);
        $this->plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 100000]);
        $this->plan->servers()->attach($this->pve);

        Http::fake(['https://pve.test:8006/api2/json/*' => fn (Request $request) => $this->proxmox($request)]);
    }

    private function proxmox(Request $request): PromiseInterface
    {
        $this->assertSame('PVEAPIToken=billing@pve!vps='.self::SECRET, $request->header('Authorization')[0]);
        $path = (string) parse_url(substr($request->url(), strlen('https://pve.test:8006/api2/json')), PHP_URL_PATH);
        $this->calls[] = "{$request->method()} {$path}";
        $data = $request->data();

        $task = function (): array {
            $id = 'UPID:pve:'.count($this->calls);
            $this->tasks[$id] = 0;

            return ['data' => $id];
        };
        $answer = match (true) {
            $path === '/version' => ['data' => ['version' => '8.2.4']],
            $path === '/nodes/pve/status' => ['data' => ['cpu' => 0.25, 'memory' => ['used' => 8 * 1024 ** 3, 'total' => 64 * 1024 ** 3], 'rootfs' => ['used' => 20 * 1024 ** 3, 'total' => 100 * 1024 ** 3]]],
            $path === '/cluster/nextid' => ['data' => (string) $this->nextId++],
            (bool) preg_match('#^/nodes/pve/tasks/(.+)/status$#', $path, $m) => (function () use ($m): array {
                $id = rawurldecode($m[1]);
                $running = ($this->tasks[$id] ?? 0) > 0;
                $this->tasks[$id] = max(0, ($this->tasks[$id] ?? 0) - 1);

                return ['data' => $running ? ['status' => 'running'] : ['status' => 'stopped', 'exitstatus' => 'OK']];
            })(),
            (bool) preg_match('#^/nodes/pve/qemu/(\d+)/(.+)$#', $path, $m) || (bool) preg_match('#^/nodes/pve/qemu/(\d+)$#', $path, $m) => $this->vmCall((int) $m[1], $m[2] ?? '', $request->method(), $data, $task),
            default => null,
        };

        return $answer === null
            ? Create::promiseFor(new Psr7Response(500, [], (string) json_encode(['data' => null]), '1.1', "Configuration file 'nodes/pve/qemu-server/x.conf' does not exist"))
            : Create::promiseFor(new Psr7Response(200, ['Content-Type' => 'application/json'], (string) json_encode($answer)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(): array<string, string>  $task
     * @return array<string, mixed>|null null for a VM that does not exist
     */
    private function vmCall(int $vmid, string $action, string $method, array $data, callable $task): ?array
    {
        if ($action === 'clone') {
            $this->vms[(int) $data['newid']] = ['status' => 'stopped', 'config' => ['name' => $data['name']] + $this->vms[$vmid]['config']];
            unset($this->vms[(int) $data['newid']]['config']['template']);
            $answer = $task();
            $this->tasks[$answer['data']] = $this->slowCopy;

            return $answer;
        }
        if (! isset($this->vms[$vmid])) {
            return null;
        }
        $vm = &$this->vms[$vmid];

        return match ("{$method} {$action}") {
            'GET status/current' => ['data' => ['status' => $vm['status'], 'cpu' => 0.1, 'cpus' => 2, 'mem' => 512 * 1024 ** 2, 'maxmem' => 2048 * 1024 ** 2, 'uptime' => 60]],
            'GET config' => ['data' => $vm['config']],
            'PUT config' => (function () use (&$vm, $data): array {
                $vm['config'] = $data + $vm['config'];

                return ['data' => null];
            })(),
            'PUT resize' => (function () use (&$vm, $data): array {
                $vm['config']['scsi0'] = preg_replace('/size=\w+/', 'size='.$data['size'], $vm['config']['scsi0']);

                return ['data' => null];
            })(),
            'POST status/start', 'POST status/reboot' => (function () use (&$vm, $task): array {
                $vm['status'] = 'running';

                return $task();
            })(),
            'POST status/stop', 'POST status/shutdown' => (function () use (&$vm, $task): array {
                $vm['status'] = 'stopped';

                return $task();
            })(),
            'DELETE ' => (function () use ($vmid, $task): array {
                unset($this->vms[$vmid]);

                return $task();
            })(),
            default => throw new \LogicException("Unexpected {$method} {$action}"),
        };
    }

    private function paidVps(array $order = ['os' => 'debian-12', 'hostname' => 'Web-1'], ?User $user = null): OrderItem
    {
        $this->order($order, $user)->assertSessionHasNoErrors();
        $invoice = Invoice::query()->latest('id')->firstOrFail();
        app(PaymentRecorder::class)->record($invoice, $this->admin, $invoice->balance(), null, null);

        return OrderItem::query()->where('order_id', $invoice->order_id)->sole();
    }

    private function runJob(OrderItem $item): void
    {
        app()->call([new FulfilOrderItem(OrderItem::query()->findOrFail($item->id)), 'handle']);
    }

    private function activeVps(): Service
    {
        $this->runJob($this->paidVps());
        $this->calls = [];

        return Service::query()->latest('id')->firstOrFail();
    }

    public function test_a_paid_order_becomes_a_running_vps(): void
    {
        $this->runJob($this->paidVps());

        $service = Service::query()->sole();
        $this->assertSame(ServiceStatus::Active, $service->status);
        $this->assertSame(101, $service->vm_id);
        $this->assertSame(['debian-12', 'web-1'], [$service->os, $service->hostname]);
        $this->assertSame(20, strlen((string) $service->root_password));
        $this->assertSame('203.0.113.10', $service->ipAddress?->address);
        $this->assertNotNull($service->next_due_at);

        $vm = $this->vms[101];
        $this->assertSame('running', $vm['status']);
        $this->assertSame([2, 2048, 'root', $service->root_password, 'ip=203.0.113.10/24,gw=203.0.113.1', 'web-1', 1], [
            (int) $vm['config']['cores'], (int) $vm['config']['memory'], $vm['config']['ciuser'], $vm['config']['cipassword'], $vm['config']['ipconfig0'], $vm['config']['name'], (int) $vm['config']['onboot'],
        ]);
        $this->assertStringContainsString($service->external_id, $vm['config']['description']);
        $this->assertStringContainsString('size=40G', $vm['config']['scsi0']);
        $this->assertContains('POST /nodes/pve/qemu/9000/clone', $this->calls);
        $this->assertNull($service->toArray()['root_password'] ?? null);
    }

    public function test_a_slow_copy_is_finished_by_the_next_attempt_without_a_second_vm(): void
    {
        $this->slowCopy = 1000;
        $item = $this->paidVps();
        try {
            $this->runJob($item);
            $this->fail('The job should wait for the copy.');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('still being copied', $e->getMessage());
        }
        $service = Service::query()->sole();
        $this->assertSame([ServiceStatus::Pending, 101], [$service->status, $service->vm_id]);

        // The copy finishes; the retry carries on with the same VM, address and password.
        $this->tasks = array_map(fn () => 0, $this->tasks);
        $password = $service->root_password;
        $this->runJob($item);

        $service->refresh();
        $this->assertSame([ServiceStatus::Active, 101, $password], [$service->status, $service->vm_id, $service->root_password]);
        $this->assertSame(1, count(array_filter($this->calls, fn (string $call) => str_ends_with($call, '/clone'))));
        $this->assertSame(1, IpAddress::query()->whereNotNull('service_id')->count());
    }

    public function test_an_empty_ip_pool_stops_the_order_before_payment(): void
    {
        $this->paidVps();
        $this->order(['os' => 'debian-12'])->assertSessionHasErrors('order');
        $this->assertSame(1, OrderItem::query()->count());

        // A VM that never got its address is not the customer's problem; the staff are told.
        $this->pve->ipAddresses()->create(['address' => '203.0.113.11', 'prefix' => 24, 'gateway' => '203.0.113.1']);
        $this->paidVps();
        IpAddress::query()->delete();
        $item = OrderItem::query()->latest('id')->firstOrFail();
        try {
            app(ServiceManager::class)->fulfil($item);
            $this->fail('A VPS needs an address.');
        } catch (BillingException $e) {
            // The job fails at once on this, and the staff are told.
            $this->assertStringContainsString('no free IP address on PVE 1', $e->getMessage());
        }
        $this->assertSame([], array_filter($this->calls, fn (string $call) => str_ends_with($call, '/clone')));
    }

    public function test_the_operating_system_must_be_one_of_the_plan(): void
    {
        $this->order([])->assertSessionHasErrors('os');
        $this->order(['os' => 'windows'])->assertSessionHasErrors('os');
        $this->order(['os' => 'debian-12', 'hostname' => 'bad name!'])->assertSessionHasErrors('hostname');

        $this->actingAs($this->client)->get(route('checkout.show', $this->plan))->assertInertia(fn ($page) => $page
            ->where('operating_systems', [['key' => 'ubuntu-24-04', 'name' => 'Ubuntu 24.04'], ['key' => 'debian-12', 'name' => 'Debian 12']])
            ->where('plan.limits.cpu_cores', 2)->where('plan.limits.memory_mb', 2048));
    }

    public function test_a_vps_plan_without_templates_is_not_sold(): void
    {
        $this->pve->update(['config' => ['node' => 'pve', 'templates' => []]]);

        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('plans', fn ($plans) => collect($plans)->where('name', 'VPS S')->isEmpty()));
        $this->actingAs($this->client)->get(route('checkout.show', $this->plan))->assertNotFound();
    }

    public function test_suspend_restore_terminate_and_purge(): void
    {
        $service = $this->activeVps();
        $manager = app(ServiceManager::class);

        $manager->suspend($service, $this->admin, 'Abuse');
        $this->assertSame('stopped', $this->vms[101]['status']);
        $manager->restore($service, $this->admin);
        $this->assertSame('running', $this->vms[101]['status']);

        $manager->terminate($service, $this->admin, null);
        $service->refresh();
        $this->assertSame([ServiceStatus::Terminated, 'stopped'], [$service->status, $this->vms[101]['status']]);
        $this->assertTrue($service->delete_after?->isSameDay(now()->addDays(7)));

        // Still there to restore, so the purge leaves it.
        $this->artisan('billing:purge-vps')->assertSuccessful();
        $this->assertArrayHasKey(101, $this->vms);

        $this->travel(8)->days();
        $this->artisan('billing:purge-vps')->assertSuccessful();
        $this->assertArrayNotHasKey(101, $this->vms);
        $this->assertNull($service->refresh()->vm_id);
        $this->assertNull(IpAddress::query()->sole()->service_id);
    }

    public function test_an_upgrade_gives_more_cores_memory_and_disk_but_never_less_disk(): void
    {
        $service = $this->activeVps();
        $this->pve->packages()->create(['slug' => 'vps-4g', 'name' => 'VPS 4 GB', 'cpu_cores' => 4, 'memory_mb' => 4096, 'storage_mb' => 80 * 1024, 'websites' => 0, 'databases' => 0, 'mailboxes' => 0, 'bandwidth_gb' => 2000]);
        $this->pve->packages()->create(['slug' => 'vps-1g', 'name' => 'VPS 1 GB', 'cpu_cores' => 1, 'memory_mb' => 1024, 'storage_mb' => 20 * 1024, 'websites' => 0, 'databases' => 0, 'mailboxes' => 0, 'bandwidth_gb' => 500]);
        $bigger = Plan::factory()->create(['name' => 'VPS M', 'package_slug' => 'vps-4g']);
        $smaller = Plan::factory()->create(['name' => 'VPS XS', 'package_slug' => 'vps-1g']);
        foreach ([$bigger, $smaller] as $plan) {
            $plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 50000]);
            $plan->servers()->attach($this->pve);
        }
        $manager = app(ServiceManager::class);

        $manager->changePlan($service, $bigger->load('prices'), $this->admin);
        $this->assertSame([4, 4096], [(int) $this->vms[101]['config']['cores'], (int) $this->vms[101]['config']['memory']]);
        $this->assertStringContainsString('size=80G', $this->vms[101]['config']['scsi0']);

        $this->expectExceptionMessage('cannot be made smaller');
        $manager->changePlan($service->refresh(), $smaller->load('prices'), $this->admin);
    }

    public function test_the_customer_sees_and_controls_only_their_own_running_vps(): void
    {
        $service = $this->activeVps();

        $this->actingAs($this->client)->get(route('services.show', $service->id))->assertInertia(fn ($page) => $page
            ->where('vps.ip_address', '203.0.113.10')->where('vps.os', 'Debian 12')->where('vps.username', 'root')
            ->where('vps.root_password', $service->root_password)->where('service.limits.cpu_cores', 2)
            ->loadDeferredProps(fn ($page) => $page->where('vps_state.status', 'running')->where('vps_state.memory_total_mb', 2048)));

        $this->actingAs($this->client)->post(route('services.power', $service->id), ['action' => 'stop'])->assertSessionHasNoErrors();
        $this->assertSame('stopped', $this->vms[101]['status']);
        $this->actingAs($this->client)->post(route('services.power', $service->id), ['action' => 'format'])->assertSessionHasErrors('action');

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('services.power', $service->id), ['action' => 'start'])->assertNotFound();
        $this->actingAs($other)->get(route('services.show', $service->id))->assertNotFound();

        app(ServiceManager::class)->suspend($service, $this->admin, null);
        $this->actingAs($this->client)->post(route('services.power', $service->id), ['action' => 'start'])->assertSessionHasErrors('service');
        $this->assertSame('stopped', $this->vms[101]['status']);
        $this->actingAs($this->client)->get(route('services.show', $service->id))->assertInertia(fn ($page) => $page->where('vps.root_password', null)->where('vps_state', null));
    }

    public function test_an_admin_sets_up_a_proxmox_server_with_packages_and_addresses(): void
    {
        $save = fn (array $changes) => $this->actingAs($this->admin)->post(route('admin.servers.store'), $changes + [
            'type' => 'proxmox', 'name' => 'PVE 2', 'url' => 'https://pve.test:8006/', 'client_id' => 'billing@pve!vps', 'secret' => self::SECRET,
            'node' => 'pve', 'templates' => "Ubuntu 24.04 = 9000\n\nDebian 12 = 9001", 'nameservers' => '1.1.1.1, 8.8.8.8', 'is_active' => '1',
        ]);
        $save(['client_id' => 'billing', 'secret' => 'short', 'templates' => 'Ubuntu = abc', 'api_token' => 'dp-api-x'])
            ->assertSessionHasErrors(['client_id', 'secret', 'templates.0.vmid', 'api_token']);

        $this->pve->delete();
        $save([])->assertSessionHasNoErrors();
        $server = Server::query()->where('name', 'PVE 2')->sole();
        $this->assertTrue($server->isProxmox());
        $this->assertSame(['node' => 'pve', 'storage' => null, 'disk' => null, 'nameservers' => '1.1.1.1 8.8.8.8', 'templates' => [
            ['key' => 'ubuntu-2404', 'name' => 'Ubuntu 24.04', 'vmid' => 9000], ['key' => 'debian-12', 'name' => 'Debian 12', 'vmid' => 9001],
        ]], $server->config);
        // Checked at once, the Proxmox way.
        $this->assertEquals([25, 64 * 1024], [$server->latestCheck?->metrics['cpu_load_percent'], $server->latestCheck?->metrics['memory']['total_mb']]);
        $this->assertContains('The IP pool has no free address, so no new VPS can be made.', $server->latestCheck->problems ?? []);

        $this->actingAs($this->admin)->post(route('admin.servers.vps-packages.store', $server), ['slug' => 'vps-1g', 'name' => 'VPS 1 GB', 'cpu_cores' => 1, 'memory_mb' => 1024, 'disk_gb' => 25, 'bandwidth_gb' => 0])->assertSessionHasNoErrors();
        $this->assertSame([1, 1024, 25 * 1024], [$server->packages()->sole()->cpu_cores, $server->packages()->sole()->memory_mb, $server->packages()->sole()->storage_mb]);
        $this->actingAs($this->admin)->post(route('admin.servers.vps-packages.store', $server), ['slug' => 'vps-1g', 'name' => 'X', 'cpu_cores' => 0, 'memory_mb' => 1, 'disk_gb' => 0, 'bandwidth_gb' => -1])
            ->assertSessionHasErrors(['slug', 'cpu_cores', 'memory_mb', 'disk_gb', 'bandwidth_gb']);

        $this->actingAs($this->admin)->post(route('admin.servers.ip-addresses.store', $server), ['addresses' => "198.51.100.10-198.51.100.12\n198.51.100.20", 'prefix' => 24, 'gateway' => '198.51.100.1'])->assertSessionHasNoErrors();
        $this->assertSame(['198.51.100.10', '198.51.100.11', '198.51.100.12', '198.51.100.20'], $server->ipAddresses()->pluck('address')->all());
        $this->actingAs($this->admin)->post(route('admin.servers.ip-addresses.store', $server), ['addresses' => '198.51.100.10-198.51.110.10', 'prefix' => 24, 'gateway' => '198.51.100.1'])->assertSessionHasErrors('addresses');
        $this->actingAs($this->admin)->post(route('admin.servers.ip-addresses.store', $server), ['addresses' => 'nope', 'prefix' => 24, 'gateway' => '198.51.100.1'])->assertSessionHasErrors('addresses');
        $this->actingAs($this->admin)->post(route('admin.servers.ip-addresses.store', $server), ['addresses' => '2001:db8::10', 'prefix' => 24, 'gateway' => '198.51.100.1'])->assertSessionHasErrors('addresses');
        $this->assertSame(4, $server->ipAddresses()->count());

        // The type of a server never changes.
        $this->actingAs($this->admin)->put(route('admin.servers.update', $server), ['type' => 'dpanel', 'name' => 'PVE 2', 'url' => 'https://pve.test:8006', 'client_id' => 'billing@pve!vps', 'node' => 'pve', 'templates' => 'Ubuntu = 9000'])->assertSessionHasNoErrors();
        $this->assertTrue($server->refresh()->isProxmox());
    }

    public function test_used_packages_and_addresses_cannot_be_removed(): void
    {
        $service = $this->activeVps();
        $package = $this->pve->packages()->sole();
        $address = $service->ipAddress;

        $this->actingAs($this->admin)->delete(route('admin.servers.vps-packages.destroy', [$this->pve, $package]));
        $this->actingAs($this->admin)->delete(route('admin.servers.ip-addresses.destroy', [$this->pve, $address]));
        $this->assertModelExists($package);
        $this->assertModelExists($address);

        $this->actingAs($this->client)->delete(route('admin.servers.ip-addresses.destroy', [$this->pve, $address]))->assertForbidden();
    }

    public function test_one_plan_cannot_mix_dpanel_and_proxmox_servers(): void
    {
        $dpanel = Server::query()->where('type', 'dpanel')->firstOrFail();
        $dpanel->packages()->create(['slug' => 'vps-2g', 'name' => 'Same slug', 'storage_mb' => 1, 'websites' => 1, 'databases' => 1, 'mailboxes' => 1, 'bandwidth_gb' => 0]);

        $this->actingAs($this->admin)->post(route('admin.plans.store'), [
            'name' => 'Mixed', 'package_slug' => 'vps-2g', 'server_ids' => [$dpanel->id, $this->pve->id],
            'prices' => ['BDT' => ['monthly' => ['amount' => '100', 'setup_fee' => '']]],
        ])->assertSessionHasErrors('server_ids');
    }

    public function test_a_vps_has_no_control_panel_login_or_dns(): void
    {
        $service = $this->activeVps();

        $this->actingAs($this->client)->post(route('services.login', $service->id))->assertSessionHasErrors('service');
        $this->assertSame([], $this->calls);
    }
}
