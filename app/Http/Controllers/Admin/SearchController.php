<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\ReadsListQuery;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Jumps to something of any customer, from the top of every page. */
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

        $services = Service::query()->with('user')->latest('id')->limit(self::EACH);
        $this->searchWithCustomer($services, ['plan_name', 'hostname'], $search);
        $domains = Domain::query()->with('user')->latest('id')->limit(self::EACH);
        $this->searchWithCustomer($domains, ['name'], $search);
        $invoices = Invoice::query()->with('user')->latest('id')->limit(self::EACH);
        $this->searchWithCustomer($invoices, ['number'], $search);

        $customers = User::query()->whereAny(['name', 'email'], 'like', $this->like($search))->latest('id')->limit(self::EACH);

        return response()->json([
            ...$customers->get()->map(fn (User $user) => ['type' => 'customer', 'title' => $user->name, 'detail' => $user->email, 'url' => route('admin.customers.show', $user, false)]),
            ...$services->get()->map(fn (Service $service) => $this->result('service', $service->plan_name, $service)),
            ...$domains->get()->map(fn (Domain $domain) => $this->result('domain', $domain->name, $domain)),
            ...$invoices->get()->map(fn (Invoice $invoice) => $this->result('invoice', $invoice->number, $invoice)),
        ]);
    }

    /** @return array{type: string, title: string, detail: string, url: string} */
    private function result(string $type, string $title, Service|Domain|Invoice $item): array
    {
        return ['type' => $type, 'title' => $title, 'detail' => "{$item->user->name}, {$item->user->email}", 'url' => route("admin.{$type}s.show", $item, false)];
    }
}
