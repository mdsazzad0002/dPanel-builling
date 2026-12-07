<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Support\Currencies;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Each amount is for one year, without tax. Stored in the main currency; `in`
 * gives it in another.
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

    /** Null when the shop has no rate for it. */
    public function in(Currency $currency): ?self
    {
        $register = Currencies::convert($this->register, $currency);
        $renew = Currencies::convert($this->renew, $currency);

        return $this->currency !== Currencies::main() || $register === null || $renew === null ? null : new self([
            'currency' => $currency, 'register' => $register, 'renew' => $renew,
            'transfer' => $this->transfer === null ? null : Currencies::convert($this->transfer, $currency),
        ]);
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
