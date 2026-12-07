<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsDomains;
use App\Concerns\ReadsListQuery;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Services\Billing\BillingException;
use App\Services\Billing\Quote;
use App\Services\Domains\DomainManager;
use App\Services\Domains\DomainOrderer;
use App\Services\Domains\Nameservers;
use App\Services\Domains\RegistrarException;
use App\Services\Domains\RegistrarManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** A customer's own domains; someone else's is a 404. */
class DomainController extends Controller
{
    use PresentsDomains, ReadsListQuery;

    public const WARN_DAYS = 30;

    private const FILTERS = [
        'active' => [DomainStatus::Active],
        'pending' => [DomainStatus::Pending, DomainStatus::Transferring],
        'expired' => [DomainStatus::Expired],
        'closed' => [DomainStatus::Closed],
    ];

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, array_keys(self::FILTERS), ['name', 'expires_at']);
        $domains = $request->user()->domains()
            ->when(self::FILTERS[$list['filter']] ?? null, fn (Builder $query, array $statuses) => $query->whereIn('status', $statuses))
            ->when($list['search'] !== '', fn (Builder $query) => $query->where('name', 'like', $this->like($list['search'])))
            ->when($list['sort'] === '', fn (Builder $query) => $query->orderByRaw('status = ?', [DomainStatus::Closed->value]))
            ->tap(fn ($query) => $this->sortList($query, $list));
        $counts = $request->user()->domains()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('client/domains/Index', [
            'domains' => $domains->paginate(12)->withQueryString()->through(fn (Domain $domain) => [...$this->customerRow($domain), 'can_renew' => $this->canRenew($domain)]),
            'list' => $list,
            'counts' => ['' => (int) $counts->sum(), ...array_map(fn (array $statuses) => (int) $counts->only(array_column($statuses, 'value'))->sum(), self::FILTERS)],
        ]);
    }

    public function show(Request $request, int $domain, DomainManager $manager, DomainOrderer $orderer, RegistrarManager $registrars): BaseResponse
    {
        $domain = $this->own($request, $domain);
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        $response = Inertia::render('client/domains/Show', [
            'domain' => [
                ...$this->customerRow($domain),
                ...$domain->only(['currency', 'is_locked']),
                'nameservers' => $domain->nameservers ?? [],
                'registered_at' => $domain->registered_at?->toIso8601String(),
            ],
            'can_manage' => $manager->canBeManaged($domain),
            'is_by_hand' => $registrars->automatic($domain->registrar) === null,
            'is_confirmed' => now()->unix() - $confirmedAt <= (int) config('auth.password_timeout', 10800),
            'our_nameservers' => Nameservers::default(),
            'open_renewal' => $this->canRenew($domain) ? $this->openRenewal($request, $orderer->openRenewal($domain)) : null,
            'renewals' => collect($orderer->renewals($domain))->map(fn (Quote $quote, int $years) => [
                'years' => $years,
                'until' => $domain->expires_at?->addYears($years)->toIso8601String(),
                'tax_name' => $quote->taxName,
                'tax' => $quote->tax,
                'total' => $quote->total,
            ])->values(),
            'hosting' => $request->user()->services()->where('status', ServiceStatus::Active)->latest('id')->get(['id', 'plan_name']),
        ])->toResponse($request);
        // It may have the auth code in it.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function nameservers(Request $request, int $domain, DomainManager $manager): RedirectResponse
    {
        $domain = $this->own($request, $domain);
        $data = $request->validate(['nameservers' => ['required', 'array', 'max:20']]);
        $nameservers = Nameservers::clean($data['nameservers']);
        if (! Nameservers::areValid($nameservers)) {
            throw ValidationException::withMessages(['nameservers' => __('Fill in 2 to 6 different nameservers, like ns1.example.com.')]);
        }

        $this->orFail(fn () => $manager->setNameservers($domain, $nameservers, $request->user()));

        return $this->done($domain, __('Nameservers saved.'));
    }

    public function lock(Request $request, int $domain, DomainManager $manager): RedirectResponse
    {
        $domain = $this->own($request, $domain);
        $request->validate(['locked' => ['required', 'boolean']]);
        $locked = $request->boolean('locked');

        $this->orFail(fn () => $manager->setLock($domain, $locked, $request->user()));

        return $this->done($domain, $locked ? __('Domain locked.') : __('Domain unlocked.'));
    }

    public function code(Request $request, int $domain, DomainManager $manager): RedirectResponse
    {
        $domain = $this->own($request, $domain);
        $code = $this->orFail(function () use ($manager, $domain, $request): string {
            if ($manager->canBeManaged($domain) && $domain->is_locked !== false) {
                throw new BillingException(__('Unlock the domain first.'));
            }

            return $manager->authCode($domain, $request->user());
        });
        Inertia::flash('auth_code', $code);

        return to_route('domains.show', $domain);
    }

    public function autoRenew(Request $request, int $domain, DomainManager $manager): RedirectResponse
    {
        $domain = $this->own($request, $domain);
        $request->validate(['auto_renew' => ['required', 'boolean']]);
        $autoRenew = $request->boolean('auto_renew');

        $this->orFail(function () use ($manager, $domain, $autoRenew, $request): void {
            if (! $this->canRenew($domain)) {
                throw new BillingException(__('This is not possible now.'));
            }
            $manager->setAutoRenew($domain, $autoRenew, $request->user());
        });

        $response = $this->done($domain, $autoRenew ? __('Automatic renewal is on.') : __('Automatic renewal is off.'));

        // It can also be switched in the list.
        return $request->boolean('stay') ? back() : $response;
    }

    public function renew(Request $request, int $domain, DomainOrderer $orderer): RedirectResponse
    {
        $domain = $this->own($request, $domain);
        $data = $request->validate(['years' => ['required', 'integer'], 'total' => ['required', 'integer', 'min:0']]);

        return to_route('invoices.show', $this->orFail(fn () => $orderer->renew($domain, (int) $data['years'], (int) $data['total'])));
    }

    private function own(Request $request, int $domain): Domain
    {
        return $request->user()->domains()->findOrFail($domain);
    }

    private function canRenew(Domain $domain): bool
    {
        return in_array($domain->status, [DomainStatus::Active, DomainStatus::Expired], true);
    }

    /** @return array<string, mixed> */
    private function customerRow(Domain $domain): array
    {
        $daysLeft = $domain->status === DomainStatus::Active && $domain->expires_at !== null
            ? max(0, (int) floor(now()->diffInDays($domain->expires_at)))
            : null;

        return [
            ...$this->domainRow($domain),
            // Only when it is time to do something.
            'days_left' => $daysLeft !== null && $daysLeft <= self::WARN_DAYS ? $daysLeft : null,
        ];
    }

    /** @return array{years: int, unpaid_invoice: int|null}|null */
    private function openRenewal(Request $request, ?DomainOrder $order): ?array
    {
        return $order === null ? null : [
            'years' => $order->years,
            'unpaid_invoice' => $request->user()->invoices()->where('order_id', $order->order_id)->where('status', InvoiceStatus::Unpaid)->value('id'),
        ];
    }

    private function done(Domain $domain, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('domains.show', $domain);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function orFail(callable $action): mixed
    {
        try {
            return $action();
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['domain' => $e->getMessage()]);
        } catch (RegistrarException $e) {
            // Its text is for the staff.
            report($e);
            throw ValidationException::withMessages(['domain' => __('This did not work right now. Try again in a few minutes, or contact us.')]);
        }
    }
}
