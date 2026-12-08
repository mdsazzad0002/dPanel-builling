<?php

namespace App\Services\Billing;

use App\Enums\ServerStatus;
use App\Enums\ServerType;
use App\Enums\ServiceStatus;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Finds the server for a new order before anyone pays. dPanel allows one
 * account per email on a server, so a customer never gets the same one twice.
 * A Proxmox server needs a free address in its pool for every new VPS.
 */
class ServerPicker
{
    /** Call it in a transaction: the rows stay locked until the order is saved. */
    public function pick(Plan $plan, User $user): Server
    {
        // Two orders at the same moment wait for each other.
        User::query()->whereKey($user->id)->lockForUpdate()->first();
        if (! $plan->isVps() && $this->hasHosting($user)) {
            throw new BillingException(__('You already have hosting, or an order for it that is not paid. Each customer has one hosting package: upgrade it, or cancel the order first. Others can help with your websites through Shared access in the control panel.'));
        }
        $servers = $plan->servers()->where('is_active', true)->where('status', '!=', ServerStatus::Down)
            ->whereHas('packages', fn (Builder $query) => $query->where('slug', $plan->package_slug))
            ->orderBy('servers.id')->lockForUpdate()->get();

        $accounts = $this->accounts($servers);
        $own = $this->serversOf($user);

        $withRoom = $servers->filter(fn (Server $server) => ($server->max_accounts === null || $accounts[$server->id] < $server->max_accounts)
            && (! $server->isProxmox() || $this->freeAddresses($server) > 0));
        $server = $withRoom->reject(fn (Server $server) => ! $server->isProxmox() && $own->contains($server->id))
            ->sortBy(fn (Server $server) => $accounts[$server->id])->first();

        return $server ?? throw new BillingException($withRoom->isEmpty()
            ? __('This plan is sold out right now. Please try again later.')
            : __('You already have hosting, or an unpaid order, on the server of this plan. Pay or cancel that order first, upgrade the hosting you have, or contact us to get closed hosting back.'));
    }

    /** One person has one hosting package, on whatever server. Closed hosting and virtual servers do not count. */
    public function hasHosting(User $user, ?Service $except = null): bool
    {
        $onDpanel = fn (Builder $query) => $query->where('type', ServerType::Dpanel);

        return Service::query()->where('user_id', $user->id)->where('status', '!=', ServiceStatus::Terminated)->whereHas('server', $onDpanel)
            ->when($except, fn (Builder $query, Service $service) => $query->whereKeyNot($service->id))->exists()
            || OrderItem::holdingPlace()->whereNull('service_id')->whereHas('server', $onDpanel)
                ->whereHas('order', fn (Builder $query) => $query->where('user_id', $user->id))->exists();
    }

    /**
     * Where the customer has an account, or an order that will make one. Also
     * the second account of hosting that moves, until dPanel has deleted it.
     *
     * @return Collection<int, int> server IDs
     */
    public function serversOf(User $user, ?Service $except = null): Collection
    {
        $orders = OrderItem::holdingPlace()->where(fn (Builder $query) => $query
            ->whereHas('service', fn (Builder $query) => $query->where('user_id', $user->id))
            // Hosting can belong to somebody else than who ordered it.
            ->orWhere(fn (Builder $query) => $query->whereNull('service_id')->whereHas('order', fn (Builder $query) => $query->where('user_id', $user->id))))
            ->when($except, fn (Builder $query, Service $service) => $query->where(fn (Builder $query) => $query->whereNull('service_id')->orWhere('service_id', '!=', $service->id)));
        $extra = ServiceTransfer::holdingPlace()->where('user_id', $user->id)
            ->when($except, fn (Builder $query, Service $service) => $query->where('service_id', '!=', $service->id));

        $imported = Service::withoutOrder()->where('user_id', $user->id)
            ->when($except, fn (Builder $query, Service $service) => $query->whereKeyNot($service->id));

        return $orders->pluck('server_id')->merge($extra->pluck('extra_server_id'))->merge($imported->pluck('server_id'))->filter()->unique()->values();
    }

    public function hasRoom(Server $server): bool
    {
        return $server->max_accounts === null || $this->accounts(new EloquentCollection([$server]))[$server->id] < $server->max_accounts;
    }

    /**
     * @param  EloquentCollection<int, Server>  $servers
     * @return array<int, int> how many accounts there are, or will be, by server ID
     */
    private function accounts(EloquentCollection $servers): array
    {
        $ids = $servers->modelKeys();
        $orders = OrderItem::holdingPlace()->whereIn('server_id', $ids)->selectRaw('server_id, count(*) as total')->groupBy('server_id')->pluck('total', 'server_id');
        $extra = ServiceTransfer::holdingPlace()->whereIn('extra_server_id', $ids)->selectRaw('extra_server_id, count(*) as total')->groupBy('extra_server_id')->pluck('total', 'extra_server_id');

        $imported = Service::withoutOrder()->whereIn('server_id', $ids)->selectRaw('server_id, count(*) as total')->groupBy('server_id')->pluck('total', 'server_id');

        return $servers->mapWithKeys(fn (Server $server) => [$server->id => (int) $orders->get($server->id, 0) + (int) $extra->get($server->id, 0) + (int) $imported->get($server->id, 0)])->all();
    }

    /** Addresses not taken, and not promised to an order that has no VPS yet. */
    private function freeAddresses(Server $server): int
    {
        $free = $server->ipAddresses()->whereNull('service_id')->count();
        $waiting = OrderItem::holdingPlace()->where('server_id', $server->id)
            ->where(fn (Builder $query) => $query->whereNull('service_id')->orWhereDoesntHave('service.ipAddress'))->count();

        return $free - $waiting;
    }
}
