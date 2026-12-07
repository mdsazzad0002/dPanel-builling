<?php

namespace App\Services\Provisioning;

use App\Models\IpAddress;
use App\Models\Server;
use App\Models\ServerPackage;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Virtual servers on a Proxmox VE node: a full copy of a cloud-init template,
 * with the cores, memory and disk of the package, an address from the pool
 * and a root password.
 *
 * Every step looks at what is there first, so a retry after a timeout carries
 * on where the last attempt stopped.
 */
class ProxmoxProvisioner implements Provisioner
{
    /**
     * Seconds to follow a task inside one request or job. Two of them (copy
     * and start) stay under the 75 seconds of FulfilOrderItem; a longer task
     * is picked up by the next attempt.
     */
    private const WAIT = 25;

    private readonly ProxmoxClient $client;

    public function __construct(private readonly Server $server)
    {
        $this->client = new ProxmoxClient($server);
    }

    public function provision(Service $service): ?int
    {
        $package = $this->package($service->package_slug);
        $template = $this->template($service);
        $this->prepare($service);
        $address = $this->address($service);
        $vmid = (int) $service->vm_id;

        $vm = $this->client->vm($vmid);
        if ($vm === null) {
            $task = $this->client->cloneTemplate($template['vmid'], $vmid, (string) $service->hostname);
            if (! $this->client->wait($task, self::WAIT)) {
                throw new ProxmoxException('The virtual server is still being copied. It is tried again in a few minutes.');
            }
        }

        $config = $this->client->config($vmid);
        if (isset($config['lock'])) {
            throw new ProxmoxException("The virtual server is locked ({$config['lock']}). It is tried again in a few minutes.");
        }
        // Ours once configured (the description), or fresh from our copy (the name).
        $isOurs = str_contains((string) ($config['description'] ?? ''), $service->external_id) || ($config['name'] ?? null) === $service->hostname;
        if (! $isOurs) {
            // The ID was taken by someone else's VM between two attempts: never touch that one.
            $service->forceFill(['vm_id' => null])->save();
            throw new ProxmoxException("VM {$vmid} on Proxmox belongs to something else. A new one is made at the next attempt.");
        }

        $this->client->setConfig($vmid, [
            'name' => (string) $service->hostname,
            'description' => "{$service->external_id}\n{$service->user->email}",
            'cores' => (int) $package->cpu_cores,
            'memory' => (int) $package->memory_mb,
            'onboot' => 1,
            'ciuser' => 'root',
            'cipassword' => (string) $service->root_password,
            'ipconfig0' => $address->cloudInit(),
            'nameserver' => (string) ($this->server->config['nameservers'] ?? '1.1.1.1 8.8.8.8'),
        ]);
        $this->growDisk($vmid, $config, $package);

        if (($this->client->vm($vmid)['status'] ?? null) !== 'running') {
            $this->client->wait($this->client->power($vmid, 'start'), self::WAIT);
        }

        return null;
    }

    public function changePackage(Service $service, string $package): void
    {
        $vmid = $this->vmid($service);
        $package = $this->package($package);
        $config = $this->client->config($vmid);
        if ($this->diskGigabytes($config) > $this->packageGigabytes($package)) {
            throw new BillingException(__('The disk of a virtual server cannot be made smaller. Choose a package with at least as much disk.'));
        }

        // Cores and memory count from the next restart.
        $this->client->setConfig($vmid, ['cores' => (int) $package->cpu_cores, 'memory' => (int) $package->memory_mb]);
        $this->growDisk($vmid, $config, $package);
    }

    public function suspend(Service $service): void
    {
        $vmid = $this->vmid($service);
        if (($this->client->vm($vmid)['status'] ?? null) === 'running') {
            $this->client->wait($this->client->power($vmid, 'stop'), self::WAIT);
        }
    }

    public function unsuspend(Service $service): ?int
    {
        $vmid = $this->vmid($service);
        $vm = $this->client->vm($vmid) ?? throw new BillingException(__('The virtual server no longer exists on Proxmox, so it cannot be restored.'));
        if (($vm['status'] ?? null) !== 'running') {
            $this->client->wait($this->client->power($vmid, 'start'), self::WAIT);
        }

        return null;
    }

    /** Stops the VM now. `billing:purge-vps` deletes it when the days to restore are over. */
    public function terminate(Service $service): ?CarbonImmutable
    {
        if ($service->vm_id === null || $this->client->vm($service->vm_id) === null) {
            // It never got a VM, or it is already gone.
            $this->release($service);

            return null;
        }
        $this->suspend($service);

        return now()->toImmutable()->addDays(max(0, (int) config('billing.proxmox.keep_days')));
    }

    public function changeOwner(Service $service, User $to): void
    {
        $this->client->setConfig($this->vmid($service), ['description' => "{$service->external_id}\n{$to->email}"]);
    }

    public function loginUrl(Service $service): string
    {
        throw new BillingException(__('A virtual server has no control panel. Log in with SSH as root.'));
    }

    /** Deletes the VM and gives its address back to the pool. */
    public function destroy(Service $service): void
    {
        $vm = $service->vm_id === null ? null : $this->client->vm($service->vm_id);
        if ($service->vm_id !== null && $vm !== null) {
            if (($vm['status'] ?? null) === 'running') {
                $this->client->wait($this->client->power($service->vm_id, 'stop'), self::WAIT);
            }
            if (! $this->client->wait($this->client->destroy($service->vm_id), self::WAIT)) {
                throw new ProxmoxException('The virtual server is still being deleted. It is tried again later.');
            }
        }
        $this->release($service);
    }

    /** @return array<string, mixed> the state of the VM, for the customer and the staff */
    public function state(Service $service): array
    {
        $vm = $this->client->vm($this->vmid($service)) ?? throw new BillingException(__('The virtual server no longer exists on Proxmox.'));

        return [
            'status' => is_string($vm['status'] ?? null) ? $vm['status'] : 'unknown',
            'uptime' => (int) ($vm['uptime'] ?? 0),
            'cpu_percent' => round((float) ($vm['cpu'] ?? 0) * 100, 1),
            'cpus' => (int) ($vm['cpus'] ?? 0),
            'memory_used_mb' => intdiv((int) ($vm['mem'] ?? 0), 1024 * 1024),
            'memory_total_mb' => intdiv((int) ($vm['maxmem'] ?? 0), 1024 * 1024),
            'disk_total_gb' => intdiv((int) ($vm['maxdisk'] ?? 0), 1024 ** 3),
            'net_in_mb' => intdiv((int) ($vm['netin'] ?? 0), 1024 * 1024),
            'net_out_mb' => intdiv((int) ($vm['netout'] ?? 0), 1024 * 1024),
        ];
    }

    /** @param 'start'|'stop'|'shutdown'|'reboot' $action */
    public function power(Service $service, string $action): void
    {
        $this->client->power($this->vmid($service), $action);
    }

    /** A VM ID, a host name and a password, saved before anything is made so a retry uses the same. */
    private function prepare(Service $service): void
    {
        $values = [];
        if ($service->vm_id === null) {
            $values['vm_id'] = $this->client->nextId();
        }
        if (blank($service->hostname)) {
            $values['hostname'] = 'vps-'.$service->id;
        }
        if (blank($service->root_password)) {
            $values['root_password'] = Str::password(20, symbols: false);
        }
        if ($values !== []) {
            $service->forceFill($values)->save();
        }
    }

    private function address(Service $service): IpAddress
    {
        return DB::transaction(function () use ($service): IpAddress {
            $own = IpAddress::query()->where('service_id', $service->id)->first();
            if ($own !== null) {
                return $own;
            }
            $free = $this->server->ipAddresses()->whereNull('service_id')->lockForUpdate()->first()
                ?? throw new BillingException(__('There is no free IP address on :server. Add addresses to its pool, then try again.', ['server' => $this->server->name]));
            $free->forceFill(['service_id' => $service->id])->save();

            return $free;
        });
    }

    private function release(Service $service): void
    {
        DB::transaction(function () use ($service): void {
            IpAddress::query()->where('service_id', $service->id)->update(['service_id' => null]);
            $service->forceFill(['vm_id' => null])->save();
        });
    }

    /** @return array{key: string, name: string, vmid: int} */
    private function template(Service $service): array
    {
        $templates = $this->server->templates();
        $template = $templates[(string) $service->os] ?? reset($templates);

        return is_array($template) ? $template : throw new BillingException(__(':server has no operating system templates.', ['server' => $this->server->name]));
    }

    private function package(string $slug): ServerPackage
    {
        $package = $this->server->packages()->where('slug', $slug)->first();

        return $package !== null && $package->cpu_cores !== null && $package->memory_mb !== null
            ? $package
            : throw new BillingException(__('The VPS package :package is not on :server.', ['package' => $slug, 'server' => $this->server->name]));
    }

    private function vmid(Service $service): int
    {
        return $service->vm_id ?? throw new BillingException(__('This service has no virtual server.'));
    }

    /** @param array<string, mixed> $config */
    private function growDisk(int $vmid, array $config, ServerPackage $package): void
    {
        $wanted = $this->packageGigabytes($package);
        if ($this->diskGigabytes($config) < $wanted) {
            $this->client->resizeDisk($vmid, $this->disk(), $wanted);
        }
    }

    /** The disk of the template that holds the system. */
    private function disk(): string
    {
        $disk = $this->server->config['disk'] ?? null;

        return is_string($disk) && $disk !== '' ? $disk : 'scsi0';
    }

    private function packageGigabytes(ServerPackage $package): int
    {
        return (int) ceil($package->storage_mb / 1024);
    }

    /**
     * The size in a disk line such as "local-lvm:vm-101-disk-0,size=32G".
     *
     * @param  array<string, mixed>  $config
     */
    private function diskGigabytes(array $config): int
    {
        if (! preg_match('/size=(\d+(?:\.\d+)?)([KMGT])/', (string) ($config[$this->disk()] ?? ''), $match)) {
            return 0;
        }

        return (int) floor((float) $match[1] * match ($match[2]) {
            'K' => 1 / 1024 ** 2, 'M' => 1 / 1024, 'G' => 1, 'T' => 1024,
        });
    }
}
