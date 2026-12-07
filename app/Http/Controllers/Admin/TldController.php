<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DomainStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TldRequest;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\Tld;
use App\Models\TldPrice;
use App\Services\Domains\Registrar;
use App\Services\Domains\RegistrarManager;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TldController extends Controller
{
    public function __construct(private readonly RegistrarManager $registrars) {}

    public function index(): Response
    {
        $registrars = array_column($this->registrars(), null, 'key');

        return Inertia::render('admin/tlds/Index', [
            'tlds' => Tld::query()->with('prices')->orderBy('sort_order')->orderBy('name')->get()->map(fn (Tld $tld) => [
                ...$tld->only(['id', 'name', 'max_years', 'is_active']),
                'registrar' => $registrars[$tld->registrar]['name'] ?? $tld->registrar,
                'registrar_is_on' => $registrars[$tld->registrar]['is_enabled'] ?? false,
                'prices' => $tld->prices->sortBy('currency')->values()->map(fn (TldPrice $price) => $price->only(['currency', 'register', 'renew', 'transfer'])),
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(TldRequest $request): RedirectResponse
    {
        return $this->save($request, new Tld, __('Ending added.'));
    }

    public function edit(Tld $tld): Response
    {
        return $this->form($tld);
    }

    public function update(TldRequest $request, Tld $tld): RedirectResponse
    {
        return $this->save($request, $tld, __('Ending saved.'));
    }

    public function destroy(Tld $tld): RedirectResponse
    {
        if ($this->isUsed($tld)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Domains use this ending, and their renewals need its price. Switch it off instead.')]);

            return to_route('admin.tlds.edit', $tld);
        }
        $tld->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ending deleted.')]);

        return to_route('admin.tlds.index');
    }

    private function save(TldRequest $request, Tld $tld, string $message): RedirectResponse
    {
        DB::transaction(function () use ($request, $tld): void {
            $tld->fill($request->safe()->only(['name', 'registrar', 'max_years', 'is_active', 'sort_order']))->save();

            $prices = $request->prices();
            foreach ($prices as $price) {
                $tld->prices()->updateOrCreate(['currency' => $price['currency']], $price);
            }
            $tld->prices()->whereNotIn('currency', array_column($prices, 'currency'))->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.tlds.index');
    }

    private function form(?Tld $tld): Response
    {
        $prices = [];
        foreach ($tld->prices ?? [] as $price) {
            $prices[$price->currency->value] = [
                'register' => Money::toDecimal($price->register),
                'renew' => Money::toDecimal($price->renew),
                'transfer' => $price->transfer === null ? '' : Money::toDecimal($price->transfer),
            ];
        }

        return Inertia::render('admin/tlds/Edit', [
            'tld' => $tld === null ? null : [
                ...$tld->only(['id', 'name', 'registrar', 'max_years', 'is_active', 'sort_order']),
                'prices' => (object) $prices,
                'is_used' => $this->isUsed($tld),
            ],
            'registrars' => $this->registrars(),
            'currency' => Currencies::main()->value,
            'other_currencies' => array_slice(Currencies::activeCodes(), 1),
        ]);
    }

    /** By a domain, or by an order that becomes one when it is paid. */
    private function isUsed(Tld $tld): bool
    {
        return Domain::query()->where('tld_id', $tld->id)->where('status', '!=', DomainStatus::Closed)->exists()
            || DomainOrder::query()->where('tld_id', $tld->id)->whereNull('domain_id')->tap(DomainOrder::open(...))->exists();
    }

    /** @return list<array{key: string, name: string, is_enabled: bool}> */
    private function registrars(): array
    {
        return array_values(array_map(fn (Registrar $registrar) => [
            'key' => $registrar->key(),
            'name' => $registrar->name(),
            'is_enabled' => $this->registrars->setting($registrar->key())->is_enabled,
        ], $this->registrars->all()));
    }
}
