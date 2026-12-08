<?php

namespace App\Models;

use App\Enums\ServerStatus;
use App\Enums\ServerType;
use App\Enums\ServiceStatus;
use App\Enums\TransferStatus;
use App\Services\Provisioning\DpanelProvisioner;
use App\Services\Provisioning\Provisioner;
use App\Services\Provisioning\ProxmoxProvisioner;
use Carbon\CarbonImmutable;
use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A server that hosts customers: dPanel for hosting accounts, Proxmox VE for
 * virtual servers. On Proxmox `client_id` is the API token ID
 * (user@realm!name) and `secret` its value.
 *
 * @property int $id
 * @property string $name
 * @property ServerType $type
 * @property string $url
 * @property string $client_id
 * @property string $secret
 * @property array{node?: string, storage?: string, disk?: string, nameservers?: string, templates?: list<array{key: string, name: string, vmid: int}>}|null $config
 * @property string|null $api_token
 * @property bool $verify_tls
 * @property bool $is_active
 * @property int|null $max_accounts
 * @property ServerStatus $status
 * @property ServerStatus|null $pending_status
 * @property int $pending_count
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $packages_synced_at
 * @property-read ServerCheck|null $latestCheck
 * @property-read Collection<int, ServerPackage> $packages
 * @property-read Collection<int, IpAddress> $ipAddresses
 */
#[Fillable(['name', 'type', 'url', 'client_id', 'secret', 'api_token', 'config', 'verify_tls', 'is_active', 'max_accounts'])]
#[Hidden(['secret', 'api_token'])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'type' => 'dpanel',
        'status' => 'unknown',
        'pending_count' => 0,
        'verify_tls' => true,
        'is_active' => true,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ServerType::class,
            'config' => 'array',
            'secret' => 'encrypted',
            'api_token' => 'encrypted',
            'verify_tls' => 'boolean',
            'is_active' => 'boolean',
            'max_accounts' => 'integer',
            'status' => ServerStatus::class,
            'pending_status' => ServerStatus::class,
            'pending_count' => 'integer',
            'status_changed_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'packages_synced_at' => 'datetime',
        ];
    }

    /** @return HasMany<ServerCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(ServerCheck::class);
    }

    /** @return HasMany<ServerPackage, $this> */
    public function packages(): HasMany
    {
        return $this->hasMany(ServerPackage::class)->orderBy('name');
    }

    /** @return BelongsToMany<Plan, $this> that are sold on it */
    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return HasMany<IpAddress, $this> */
    public function ipAddresses(): HasMany
    {
        return $this->hasMany(IpAddress::class)->orderBy('id');
    }

    /** @return HasMany<ServerKeptItem, $this> */
    public function keptItems(): HasMany
    {
        return $this->hasMany(ServerKeptItem::class);
    }

    /** Customers have hosting or open orders here, or hosting is on its way to or from it. */
    public function isInUse(): bool
    {
        return $this->services()->where('status', '!=', ServiceStatus::Terminated)->exists()
            || OrderItem::holdingPlace()->where('server_id', $this->id)->whereNull('service_id')->exists()
            || ServiceTransfer::query()->tap(ServiceTransfer::open(...))
                ->where(fn (Builder $query) => $query->where('from_server_id', $this->id)->orWhere('to_server_id', $this->id))->exists();
    }

    /** Accounts nobody uses, but that still exist on the server: closed ones, and those that moved away. */
    public function closedAccounts(): int
    {
        return $this->services()->where('status', ServiceStatus::Terminated)->where(fn (Builder $query) => $query->where(Service::onServer(...))->orWhereNotNull('vm_id'))->count()
            + ServiceTransfer::holdingPlace()->whereNotIn('status', TransferStatus::open())->where('extra_server_id', $this->id)->count();
    }

    public function provisioner(): Provisioner
    {
        return match ($this->type) {
            ServerType::Dpanel => new DpanelProvisioner($this),
            ServerType::Proxmox => new ProxmoxProvisioner($this),
        };
    }

    public function isProxmox(): bool
    {
        return $this->type === ServerType::Proxmox;
    }

    /**
     * The operating systems customers can choose, by key.
     *
     * @return array<string, array{key: string, name: string, vmid: int}>
     */
    public function templates(): array
    {
        return array_column($this->config['templates'] ?? [], null, 'key');
    }

    /** @return HasOne<ServerCheck, $this> */
    public function latestCheck(): HasOne
    {
        return $this->hasOne(ServerCheck::class)->latestOfMany();
    }
}
