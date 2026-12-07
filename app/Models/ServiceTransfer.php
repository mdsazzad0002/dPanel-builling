<?php

namespace App\Models;

use App\Enums\TransferStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hosting on its way from one dPanel server to another. Only
 * App\Services\Provisioning\ServiceMover changes it.
 *
 * A site is one thing to copy: a website, the DNS records or the mail of a
 * domain. Moves from before DNS and mail were copied have no kind.
 *
 * @phpstan-type Site array{kind?: 'website'|'dns'|'mail', domain: string, type: string, parent_domain: string|null, php_version: string|null, manage_dns: bool, status: 'waiting'|'packing'|'copying'|'importing'|'done'|'skipped', note: string|null, export_id?: string, upload_id?: string, total?: int, next?: int, completed_at?: int|null, since?: int}
 *
 * @property int $id
 * @property int $service_id
 * @property int $user_id
 * @property int|null $from_server_id
 * @property int|null $to_server_id
 * @property int|null $started_by
 * @property TransferStatus $status
 * @property string $package_slug
 * @property int|null $panel_user_id
 * @property string|null $panel_email
 * @property list<Site>|null $sites
 * @property string|null $error
 * @property int|null $extra_server_id
 * @property CarbonImmutable|null $delete_after
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Service $service
 * @property-read User $user
 * @property-read Server|null $fromServer
 * @property-read Server|null $toServer
 * @property-read Server|null $extraServer
 */
#[Fillable(['user_id', 'from_server_id', 'to_server_id', 'started_by', 'status', 'package_slug', 'panel_user_id', 'panel_email', 'sites', 'error', 'extra_server_id', 'delete_after', 'finished_at'])]
class ServiceTransfer extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'panel_user_id' => 'integer',
            'sites' => 'array',
            'delete_after' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Server, $this> */
    public function fromServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'from_server_id');
    }

    /** @return BelongsTo<Server, $this> */
    public function toServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'to_server_id');
    }

    /** @return BelongsTo<Server, $this> */
    public function extraServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'extra_server_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, TransferStatus::open(), true);
    }

    /** It is over, but the account that is not used any more could not be closed. */
    public function hasAccountToClose(): bool
    {
        return ! $this->isOpen() && $this->extra_server_id !== null && $this->delete_after === null;
    }

    /** @param Builder<covariant self>|HasMany<self, Service> $query */
    public static function open(Builder|HasMany $query): void
    {
        $query->whereIn('status', TransferStatus::open());
    }

    /** @param Builder<covariant self>|HasMany<self, Service> $query */
    public static function withAccountToClose(Builder|HasMany $query): void
    {
        $query->whereNotIn('status', TransferStatus::open())->whereNotNull('extra_server_id')->whereNull('delete_after');
    }

    /**
     * Waits for the staff.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function needingAttention(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereIn('status', [TransferStatus::Failed, TransferStatus::Review])
            ->orWhere(fn (Builder $query) => self::withAccountToClose($query)));
    }

    /**
     * Those with a second account that still exists, on `extra_server_id`.
     *
     * @return Builder<self>
     */
    public static function holdingPlace(): Builder
    {
        return self::query()->whereNotNull('extra_server_id')
            ->where(fn (Builder $query) => $query->whereNull('delete_after')->orWhere('delete_after', '>', now()->subDays(Service::PURGE_DAYS)));
    }
}
