<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A currency next to the main one. Read it through App\Support\Currencies.
 *
 * @property string $code
 * @property string $rate what one of it is worth in the main currency
 * @property bool $is_active visitors can choose it; what is sold in it goes on when it is off
 */
#[Fillable(['code', 'rate', 'is_active'])]
class CurrencyRate extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rate' => 'decimal:12', 'is_active' => 'boolean'];
    }
}
