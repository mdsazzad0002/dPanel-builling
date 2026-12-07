<?php

namespace App\Concerns;

use App\Models\Ticket;
use App\Models\TicketReply;

trait PresentsTickets
{
    protected const MESSAGE = ['required', 'string', 'max:10000'];

    /** @return array<string, mixed> */
    protected function ticketRow(Ticket $ticket): array
    {
        return [
            ...$ticket->only(['id', 'subject', 'status']),
            'created_at' => $ticket->created_at->toIso8601String(),
            'last_reply_at' => $ticket->last_reply_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> the oldest first */
    protected function ticketReplies(Ticket $ticket): array
    {
        return array_values($ticket->replies()->with('user')->oldest('id')->get()->map(fn (TicketReply $reply) => [
            ...$reply->only(['id', 'is_staff', 'message']),
            'by' => $reply->user->name ?? 'Removed',
            'created_at' => $reply->created_at->toIso8601String(),
        ])->all());
    }
}
