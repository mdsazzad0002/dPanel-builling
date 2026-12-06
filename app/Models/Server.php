<?php

namespace App\Models;

use App\Enums\ServerStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A dPanel server that hosts customer accounts.
 *
 * @property int $id
 * @property string $name
 * @property string $url
 * @property string $client_id
 * @property string $secret
 * @property string|null $api_token
 * @property bool $verify_tls
 * @property bool $is_active
 * @property int|null $max_accounts
 * @property ServerStatus $status
 * @property ServerStatus|null $pending_status
 * @property int $pending_count
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $packages_synced_at
 * @property-read ServerCheck|null $latestCheck
 * @property-read Collection<int, ServerPackage> $packages
 */
#[Fillable(['name', 'url', 'client_id', 'secret', 'api_token', 'verify_tls', 'is_active', 'max_accounts'])]
#[Hidden(['secret', 'api_token'])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'unknown',
        'pending_count' => 0,
        'verify_tls' => true,
        'is_active' => true,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'api_token' => 'encrypted',
            'verify_tls' => 'boolean',
            'is_active' => 'boolean',
            'max_accounts' => 'integer',
            'status' => ServerStatus::class,
            'pending_status' => ServerStatus::class,
            'pending_count' => 'integer',
            'status_changed_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'packages_synced_at' => 'datetime',
        ];
    }

    /** @return HasMany<ServerCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(ServerCheck::class);
    }

    /** @return HasMany<ServerPackage, $this> */
    public function packages(): HasMany
    {
        return $this->hasMany(ServerPackage::class)->orderBy('name');
    }

    /** @return HasOne<ServerCheck, $this> */
    public function latestCheck(): HasOne
    {
        return $this->hasOne(ServerCheck::class)->latestOfMany();
    }
}
