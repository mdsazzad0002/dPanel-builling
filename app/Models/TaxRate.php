<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The tax for customers in one country. All others pay the one from the settings.
 *
 * @property string $country ISO 3166-1 alpha-2
 * @property string|null $name
 * @property int $rate hundredths of a percent; 0 is no tax
 */
#[Fillable(['country', 'name', 'rate'])]
class TaxRate extends Model
{
    protected $primaryKey = 'country';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rate' => 'integer'];
    }

    /** @return array{name: string, rate: int} */
    public static function in(?string $country): array
    {
        $own = $country === null ? null : self::query()->whereKey($country)->first();

        return $own !== null
            ? ['name' => $own->name ?? (string) Setting::read('tax_name', 'Tax'), 'rate' => $own->rate]
            : ['name' => (string) Setting::read('tax_name', 'Tax'), 'rate' => Money::toMinor((string) Setting::read('tax_rate', '0'))];
    }
}
