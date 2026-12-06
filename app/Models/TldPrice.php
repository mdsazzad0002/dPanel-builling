<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\DomainAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Each amount is for one year, without tax.
 *
 * @property int $id
 * @property int $tld_id
 * @property Currency $currency
 * @property int $register
 * @property int $renew
 * @property int|null $transfer null when transfers are not sold
 */
#[Fillable(['currency', 'register', 'renew', 'transfer'])]
class TldPrice extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['currency' => Currency::class, 'register' => 'integer', 'renew' => 'integer', 'transfer' => 'integer'];
    }

    public function for(DomainAction $action): ?int
    {
        return match ($action) {
            DomainAction::Register => $this->register,
            DomainAction::Renew => $this->renew,
            DomainAction::Transfer => $this->transfer,
        };
    }
}
