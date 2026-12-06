<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServerRequest;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\ServerCheck;
use App\Services\Monitoring\ServerMonitor;
use App\Services\Provisioning\DpanelException;
use App\Services\Provisioning\PackageSync;
use Illuminate\Http\RedirectResponse;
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
        return Inertia::render('admin/servers/Edit', ['server' => null, 'hostname' => config('billing.hostname')]);
    }

    public function store(ServerRequest $request, ServerMonitor $monitor, PackageSync $packages): RedirectResponse
    {
        $server = Server::query()->create($request->serverData());
        $response = $this->checked($server, $monitor, __('Server added.'));
        if ($server->is_active) {
            // The check has already reported a server that does not answer.
            rescue(fn () => $packages->sync($server), report: fn (\Throwable $e) => ! $e instanceof DpanelException);
        }

        return $response;
    }

    public function show(Server $server): Response
    {
        return Inertia::render('admin/servers/Show', [
            'server' => $this->present($server->load('latestCheck')),
            'packages' => $server->packages->map->only(['id', 'slug', 'name', 'storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb'])->values(),
            'packages_synced_at' => $server->packages_synced_at?->toIso8601String(),
            'checks' => $server->checks()->latest('id')->limit(50)->get()->map($this->presentCheck(...)),
        ]);
    }

    public function edit(Server $server): Response
    {
        return Inertia::render('admin/servers/Edit', [
            'server' => [
                ...$server->only(['id', 'name', 'url', 'client_id', 'verify_tls', 'is_active', 'max_accounts']),
                'has_api_token' => filled($server->api_token),
            ],
            'hostname' => config('billing.hostname'),
        ]);
    }

    public function update(ServerRequest $request, Server $server, ServerMonitor $monitor): RedirectResponse
    {
        $server->update($request->serverData());

        return $this->checked($server, $monitor, __('Server saved.'));
    }

    public function destroy(Server $server): RedirectResponse
    {
        if (OrderItem::holdingPlace()->where('server_id', $server->id)->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Customers have hosting or open orders on this server, so it cannot be removed. Make it inactive to stop new orders.')]);

            return to_route('admin.servers.show', $server);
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
        } catch (DpanelException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return to_route('admin.servers.show', $server);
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
