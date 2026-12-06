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
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use PresentsDomains, PresentsInvoices, PresentsServices;

    private const ROWS = 5;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $unpaid = $user->invoices()->where('status', InvoiceStatus::Unpaid);

        return Inertia::render('Dashboard', [
            'unpaid_count' => (clone $unpaid)->count(),
            'invoices' => $unpaid
                ->withSum(['payments as paid_amount' => fn (Builder $query) => $query->where('status', PaymentStatus::Completed)], 'amount')
                ->withExists(['payments as in_review' => fn (Builder $query) => $query->where('status', PaymentStatus::Review)])
                ->orderBy('due_at')->orderBy('id')->limit(self::ROWS)->get()
                ->map(fn (Invoice $invoice) => [
                    ...$this->invoiceRow($invoice),
                    'balance' => max(0, $invoice->total - (int) $invoice->getAttribute('paid_amount')),
                    'in_review' => (bool) $invoice->getAttribute('in_review'),
                ]),
            'services' => $user->services()->where('status', '!=', ServiceStatus::Terminated)
                ->latest('id')->limit(self::ROWS)->get()->map($this->serviceRow(...)),
            // One that is not registered yet has no end date and comes last.
            'domains' => $user->domains()->where('status', '!=', DomainStatus::Closed)
                ->orderByRaw('expires_at is null')->orderBy('expires_at')->orderBy('id')
                ->limit(self::ROWS)->get()->map($this->domainRow(...)),
            'staff' => $user->role === UserRole::Admin ? $this->staffCounts() : null,
        ]);
    }

    /** @return array<string, int> each as the admin page it links to counts it */
    private function staffCounts(): array
    {
        return [
            'review' => Invoice::query()->whereHas('payments', fn (Builder $query) => $query->where('status', PaymentStatus::Review))->count(),
            'attention' => Service::query()->tap(Service::needingAttention(...))->count(),
            'terminate' => Service::query()->tap(Service::toTerminate(...))->count(),
            'domains' => Domain::query()->tap(Domain::needingAttention(...))->count(),
            'overdue' => Invoice::query()->where('status', InvoiceStatus::Unpaid)->where('due_at', '<', now())->count(),
            // A server that is switched off is not checked, so its status is old.
            'servers' => Server::query()->where('is_active', true)->whereIn('status', [ServerStatus::Down, ServerStatus::Degraded])->count(),
        ];
    }
}
