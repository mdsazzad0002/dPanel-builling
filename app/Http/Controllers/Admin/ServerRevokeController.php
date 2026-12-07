<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsServices;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceMover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Takes a server out of use: no new orders, its hosting to other servers, then its credentials are deleted. */
class ServerRevokeController extends Controller
{
    use PresentsServices;

    public function __construct(private readonly ServiceMover $mover) {}

    public function show(Server $server): Response
    {
        $services = $server->services()->where('status', '!=', ServiceStatus::Terminated)
            ->with(['user', 'transfers' => fn ($query) => $query->tap(ServiceTransfer::open(...))])->orderBy('id')->get();

        return Inertia::render('admin/servers/Revoke', [
            'server' => [...$server->only(['id', 'name', 'is_active']), 'type' => $server->type->value],
            'services' => $services->map(fn (Service $service) => [
                ...$this->serviceRow($service),
                'customer' => $service->user->only(['name', 'email']),
                'transfer' => $service->transfers->first()?->status->value,
            ]),
            'movable' => $services->filter($this->isMovable(...))->count(),
            'targets' => $this->mover->targets($server)->map->only(['id', 'name'])->values(),
            'open_orders' => OrderItem::holdingPlace()->where('server_id', $server->id)->whereNull('service_id')->count(),
            'arriving' => ServiceTransfer::query()->tap(ServiceTransfer::open(...))->where('to_server_id', $server->id)->count(),
            'closed' => $server->closedAccounts(),
            'can_remove' => ! $server->isInUse(),
        ]);
    }

    /** No new orders from now on. */
    public function store(Server $server): RedirectResponse
    {
        $server->update(['is_active' => false]);

        return $this->done($server, __('This server gets no new orders any more.'));
    }

    public function move(Request $request, Server $server): RedirectResponse
    {
        $data = $request->validate(['server_id' => ['required', 'integer', 'exists:servers,id']]);
        $to = Server::query()->findOrFail((int) $data['server_id']);
        if ($server->is_active) {
            throw ValidationException::withMessages(['server_id' => __('Stop new orders on this server first.')]);
        }
        try {
            $this->mover->check($server, $to);
        } catch (BillingException|ProvisioningException $e) {
            throw ValidationException::withMessages(['server_id' => $e->getMessage()]);
        }

        $started = 0;
        $problems = [];
        foreach ($server->services()->where('status', ServiceStatus::Active)->with(['user', 'transfers'])->orderBy('id')->get()->filter($this->isMovable(...)) as $service) {
            try {
                $this->mover->start($service, $to, $request->user());
                $started++;
            } catch (BillingException|ProvisioningException $e) {
                $problems[] = "{$service->plan_name}, {$service->user->email}: {$e->getMessage()}";
            }
        }
        // The others go on.
        Inertia::flash('problems', $problems);

        return $this->done($server, trans_choice('{0} No hosting could be moved.|{1} :count hosting account is being copied.|[2,*] :count hosting accounts are being copied.', $started), $problems === [] && $started > 0 ? 'success' : 'warning');
    }

    private function isMovable(Service $service): bool
    {
        return $service->status === ServiceStatus::Active && ! $service->isVps()
            && ! $service->transfers->contains(fn (ServiceTransfer $transfer) => $transfer->isOpen());
    }

    private function done(Server $server, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.servers.revoke.show', $server);
    }
}
