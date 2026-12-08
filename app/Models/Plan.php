<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\PlanCategory;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * What a customer buys: a package, its prices, and the servers it may go on.
 * With `own_limits` the package is ours: its limits are set here and sent to
 * the dPanel servers. Otherwise it was made on the server.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string $package_slug
 * @property array<string, int|bool>|null $own_limits
 * @property array{role: string, permissions: list<string>}|null $access with own limits: the kind of account and the most it may do
 * @property PlanCategory $category
 * @property list<string>|null $features
 * @property bool $is_public
 * @property bool $is_featured
 * @property int $sort_order
 * @property-read Collection<int, PlanPrice> $prices
 * @property-read Collection<int, Server> $servers
 */
#[Fillable(['name', 'description', 'package_slug', 'own_limits', 'access', 'category', 'features', 'is_public', 'is_featured', 'sort_order'])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['category' => PlanCategory::class, 'features' => 'array', 'own_limits' => 'array', 'access' => 'array', 'is_public' => 'boolean', 'is_featured' => 'boolean', 'sort_order' => 'integer'];
    }

    /** dPanel knows our packages by this prefix and does not let anyone edit them there. */
    public static function newPackageSlug(): string
    {
        return 'billing_'.Str::lower(Str::random(12));
    }

    /** @return HasMany<PlanPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    /**
     * The shortest cycle first. Empty when the shop has no rate for the currency.
     *
     * @return \Illuminate\Support\Collection<int, PlanPrice>
     */
    public function pricesIn(Currency $currency): \Illuminate\Support\Collection
    {
        return $this->prices->toBase()->map(fn (PlanPrice $price) => $price->in($currency))->filter()
            ->sortBy(fn (PlanPrice $price) => $price->cycle->months())->values();
    }

    public function priceIn(Currency $currency, ?BillingCycle $cycle): ?PlanPrice
    {
        return $this->pricesIn($currency)->first(fn (PlanPrice $price) => $price->cycle === $cycle);
    }

    /** @return BelongsToMany<Server, $this> */
    public function servers(): BelongsToMany
    {
        return $this->belongsToMany(Server::class);
    }

    /**
     * Its package on each active server that still has it. Needs `servers.packages`.
     *
     * @return \Illuminate\Support\Collection<int, ServerPackage>
     */
    public function availablePackages(): \Illuminate\Support\Collection
    {
        return $this->servers->where('is_active', true)
            ->map(fn (Server $server) => $server->packages->firstWhere('slug', $this->package_slug))
            ->filter()->values()->toBase();
    }

    /**
     * What every one of its servers gives, so the store never promises more
     * than the customer gets. Null when no server can host it.
     *
     * @return array{storage_mb: int, websites: int, databases: int, mailboxes: int, bandwidth_gb: int, cpu_cores: int|null, memory_mb: int|null}|null
     */
    public function limits(): ?array
    {
        $packages = $this->availablePackages();
        if ($packages->isEmpty()) {
            return null;
        }

        return [
            'storage_mb' => (int) $packages->min('storage_mb'),
            'websites' => (int) $packages->min('websites'),
            'databases' => (int) $packages->min('databases'),
            'mailboxes' => (int) $packages->min('mailboxes'),
            // 0 is unlimited, so it only counts when no server has a limit.
            'bandwidth_gb' => (int) $packages->where('bandwidth_gb', '>', 0)->min('bandwidth_gb'),
            // Only for a VPS.
            'cpu_cores' => $packages->whereNotNull('cpu_cores')->min('cpu_cores'),
            'memory_mb' => $packages->whereNotNull('memory_mb')->min('memory_mb'),
        ];
    }

    /** A server can make it now: a package, and for a VPS a system to install. Needs `servers.packages`. */
    public function canBeMade(): bool
    {
        return $this->limits() !== null && (! $this->isVps() || $this->operatingSystems() !== []);
    }

    /** It is sold on Proxmox servers. Needs `servers`. */
    public function isVps(): bool
    {
        return $this->servers->contains(fn (Server $server) => $server->isProxmox());
    }

    /**
     * The operating systems that every active server of the plan has, by key.
     * Needs `servers`.
     *
     * @return array<string, string> name by key
     */
    public function operatingSystems(): array
    {
        $servers = $this->servers->where('is_active', true)->filter(fn (Server $server) => $server->isProxmox());
        if ($servers->isEmpty()) {
            return [];
        }
        $names = array_map(fn (array $template) => $template['name'], $servers->first()->templates());
        foreach ($servers->skip(1) as $server) {
            $names = array_intersect_key($names, $server->templates());
        }

        return $names;
    }
}
