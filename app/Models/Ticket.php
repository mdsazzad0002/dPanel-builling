<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question of a customer. Only App\Services\Support\TicketDesk changes its status.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $service_id
 * @property int|null $assigned_to
 * @property string $subject
 * @property TicketStatus $status
 * @property CarbonImmutable|null $last_reply_at
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read User|null $assignee
 * @property-read Service|null $service
 * @property-read Collection<int, TicketReply> $replies
 */
#[Fillable(['service_id', 'assigned_to', 'subject', 'status', 'last_reply_at'])]
class Ticket extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => TicketStatus::class, 'last_reply_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<TicketReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class);
    }
}
