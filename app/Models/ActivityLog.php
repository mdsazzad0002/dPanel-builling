<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who did what, when and from where: logins, and every change by the staff.
 * Never what was filled in, because that can hold secrets.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $impersonator_id
 * @property string $action the name of the route, or `login` and `login.failed`
 * @property string|null $subject
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read User|null $impersonator
 */
#[Fillable(['user_id', 'impersonator_id', 'action', 'subject', 'ip'])]
class ActivityLog extends Model
{
    use MassPrunable;

    public const KEEP_DAYS = 365;

    public const UPDATED_AT = null;

    public static function record(?User $user, string $action, ?string $subject = null, ?int $impersonator = null): void
    {
        self::query()->create([
            'user_id' => $user?->id,
            'impersonator_id' => $impersonator,
            'action' => mb_substr($action, 0, 100),
            'subject' => $subject === null ? null : mb_substr($subject, 0, 255),
            'ip' => request()->ip(),
        ]);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }
}
