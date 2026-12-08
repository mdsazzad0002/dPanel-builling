<?php

namespace App\Http\Middleware;

use App\Enums\InvoiceStatus;
use App\Enums\PlanCategory;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\Setting;
use App\Models\Ticket;
use App\Support\Branding;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => Setting::read('company_name', (string) config('app.name')),
            'tagline' => Setting::read('tagline'),
            'support' => [
                'email' => Setting::read('support_email'),
                'phone' => Setting::read('support_phone'),
            ],
            // The store menu shows only the shelves that have something on them.
            'store_categories' => fn () => $this->storeCategories(),
            'brand' => Branding::current(),
            'auth' => [
                'user' => $request->user(),
                'is_impersonated' => $request->user() !== null && Impersonation::by($request) !== null,
            ],
            // The number next to Invoices in the menu.
            'unpaid_invoices' => fn () => (int) $request->user()?->invoices()->where('status', InvoiceStatus::Unpaid)->count(),
            'answered_tickets' => fn () => (int) $request->user()?->tickets()->where('status', TicketStatus::Answered)->count(),
            // For administrators and staff: tickets that wait for an answer.
            'open_tickets' => fn () => $request->user()?->isStaff() ? Ticket::query()->where('status', TicketStatus::Open)->count() : null,
            // The same for the staff: what waits for them.
            'staff_todo' => fn () => $request->user()?->role === UserRole::Admin ? [
                'services' => Service::query()->tap(Service::needingAttention(...))->count(),
                'domains' => Domain::query()->tap(Domain::needingAttention(...))->count(),
                'invoices' => Invoice::query()->tap(Invoice::toCheck(...))->count(),
                'transfers' => ServiceTransfer::query()->tap(ServiceTransfer::needingAttention(...))->count(),
            ] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return list<array{value: string, label: string, description: string}> in the order of the enum */
    private function storeCategories(): array
    {
        $used = Plan::query()->where('is_public', true)->distinct()->toBase()->pluck('category')->all();

        return array_values(array_map(
            fn (PlanCategory $category) => $category->toArray(),
            array_filter(PlanCategory::cases(), fn (PlanCategory $category) => in_array($category->value, $used, true)),
        ));
    }
}
