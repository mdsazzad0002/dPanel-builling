<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Support\Currencies;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Stored in the main currency; `in` gives it in another.
 *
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

    /** Null when the shop has no rate for it. */
    public function in(Currency $currency): ?self
    {
        $amount = Currencies::convert($this->amount, $currency);
        $setupFee = Currencies::convert($this->setup_fee, $currency);

        return $this->currency !== Currencies::main() || $amount === null || $setupFee === null
            ? null
            : new self(['currency' => $currency, 'cycle' => $this->cycle, 'amount' => $amount, 'setup_fee' => $setupFee]);
    }
}
