<?php

namespace App\Http\Controllers\Client;

use App\Concerns\ReadsListQuery;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Jumps to something of the customer's own, from the top of every page. */
class SearchController extends Controller
{
    use ReadsListQuery;

    private const EACH = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $search = $this->listQuery($request, [], [])['search'];
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }
        $user = $request->user();
        $like = $this->like($search);

        return response()->json([
            ...$user->services()->where(fn (Builder $query) => $query->where('plan_name', 'like', $like)->orWhere('hostname', 'like', $like))
                ->latest('id')->limit(self::EACH)->get()
                ->map(fn (Service $service) => ['type' => 'service', 'title' => $service->plan_name, 'detail' => $service->hostname, 'url' => route('services.show', $service, false)]),
            ...$user->domains()->where('name', 'like', $like)->latest('id')->limit(self::EACH)->get()
                ->map(fn (Domain $domain) => ['type' => 'domain', 'title' => $domain->name, 'detail' => null, 'url' => route('domains.show', $domain, false)]),
            ...$user->invoices()->with('items')->where(fn (Builder $query) => $query->where('number', 'like', $like)
                ->orWhereHas('items', fn (Builder $query) => $query->where('description', 'like', $like)))
                ->latest('id')->limit(self::EACH)->get()
                ->map(fn (Invoice $invoice) => ['type' => 'invoice', 'title' => $invoice->number, 'detail' => $invoice->items->first()?->description, 'url' => route('invoices.show', $invoice, false)]),
        ]);
    }
}
