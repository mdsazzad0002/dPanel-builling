<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsTickets;
use App\Concerns\ReadsListQuery;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Support\TicketDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Also open to the role `staff`, so it shows nothing about money or servers. */
class TicketController extends Controller
{
    use PresentsTickets, ReadsListQuery;

    private const FILTERS = ['open', 'mine', 'answered', 'closed'];

    public function __construct(private readonly TicketDesk $desk) {}

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, self::FILTERS, ['last_reply_at']);
        $filtered = fn (string $filter) => Ticket::query()
            ->when($filter === 'mine', fn (Builder $query) => $query->where('assigned_to', $request->user()->id)->where('status', '!=', TicketStatus::Closed))
            ->when(TicketStatus::tryFrom($filter), fn (Builder $query, TicketStatus $status) => $query->where('status', $status));
        $tickets = $filtered($list['filter'])->with(['user', 'assignee'])
            ->tap(fn (Builder $query) => $this->searchWithCustomer($query, ['subject'], $list['search']))
            ->when($list['sort'] === '', fn (Builder $query) => $query
                // Who waits for us comes first, the longest wait at the top.
                ->orderByRaw('case when status = ? then 0 else 1 end', [TicketStatus::Open->value])
                ->orderByRaw('case when status = ? then last_reply_at end', [TicketStatus::Open->value])
                ->latest('last_reply_at'))
            ->tap(fn (Builder $query) => $this->sortList($query, $list));

        return Inertia::render('admin/tickets/Index', [
            'tickets' => $tickets->paginate(30)->withQueryString()->through(fn (Ticket $ticket) => [
                ...$this->ticketRow($ticket),
                'customer' => $ticket->user->only(['name', 'email']),
                'assignee' => $ticket->assignee?->name,
            ]),
            'list' => $list,
            'counts' => collect(['', ...self::FILTERS])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }

    public function show(Ticket $ticket): Response
    {
        return Inertia::render('admin/tickets/Show', [
            'ticket' => [...$this->ticketRow($ticket), 'assigned_to' => $ticket->assigned_to],
            'customer' => $ticket->user->only(['id', 'name', 'email']),
            'service' => $ticket->service?->only(['id', 'plan_name', 'status']),
            'replies' => $this->ticketReplies($ticket),
            'staff' => $this->staff()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate(['message' => self::MESSAGE]);
        $this->desk->replyAsStaff($ticket, $request->user(), $data['message'], $request->boolean('close'));

        return $this->done($ticket, __('Answer sent.'));
    }

    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['nullable', 'integer', Rule::in($this->staff()->pluck('id'))]]);
        $ticket->update(['assigned_to' => $data['assigned_to'] ?? null]);

        return $this->done($ticket, __('Saved.'));
    }

    public function close(Ticket $ticket): RedirectResponse
    {
        $this->desk->close($ticket);

        return $this->done($ticket, __('Ticket closed.'));
    }

    /** @return Builder<User> */
    private function staff(): Builder
    {
        return User::query()->whereIn('role', [UserRole::Admin, UserRole::Staff]);
    }

    private function done(Ticket $ticket, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.tickets.show', $ticket);
    }
}
