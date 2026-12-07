<?php

namespace App\Models;

use App\Enums\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One change of what a customer has with us. Only App\Services\Billing\CreditLedger adds them.
 *
 * @property int $id
 * @property int $user_id
 * @property Currency $currency
 * @property int $amount below zero when it was used
 * @property string $reason
 * @property int|null $payment_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['currency', 'amount', 'reason', 'payment_id', 'created_by'])]
class Credit extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['currency' => Currency::class, 'amount' => 'integer'];
    }
}
