<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsDomains;
use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ServerStatus;
use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ClientProfile;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Server;
use App\Models\Service;
use App\Services\Domains\RegistrarManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use PresentsDomains, PresentsInvoices, PresentsServices;

    private const ROWS = 5;

    public function __invoke(Request $request, RegistrarManager $registrars): Response
    {
        $user = $request->user();
        $unpaid = $user->invoices()->where('status', InvoiceStatus::Unpaid);

        return Inertia::render('Dashboard', [
            'unpaid_count' => (clone $unpaid)->count(),
            'invoices' => $unpaid
                ->withSum(['payments as paid_amount' => fn (Builder $query) => $query->where('status', PaymentStatus::Completed)], 'amount')
                ->withSum(['payments as refunded_amount' => fn (Builder $query) => $query->where('status', PaymentStatus::Completed)], 'refunded')
                ->withExists(['payments as in_review' => fn (Builder $query) => $query->where('status', PaymentStatus::Review)])
                ->orderBy('due_at')->orderBy('id')->limit(self::ROWS)->get()
                ->map(fn (Invoice $invoice) => [
                    ...$this->invoiceRow($invoice),
                    'balance' => max(0, $invoice->total - (int) $invoice->getAttribute('paid_amount') + (int) $invoice->getAttribute('refunded_amount')),
                    'in_review' => (bool) $invoice->getAttribute('in_review'),
                ]),
            'counts' => [
                'services' => $user->services()->where('status', '!=', ServiceStatus::Terminated)->count(),
                'domains' => $user->domains()->where('status', '!=', DomainStatus::Closed)->count(),
                'ending' => $user->domains()->where('status', DomainStatus::Active)->where('expires_at', '<', now()->addDays(DomainController::WARN_DAYS + 1))->count(),
            ],
            'profile' => $user->profile?->only(ClientProfile::FIELDS),
            'sells_domains' => $registrars->tldsForSale()->isNotEmpty(),
            'services' => $user->services()->with('server')->where('status', '!=', ServiceStatus::Terminated)
                ->latest('id')->limit(self::ROWS)->get()->map($this->customerServiceRow(...)),
            // One that is not registered yet has no end date and comes last.
            'domains' => $user->domains()->where('status', '!=', DomainStatus::Closed)
                ->orderByRaw('expires_at is null')->orderBy('expires_at')->orderBy('id')
                ->limit(self::ROWS)->get()->map($this->domainRow(...)),
            'staff' => $user->role === UserRole::Admin ? $this->staffCounts() : null,
            'latest' => $user->role === UserRole::Admin ? $this->latest() : null,
        ]);
    }

    /** @return array<string, mixed> of all customers, for the staff */
    private function latest(): array
    {
        return [
            'invoices' => Invoice::query()->with('user')->latest('id')->limit(self::ROWS)->get()
                ->map(fn (Invoice $invoice) => [...$this->invoiceRow($invoice), 'customer' => $invoice->user->name]),
            'services' => Service::query()->with('user')->latest('id')->limit(self::ROWS)->get()
                ->map(fn (Service $service) => [...$this->serviceRow($service), 'customer' => $service->user->name]),
            'servers' => Server::query()->orderBy('name')->get(['id', 'name', 'status', 'is_active']),
        ];
    }

    /** @return array<string, int> each as the admin page it links to counts it */
    private function staffCounts(): array
    {
        return [
            'review' => Invoice::query()->tap(Invoice::toCheck(...))->count(),
            'attention' => Service::query()->tap(Service::needingAttention(...))->count(),
            'terminate' => Service::query()->tap(Service::toTerminate(...))->count(),
            'domains' => Domain::query()->tap(Domain::needingAttention(...))->count(),
            'overdue' => Invoice::query()->where('status', InvoiceStatus::Unpaid)->where('due_at', '<', now())->count(),
            // A server that is switched off is not checked, so its status is old.
            'servers' => Server::query()->where('is_active', true)->whereIn('status', [ServerStatus::Down, ServerStatus::Degraded])->count(),
        ];
    }
}
