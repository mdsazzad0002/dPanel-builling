<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsTickets;
use App\Concerns\ReadsListQuery;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Ticket;
use App\Services\Support\TicketDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A customer's own tickets; someone else's is a 404. */
class TicketController extends Controller
{
    use PresentsTickets, ReadsListQuery;

    public function __construct(private readonly TicketDesk $desk) {}

    public function index(Request $request): Response
    {
        $statuses = array_column(TicketStatus::cases(), 'value');
        $list = $this->listQuery($request, $statuses, ['last_reply_at']);
        $filtered = fn (string $filter) => $request->user()->tickets()
            ->when(TicketStatus::tryFrom($filter), fn (Builder $query, TicketStatus $status) => $query->where('status', $status));
        $tickets = $filtered($list['filter'])
            ->when($list['search'] !== '', fn (Builder $query) => $query->where('subject', 'like', $this->like($list['search'])))
            ->tap(fn ($query) => $list['sort'] === '' ? $query->latest('last_reply_at')->latest('id') : $this->sortList($query, $list));

        return Inertia::render('client/tickets/Index', [
            'tickets' => $tickets->paginate(20)->withQueryString()->through($this->ticketRow(...)),
            'list' => $list,
            'counts' => collect(['', ...$statuses])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('client/tickets/Create', [
            'services' => $request->user()->services()->latest('id')->get()->map(fn (Service $service) => $service->only(['id', 'plan_name', 'hostname', 'status'])),
            'service_id' => is_numeric($id = $request->query('service')) ? (int) $id : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => self::MESSAGE,
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where('user_id', $request->user()->id)],
        ]);
        $service = isset($data['service_id']) ? $request->user()->services()->find((int) $data['service_id']) : null;
        $ticket = $this->desk->open($request->user(), $data['subject'], $data['message'], $service);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ticket sent. You get an email when we answer.')]);

        return to_route('tickets.show', $ticket);
    }

    public function show(Request $request, int $ticket): Response
    {
        $ticket = $this->own($request, $ticket);
        // The hosting may belong to someone else now.
        $service = $ticket->service?->user_id === $ticket->user_id ? $ticket->service : null;

        return Inertia::render('client/tickets/Show', [
            'ticket' => $this->ticketRow($ticket),
            'service' => $service?->only(['id', 'plan_name']),
            'replies' => $this->ticketReplies($ticket),
        ]);
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        $ticket = $this->own($request, $ticket);
        $this->desk->replyAsCustomer($ticket, $request->validate(['message' => self::MESSAGE])['message']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reply sent.')]);

        return to_route('tickets.show', $ticket);
    }

    public function close(Request $request, int $ticket): RedirectResponse
    {
        $ticket = $this->own($request, $ticket);
        $this->desk->close($ticket);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ticket closed.')]);

        return to_route('tickets.show', $ticket);
    }

    private function own(Request $request, int $ticket): Ticket
    {
        return $request->user()->tickets()->findOrFail($ticket);
    }
}
