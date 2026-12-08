<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ServerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServerRequest;
use App\Models\IpAddress;
use App\Models\Server;
use App\Models\ServerCheck;
use App\Models\ServerPackage;
use App\Models\Service;
use App\Services\Monitoring\ServerMonitor;
use App\Services\Provisioning\DpanelClient;
use App\Services\Provisioning\PackageSync;
use App\Services\Provisioning\ProvisioningException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/servers/Index', [
            'servers' => Server::query()->with('latestCheck')->orderBy('name')->get()->map($this->present(...)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/servers/Edit', ['server' => null, ...$this->formOptions()]);
    }

    public function store(ServerRequest $request, ServerMonitor $monitor, PackageSync $packages): RedirectResponse
    {
        $server = Server::query()->create($request->serverData());
        $response = $this->checked($server, $monitor, __('Server added.'));
        if ($server->is_active && ! $server->isProxmox()) {
            // The check has already reported a server that does not answer.
            rescue(fn () => $packages->sync($server), report: fn (\Throwable $e) => ! $e instanceof ProvisioningException);
        }

        return $response;
    }

    public function show(Server $server): Response
    {
        return Inertia::render('admin/servers/Show', [
            'server' => $this->present($server->load('latestCheck')),
            'packages' => $server->packages->map(fn (ServerPackage $package) => [
                ...$package->only(['id', 'slug', 'name', 'cpu_cores', 'memory_mb', 'storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb']),
                'in_use' => $server->isProxmox() && $this->packageInUse($server, $package),
            ])->values(),
            'ip_addresses' => $server->isProxmox() ? $server->ipAddresses()->with('service.user')->get()->map(fn (IpAddress $address) => [
                ...$address->only(['id', 'address', 'prefix', 'gateway', 'service_id']),
                'customer' => $address->service?->user->name,
            ]) : [],
            'templates' => array_values($server->templates()),
            'usage' => $server->isProxmox() || ! $server->is_active ? null : Inertia::defer(fn () => $this->usage($server)),
            'packages_synced_at' => $server->packages_synced_at?->toIso8601String(),
            'checks' => $server->checks()->latest('id')->limit(50)->get()->map($this->presentCheck(...)),
        ]);
    }

    public function edit(Server $server): Response
    {
        return Inertia::render('admin/servers/Edit', [
            'server' => [
                ...$server->only(['id', 'name', 'url', 'client_id', 'verify_tls', 'is_active', 'max_accounts']),
                'type' => $server->type->value,
                'has_api_token' => filled($server->api_token),
                'node' => $server->config['node'] ?? null,
                'storage' => $server->config['storage'] ?? null,
                'disk' => $server->config['disk'] ?? null,
                'nameservers' => $server->config['nameservers'] ?? null,
                'templates' => implode("\n", array_map(fn (array $template) => "{$template['name']} = {$template['vmid']}", $server->config['templates'] ?? [])),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(ServerRequest $request, Server $server, ServerMonitor $monitor): RedirectResponse
    {
        $server->update($request->serverData());

        return $this->checked($server, $monitor, __('Server saved.'));
    }

    public function destroy(Request $request, Server $server): RedirectResponse
    {
        $problem = match (true) {
            $server->isInUse() => __('Customers have hosting or open orders on this server, so it cannot be removed. Move them to another server first.'),
            // Without its credentials nobody can restore or delete them from here.
            $server->closedAccounts() > 0 && ! $request->boolean('forget_closed') => __('There are closed accounts on this server that can still be restored. Confirm that you do not need them.'),
            default => null,
        };
        if ($problem !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $problem]);

            return to_route('admin.servers.revoke.show', $server);
        }

        $server->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Server removed. Nothing was changed on the server itself.')]);

        return to_route('admin.servers.index');
    }

    public function check(Server $server, ServerMonitor $monitor): RedirectResponse
    {
        return $this->checked($server, $monitor, __('Check finished.'));
    }

    public function syncPackages(Server $server, PackageSync $packages): RedirectResponse
    {
        try {
            $count = $packages->sync($server);
            Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count package synced.|:count packages synced.', $count)]);
        } catch (ProvisioningException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return to_route('admin.servers.show', $server);
    }

    /** @return array{error: string|null, accounts: list<array<string, mixed>>} what each customer on it uses */
    private function usage(Server $server): array
    {
        try {
            $usage = (new DpanelClient($server))->usage();
        } catch (ProvisioningException $e) {
            return ['error' => $e->getMessage(), 'accounts' => []];
        }

        return ['error' => null, 'accounts' => array_values(Service::query()->with('user')->whereIn('external_id', array_keys($usage))->orderBy('id')->get()
            ->map(fn (Service $service) => ['service_id' => $service->id, 'plan_name' => $service->plan_name, 'email' => $service->user->email, ...$usage[$service->external_id]])->all())];
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'hostname' => config('billing.hostname'),
            'types' => array_map(fn (ServerType $type) => ['value' => $type->value, 'label' => $type->label()], ServerType::cases()),
        ];
    }

    /** A plan sells it, or a service still runs on it. */
    private function packageInUse(Server $server, ServerPackage $package): bool
    {
        return $server->services()->where('package_slug', $package->slug)->where(Service::onServer(...))->exists();
    }

    private function checked(Server $server, ServerMonitor $monitor, string $message): RedirectResponse
    {
        $problem = $server->is_active ? ($monitor->check($server)->problems[0] ?? null) : null;
        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => "{$message} {$problem}"]);

        return to_route('admin.servers.show', $server);
    }

    /** @return array<string, mixed> */
    private function present(Server $server): array
    {
        return [
            ...$server->only(['id', 'name', 'url', 'is_active', 'max_accounts']),
            'type' => $server->type->value,
            'status' => $server->status->value,
            'status_changed_at' => $server->status_changed_at?->toIso8601String(),
            'last_checked_at' => $server->last_checked_at?->toIso8601String(),
            'latest_check' => $server->latestCheck ? $this->presentCheck($server->latestCheck) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentCheck(ServerCheck $check): array
    {
        return [
            'id' => $check->id,
            'status' => $check->status->value,
            'response_ms' => $check->response_ms,
            'metrics' => $check->metrics,
            'problems' => $check->problems ?? [],
            'created_at' => $check->created_at->toIso8601String(),
        ];
    }
}
