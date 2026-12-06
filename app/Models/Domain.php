<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\DomainStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's domain. Only App\Services\Domains\DomainManager changes it.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $tld_id
 * @property string $name
 * @property string|null $claim the name, while this customer has it
 * @property string $registrar
 * @property DomainStatus $status
 * @property Currency $currency what renewals are paid in
 * @property list<string>|null $nameservers
 * @property bool|null $is_locked null when we do not know
 * @property bool $auto_renew an invoice comes by itself before it expires
 * @property CarbonImmutable|null $registered_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read Tld|null $tld
 */
#[Fillable(['tld_id', 'name', 'claim', 'registrar', 'status', 'currency', 'nameservers', 'is_locked', 'auto_renew', 'registered_at', 'expires_at', 'synced_at'])]
class Domain extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DomainStatus::class,
            'currency' => Currency::class,
            'nameservers' => 'array',
            'is_locked' => 'boolean',
            'auto_renew' => 'boolean',
            'registered_at' => 'datetime',
            'expires_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tld, $this> */
    public function tld(): BelongsTo
    {
        return $this->belongsTo(Tld::class);
    }

    /** @return HasMany<DomainOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(DomainOrder::class);
    }

    /** @return HasMany<DomainEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(DomainEvent::class);
    }

    /**
     * Something in it was paid for and waits for the staff.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function needingAttention(Builder $query): void
    {
        $query->where('status', '!=', DomainStatus::Closed)->whereHas('orders', DomainOrder::withProblem(...));
    }
}
