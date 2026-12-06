<?php

namespace App\Models;

use App\Enums\DomainAction;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A registration, transfer or renewal that a customer ordered.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $domain_id made when the order is paid
 * @property int|null $tld_id
 * @property DomainAction $action
 * @property string $name
 * @property string $registrar
 * @property int $years
 * @property int $amount for all years, without tax
 * @property list<string>|null $nameservers
 * @property array<string, string|null>|null $contact the owner; encrypted
 * @property string|null $auth_code for a transfer; encrypted, and removed when it is done
 * @property CarbonImmutable|null $started_at the registrar may have been asked
 * @property CarbonImmutable|null $expires_before the end date before a renewal
 * @property CarbonImmutable|null $fulfilled_at
 * @property string|null $error why it waits for the staff
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 * @property-read Domain|null $domain
 */
#[Fillable(['domain_id', 'tld_id', 'action', 'name', 'registrar', 'years', 'amount', 'nameservers', 'contact', 'auth_code', 'started_at', 'expires_before', 'fulfilled_at', 'error'])]
#[Hidden(['contact', 'auth_code'])]
class DomainOrder extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'action' => DomainAction::class,
            'years' => 'integer',
            'amount' => 'integer',
            'nameservers' => 'array',
            'contact' => 'encrypted:array',
            'auth_code' => 'encrypted',
            'started_at' => 'datetime',
            'expires_before' => 'datetime',
            'fulfilled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Domain, $this> */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    /**
     * Waits for its payment, or is paid and not done yet.
     *
     * @param  Builder<covariant self>|HasMany<self, Domain>  $query
     */
    public static function open(Builder|HasMany $query): void
    {
        $query->whereNull('fulfilled_at')->whereHas('order', fn (Builder $query) => $query->where('status', '!=', OrderStatus::Cancelled));
    }

    /**
     * Paid for, and waits for the staff.
     *
     * @param  Builder<covariant self>|HasMany<self, Domain>  $query
     */
    public static function withProblem(Builder|HasMany $query): void
    {
        $query->whereNotNull('error')->whereNull('fulfilled_at')->whereHas('order', fn (Builder $query) => $query->where('status', OrderStatus::Paid));
    }
}
