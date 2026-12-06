<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerPackage;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The VPS packages of a Proxmox server: what a plan gives, in cores, memory and disk. */
class VpsPackageController extends Controller
{
    public function store(Request $request, Server $server): RedirectResponse
    {
        abort_unless($server->isProxmox(), 404);
        $server->packages()->create($this->validated($request, $server, null));

        return $this->done($server, __('Package added.'));
    }

    public function update(Request $request, Server $server, ServerPackage $package): RedirectResponse
    {
        $this->mustBelong($server, $package);
        $data = $this->validated($request, $server, $package);
        if ($data['slug'] !== $package->slug && $this->inUse($server, $package)) {
            return $this->done($server, __('Services use this package, so its short name cannot change.'), 'error');
        }
        $package->update($data);

        return $this->done($server, __('Package saved. Running servers get it when their plan changes.'));
    }

    public function destroy(Server $server, ServerPackage $package): RedirectResponse
    {
        $this->mustBelong($server, $package);
        if ($this->inUse($server, $package)) {
            return $this->done($server, __('Services use this package, so it cannot be removed.'), 'error');
        }
        $package->delete();

        return $this->done($server, __('Package removed. Plans that sold it are no longer for sale on this server.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Server $server, ?ServerPackage $package): array
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('server_packages')->where('server_id', $server->id)->ignore($package?->id)],
            'name' => ['required', 'string', 'max:255'],
            'cpu_cores' => ['required', 'integer', 'min:1', 'max:256'],
            'memory_mb' => ['required', 'integer', 'min:256', 'max:4194304'],
            'disk_gb' => ['required', 'integer', 'min:1', 'max:65536'],
            // 0 is unlimited, as on dPanel. Proxmox does not count it: it is what the plan promises.
            'bandwidth_gb' => ['required', 'integer', 'min:0', 'max:4294967'],
        ], ['slug.regex' => __('Use small letters, digits and dashes, such as vps-2gb.')]);

        return [
            ...collect($data)->only(['slug', 'name', 'cpu_cores', 'memory_mb', 'bandwidth_gb'])->all(),
            'storage_mb' => $data['disk_gb'] * 1024,
            'websites' => 0,
            'databases' => 0,
            'mailboxes' => 0,
        ];
    }

    private function inUse(Server $server, ServerPackage $package): bool
    {
        return $server->services()->where('package_slug', $package->slug)->where(Service::onServer(...))->exists();
    }

    private function mustBelong(Server $server, ServerPackage $package): void
    {
        abort_unless($server->isProxmox() && $package->server_id === $server->id, 404);
    }

    private function done(Server $server, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.servers.show', $server);
    }
}
