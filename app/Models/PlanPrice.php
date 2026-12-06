<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $plan_id
 * @property Currency $currency
 * @property BillingCycle $cycle
 * @property int $amount in paisa or cents, for the whole cycle
 * @property int $setup_fee in paisa or cents, once
 */
#[Fillable(['currency', 'cycle', 'amount', 'setup_fee'])]
class PlanPrice extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'cycle' => BillingCycle::class,
            'amount' => 'integer',
            'setup_fee' => 'integer',
        ];
    }
}
