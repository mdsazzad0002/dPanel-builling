<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * What an administrator set for one domain registrar.
 *
 * @property string $key
 * @property bool $is_enabled
 * @property bool $is_sandbox
 * @property array<string, string|null>|null $config encrypted
 */
#[Fillable(['key', 'is_enabled', 'is_sandbox', 'config'])]
#[Hidden(['config'])]
class RegistrarSetting extends Model
{
    protected $table = 'registrars';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var array<string, mixed> */
    protected $attributes = ['is_enabled' => false, 'is_sandbox' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_sandbox' => 'boolean', 'config' => 'encrypted:array'];
    }

    public function value(string $name): string
    {
        return (string) ($this->config[$name] ?? '');
    }
}
