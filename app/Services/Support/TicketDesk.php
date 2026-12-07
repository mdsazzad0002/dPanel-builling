<?php

namespace App\Services\Support;

use App\Enums\TicketStatus;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAnswered;
use App\Notifications\TicketNeedsAnswer;
use App\Support\StaffAlert;
use Illuminate\Support\Facades\DB;

/** Opens, answers and closes tickets, and tells the other side. */
class TicketDesk
{
    /** @param Service|null $service of the same customer */
    public function open(User $customer, string $subject, string $message, ?Service $service = null): Ticket
    {
        $ticket = DB::transaction(function () use ($customer, $subject, $message, $service): Ticket {
            $ticket = $customer->tickets()->create([
                'service_id' => $service?->id, 'subject' => $subject, 'status' => TicketStatus::Open, 'last_reply_at' => now(),
            ]);
            $ticket->replies()->create(['user_id' => $customer->id, 'is_staff' => false, 'message' => $message]);

            return $ticket;
        });
        $this->tellStaff($ticket);

        return $ticket;
    }

    /** Also opens a closed ticket again. */
    public function replyAsCustomer(Ticket $ticket, string $message): void
    {
        $this->reply($ticket, $ticket->user, false, $message, TicketStatus::Open);
        $this->tellStaff($ticket);
    }

    public function replyAsStaff(Ticket $ticket, User $staff, string $message, bool $close = false): void
    {
        $this->reply($ticket, $staff, true, $message, $close ? TicketStatus::Closed : TicketStatus::Answered);
        // Who answers first keeps it, until someone gives it to another.
        Ticket::query()->whereKey($ticket->id)->whereNull('assigned_to')->update(['assigned_to' => $staff->id]);
        $ticket->user->notify(new TicketAnswered($ticket));
    }

    public function close(Ticket $ticket): void
    {
        $ticket->update(['status' => TicketStatus::Closed]);
    }

    private function reply(Ticket $ticket, User $by, bool $isStaff, string $message, TicketStatus $status): void
    {
        DB::transaction(function () use ($ticket, $by, $isStaff, $message, $status): void {
            $ticket->replies()->create(['user_id' => $by->id, 'is_staff' => $isStaff, 'message' => $message]);
            $ticket->update(['status' => $status, 'last_reply_at' => now()]);
        });
    }

    private function tellStaff(Ticket $ticket): void
    {
        $assignee = $ticket->assignee;
        if ($assignee !== null && $assignee->isStaff()) {
            $assignee->notify(new TicketNeedsAnswer($ticket));
        } else {
            StaffAlert::send(new TicketNeedsAnswer($ticket));
        }
    }
}
