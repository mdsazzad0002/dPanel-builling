<?php

namespace App\Models;

use App\Enums\ServerStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $server_id
 * @property ServerStatus $status
 * @property int|null $response_ms
 * @property array<string, mixed>|null $metrics
 * @property list<string>|null $problems
 * @property CarbonImmutable $created_at
 */
#[Fillable(['status', 'response_ms', 'metrics', 'problems'])]
class ServerCheck extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ServerStatus::class,
            'response_ms' => 'integer',
            'metrics' => 'array',
            'problems' => 'array',
        ];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays((int) config('billing.monitoring.keep_days')));
    }
}
