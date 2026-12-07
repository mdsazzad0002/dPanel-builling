<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A domain ending that is for sale, and where it is registered.
 *
 * @property int $id
 * @property string $name without the first dot: com, com.bd
 * @property string $registrar key of App\Services\Domains\Registrar
 * @property int $max_years
 * @property bool $is_active
 * @property int $sort_order
 * @property-read Collection<int, TldPrice> $prices
 */
#[Fillable(['name', 'registrar', 'max_years', 'is_active', 'sort_order'])]
class Tld extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['max_years' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return HasMany<TldPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(TldPrice::class);
    }

    public function priceIn(Currency $currency): ?TldPrice
    {
        return $this->prices->toBase()->map(fn (TldPrice $price) => $price->in($currency))->filter()->first();
    }
}
