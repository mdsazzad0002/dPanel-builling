<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsDomains;
use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
use App\Concerns\PresentsTickets;
use App\Concerns\ReadsListQuery;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ClientProfile;
use App\Models\Credit;
use App\Models\User;
use App\Services\Billing\BillingException;
use App\Services\Billing\CreditLedger;
use App\Support\Currencies;
use App\Support\LoginTokens;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class CustomerController extends Controller
{
    use PresentsDomains, PresentsInvoices, PresentsServices, PresentsTickets, ReadsListQuery;

    private const ROWS = 10;

    public function index(Request $request): Response
    {
        $roles = array_column(UserRole::cases(), 'value');
        $list = $this->listQuery($request, $roles, ['name', 'created_at']);
        $like = $this->like($list['search']);
        $users = User::query()
            ->when(UserRole::tryFrom($list['filter']), fn (Builder $query, UserRole $role) => $query->where('role', $role))
            ->when($list['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereAny(['name', 'email', 'phone'], 'like', $like)
                ->orWhereHas('profile', fn (Builder $query) => $query->whereAny(['company', 'phone'], 'like', $like))))
            ->withCount([
                'services as services_count' => fn (Builder $query) => $query->where('status', '!=', ServiceStatus::Terminated),
                'domains',
                'invoices as unpaid_count' => fn (Builder $query) => $query->where('status', InvoiceStatus::Unpaid),
            ])
            ->tap(fn (Builder $query) => $this->sortList($query, $list));
        $counts = User::query()->toBase()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return Inertia::render('admin/customers/Index', [
            'customers' => $users->paginate(30)->withQueryString()->through(fn (User $user) => [
                ...$user->only(['id', 'name', 'email', 'role', 'services_count', 'domains_count', 'unpaid_count']),
                'created_at' => $user->created_at?->toIso8601String(),
            ]),
            'list' => $list,
            'counts' => ['' => (int) $counts->sum(), ...array_fill_keys($roles, 0), ...array_map(intval(...), $counts->all())],
        ]);
    }

    public function show(User $customer, CreditLedger $credits): Response
    {
        return Inertia::render('admin/customers/Show', [
            'customer' => [
                ...$customer->only(['id', 'name', 'email', 'phone', 'role']),
                'has_two_factor' => $customer->two_factor_confirmed_at !== null,
                'email_verified_at' => $customer->email_verified_at?->toIso8601String(),
                'created_at' => $customer->created_at?->toIso8601String(),
            ],
            'profile' => $customer->profile?->only(ClientProfile::FIELDS),
            'credit' => $credits->balances($customer),
            'credits' => $customer->credits()->latest('id')->limit(50)->get()->map(fn (Credit $credit) => [
                ...$credit->only(['id', 'currency', 'amount', 'reason']), 'created_at' => $credit->created_at->toIso8601String(),
            ]),
            'currencies' => array_column(Currencies::all(), 'value'),
            'services' => $customer->services()->latest('id')->get()->map($this->serviceRow(...)),
            'domains' => $customer->domains()->latest('id')->get()->map($this->domainRow(...)),
            'invoices' => $customer->invoices()->latest('id')->limit(self::ROWS)->get()->map($this->invoiceRow(...)),
            'tickets' => $customer->tickets()->latest('id')->limit(self::ROWS)->get()->map($this->ticketRow(...)),
            'logins' => ActivityLog::query()->with('impersonator')->where('user_id', $customer->id)->whereIn('action', ['login', 'login.as', 'login.failed'])
                ->latest('id')->limit(self::ROWS)->get()->map(fn (ActivityLog $log) => [
                    ...$log->only(['id', 'action', 'ip']),
                    'by' => $log->impersonator?->name,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
        ]);
    }

    /** Administrators are made on the server, with a command. */
    public function role(Request $request, User $customer): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in([UserRole::Client->value, UserRole::Staff->value])]]);
        if ($customer->role === UserRole::Admin) {
            throw ValidationException::withMessages(['role' => __('The role of an administrator cannot be changed here.')]);
        }
        $customer->forceFill(['role' => $data['role']])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role changed.')]);

        return to_route('admin.customers.show', $customer);
    }

    public function credit(Request $request, User $customer, CreditLedger $credits): RedirectResponse
    {
        $currency = Currency::from($request->validate(['currency' => ['required', Rule::in(array_column(Currencies::all(), 'value'))]])['currency']);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:'.$currency->pattern()],
            'direction' => ['required', Rule::in(['add', 'take'])],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $amount = Money::toMinor($data['amount']);
        try {
            if ($amount === 0) {
                throw new BillingException(__('The amount must be more than zero.'));
            }
            $credits->change($customer, $currency, $data['direction'] === 'add' ? $amount : -$amount, $data['reason'], $request->user());
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Credit changed.')]);

        return to_route('admin.customers.show', ['customer' => $customer, 'tab' => 'credit']);
    }

    public function login(Request $request, User $customer): BaseResponse
    {
        if ($customer->isStaff()) {
            throw ValidationException::withMessages(['login' => __('You can only log in as a customer.')]);
        }

        return Inertia::location(route('login.as', LoginTokens::make(LoginTokens::CUSTOMER, $customer, 60, $request->user())));
    }
}
