<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsDomains;
use App\Concerns\PresentsInvoices;
use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Jobs\FulfilDomainOrder;
use App\Models\Domain;
use App\Models\DomainEvent;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\DomainChanged;
use App\Services\Billing\BillingException;
use App\Services\Domains\DomainManager;
use App\Services\Domains\Nameservers;
use App\Services\Domains\RegistrarException;
use App\Services\Domains\RegistrarManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DomainController extends Controller
{
    use PresentsDomains, PresentsInvoices;

    /** Ten years is the most that registries sell; the rest is for a renewal before the end. */
    private const MOST_YEARS = 11;

    public function __construct(private readonly DomainManager $domains, private readonly RegistrarManager $registrars) {}

    public function index(Request $request): Response
    {
        $filter = $request->string('filter')->toString();
        $search = $request->string('search')->trim()->toString();
        $filters = ['attention', ...array_column(DomainStatus::cases(), 'value')];
        $registrars = $this->registrars->all();

        $domains = Domain::query()->with('user')->withExists(['orders as has_problem' => DomainOrder::withProblem(...)])
            ->when($filter === 'attention', Domain::needingAttention(...))
            ->when(DomainStatus::tryFrom($filter), fn (Builder $query, DomainStatus $status) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('name', 'like', $like)
                    ->orWhereHas('user', fn (Builder $query) => $query->where('email', 'like', $like)->orWhere('name', 'like', $like)));
            })
            ->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('admin/domains/Index', [
            'domains' => $domains->through(fn (Domain $domain) => [
                ...$this->domainRow($domain),
                'customer' => $domain->user->only(['name', 'email']),
                'registrar' => ($registrars[$domain->registrar] ?? null)?->name() ?? $domain->registrar,
                'needs_attention' => $domain->getAttribute('has_problem') && $domain->status !== DomainStatus::Closed,
            ]),
            'filter' => in_array($filter, $filters, true) ? $filter : '',
            'filters' => $filters,
            'search' => $search,
            'attention_count' => Domain::query()->tap(Domain::needingAttention(...))->count(),
        ]);
    }

    public function show(Domain $domain): Response
    {
        $isAutomatic = $this->registrars->automatic($domain->registrar) !== null;
        $isOpen = $domain->status !== DomainStatus::Closed;
        $waiting = $isOpen ? $domain->orders()->tap(DomainOrder::withProblem(...))->oldest('id')->get() : collect();

        return Inertia::render('admin/domains/Show', [
            'domain' => [
                ...$this->domainRow($domain),
                ...$domain->only(['currency', 'nameservers', 'is_locked']),
                'registrar' => ($this->registrars->all()[$domain->registrar] ?? null)?->name() ?? $domain->registrar,
                'is_automatic' => $isAutomatic,
                'registered_at' => $domain->registered_at?->toIso8601String(),
                'synced_at' => $domain->synced_at?->toIso8601String(),
            ],
            'customer' => $domain->user->only(['name', 'email']),
            'owner' => $domain->orders()->whereNotNull('contact')->latest('id')->first()?->contact,
            'waiting' => $waiting->map(fn (DomainOrder $order) => [
                ...$order->only(['id', 'action', 'years', 'nameservers', 'contact', 'error']),
                'has_auth_code' => $order->auth_code !== null,
                'expected_end' => $this->expectedEnd($domain, $order),
            ])->values(),
            // Only when the staff ask for them.
            'auth_codes' => Inertia::optional(fn () => $waiting->whereNotNull('auth_code')->pluck('auth_code', 'id')),
            'is_running' => $isOpen && $domain->orders()->whereNull('fulfilled_at')->whereNull('error')
                ->whereHas('order', fn (Builder $query) => $query->where('status', OrderStatus::Paid))->exists(),
            'can' => [
                'sync' => $isAutomatic && $this->domains->canBeSynced($domain),
                'nameservers' => $domain->status === DomainStatus::Active,
                'close' => $isOpen,
            ],
            'end_dates' => ['min' => now()->addDay()->toDateString(), 'max' => now()->addYears(self::MOST_YEARS)->toDateString()],
            'invoices' => Invoice::query()->whereHas('order.domainOrders', fn (Builder $query) => $query->where('domain_id', $domain->id))
                ->latest('id')->get()->map(fn (Invoice $invoice) => $this->invoiceRow($invoice)),
            'events' => $domain->events()->with('user')->latest('id')->get()->map(fn (DomainEvent $event) => [
                ...$event->only(['id', 'action', 'note']),
                'by' => $event->user->name ?? 'System',
                'created_at' => $event->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function sync(Domain $domain): RedirectResponse
    {
        $this->attempt(function () use ($domain): void {
            if ($this->registrars->automatic($domain->registrar) === null || ! $this->domains->canBeSynced($domain)) {
                throw new BillingException(__('This domain cannot be compared with the registrar now.'));
            }
            $this->domains->sync($domain);
        });

        return $this->finished($domain->id, __('Compared with the registrar.'));
    }

    public function close(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->attempt(fn () => $this->domains->close($domain, $request->user(), $data['note'] ?? null));

        return $this->finished($domain->id, __('Domain closed.'));
    }

    public function nameservers(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate(['nameservers' => ['required', 'string', 'max:2000']]);
        $nameservers = Nameservers::clean(preg_split('/[\s,]+/', $data['nameservers']) ?: []);
        if (! Nameservers::areValid($nameservers)) {
            throw ValidationException::withMessages(['nameservers' => __('Enter 2 to 6 nameservers, such as ns1.example.com.')]);
        }
        $this->attempt(fn () => $this->registrars->automatic($domain->registrar) === null
            ? $this->noteNameservers($domain, $nameservers, $request->user())
            : $this->domains->setNameservers($domain, $nameservers, $request->user()));

        return $this->finished($domain->id, __('Nameservers changed.'));
    }

    public function retry(Request $request, DomainOrder $order): RedirectResponse
    {
        $data = $request->validate(['auth_code' => ['nullable', 'string', 'max:255']]);
        $domain = $this->attempt(fn () => DB::transaction(function () use ($order, $data): Domain {
            $domain = Domain::query()->lockForUpdate()->find($order->domain_id);
            $order = DomainOrder::query()->tap(DomainOrder::withProblem(...))->lockForUpdate()->find($order->id);
            if ($domain === null || $order === null || $domain->status === DomainStatus::Closed) {
                throw new BillingException(__('There is nothing to try again.'));
            }
            if ($this->registrars->automatic($domain->registrar) === null) {
                throw new BillingException(__('Do this by hand at the registrar, then mark it as done.'));
            }
            $code = $order->action === DomainAction::Transfer ? ($data['auth_code'] ?? null) : null;
            $order->update(['error' => null] + ($code === null ? [] : ['auth_code' => $code]));
            FulfilDomainOrder::dispatch($order)->afterCommit();

            return $domain;
        }));

        return $this->finished($domain->id, __('It is being tried again. This can take a minute.'));
    }

    public function done(Request $request, DomainOrder $order): RedirectResponse
    {
        $data = $request->validate(['expires_at' => ['required', 'date_format:Y-m-d', 'after:today', 'before_or_equal:+'.self::MOST_YEARS.' years']]);
        // At noon it is the same date in almost every time zone.
        $expiresAt = CarbonImmutable::parse($data['expires_at'])->setTime(12, 0);
        $this->attempt(fn () => $this->domains->markDone($order, $request->user(), $expiresAt));

        return $this->finished($order->domain_id, __('Marked as done. The customer gets an email.'));
    }

    /** Null for a transfer: only the old registrar knows the end date. */
    private function expectedEnd(Domain $domain, DomainOrder $order): ?string
    {
        return match ($order->action) {
            DomainAction::Register => now()->addYears($order->years)->toDateString(),
            DomainAction::Renew => $domain->expires_at?->addYears($order->years)->toDateString(),
            DomainAction::Transfer => null,
        };
    }

    /**
     * The staff changed them at a registrar without an API.
     *
     * @param  list<string>  $nameservers
     */
    private function noteNameservers(Domain $domain, array $nameservers, User $staff): void
    {
        $domain = DB::transaction(function () use ($domain, $nameservers, $staff): Domain {
            $domain = Domain::query()->lockForUpdate()->findOrFail($domain->id);
            if ($domain->status !== DomainStatus::Active) {
                throw new BillingException(__('This is not possible: the domain is :status.', ['status' => $domain->status->value]));
            }
            $domain->update(['nameservers' => $nameservers]);
            $domain->events()->create(['user_id' => $staff->id, 'action' => 'nameservers_changed', 'note' => mb_substr(implode(', ', $nameservers), 0, 500)]);

            return $domain;
        });
        $domain->user->notify(new DomainChanged($domain, 'nameservers_changed'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (BillingException|RegistrarException $e) {
            throw ValidationException::withMessages(['domain' => $e->getMessage()]);
        }
    }

    private function finished(?int $domain, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.domains.show', $domain);
    }
}
