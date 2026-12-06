<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * What an administrator set for one payment gateway.
 *
 * @property string $key
 * @property bool $is_enabled
 * @property bool $is_sandbox
 * @property list<string>|null $currencies
 * @property array<string, string|null>|null $config encrypted
 */
#[Fillable(['key', 'is_enabled', 'is_sandbox', 'currencies', 'config'])]
#[Hidden(['config'])]
class GatewaySetting extends Model
{
    protected $table = 'payment_gateways';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var array<string, mixed> */
    protected $attributes = ['is_enabled' => false, 'is_sandbox' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_sandbox' => 'boolean',
            'currencies' => 'array',
            'config' => 'encrypted:array',
        ];
    }

    public function value(string $name): string
    {
        return (string) ($this->config[$name] ?? '');
    }
}
