<?php

namespace App\Http\Controllers\Store;

use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\DomainOrderRequest;
use App\Models\ClientProfile;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\TldPrice;
use App\Services\Billing\BillingException;
use App\Services\Domains\DomainName;
use App\Services\Domains\DomainOrderer;
use App\Services\Domains\DomainSearch;
use App\Services\Domains\Nameservers;
use App\Services\Domains\RegistrarManager;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DomainCheckoutController extends Controller
{
    public function __construct(private readonly RegistrarManager $registrars, private readonly DomainOrderer $orders) {}

    public function show(Request $request, DomainSearch $search): Response
    {
        $action = DomainAction::tryFrom((string) $this->text($request->query('action', 'register')));
        [$name, $tld] = $this->mustBeForSale($request->query('name'), $action);
        $wanted = [$this->text($request->query('currency')), $request->session()->get('currency'), Setting::read('default_currency'), Currency::BDT->value];
        $available = $tld->prices->filter(fn (TldPrice $price) => $price->for($action) !== null)->map(fn (TldPrice $price) => $price->currency->value)->values()->all();
        $currency = Currency::from(array_values(array_intersect(array_filter($wanted), $available))[0] ?? $available[0]);

        $mostYears = $action === DomainAction::Transfer ? 1 : $tld->max_years;
        $years = max(1, min($mostYears, (int) $this->text($request->query('years'))));
        $quote = $this->orders->quote($tld, $action, $years, $currency) ?? abort(404);
        $nameservers = Nameservers::default();

        return Inertia::render('store/domains/Checkout', [
            // Not `name`: that is the shop's name in every page.
            'domain' => $name->toString(),
            'action' => $action->value,
            'years' => $years,
            'max_years' => $mostYears,
            'currency' => $currency->value,
            'renew_price' => $tld->priceIn($currency)?->renew,
            'quote' => [
                'subtotal' => $quote->subtotal,
                'tax_name' => $quote->taxName,
                'tax_rate' => $quote->taxRate,
                'tax' => $quote->tax,
                'total' => $quote->total,
            ],
            // A function, so another number of years does not ask the registrar again.
            'availability' => fn () => $action === DomainAction::Register ? $search->check($name->label, collect([$tld]))[$tld->name] : null,
            'nameservers' => Nameservers::areValid($nameservers) ? $nameservers : [],
            'profile' => $request->user()->profile?->only(ClientProfile::FIELDS),
            'countries' => Countries::codes(),
            'sells_domains' => true,
        ]);
    }

    public function store(DomainOrderRequest $request): RedirectResponse
    {
        $action = $request->enum('action', DomainAction::class);
        [$name] = $this->mustBeForSale($request->validated('name'), $action);

        try {
            $invoice = $this->orders->order(
                $request->user(),
                $name,
                $request->integer('years'),
                Currency::from($request->validated('currency')),
                $request->validated('nameservers'),
                $action === DomainAction::Transfer ? $request->validated('auth_code') : null,
                $request->details(),
                $request->integer('total'),
            );
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        return to_route('invoices.show', $invoice);
    }

    /**
     * @return array{DomainName, Tld}
     *
     * @phpstan-assert !null $action
     */
    private function mustBeForSale(mixed $text, ?DomainAction $action): array
    {
        $name = DomainName::full((string) $this->text($text), $this->registrars->tldsForSale());
        $isSold = in_array($action, [DomainAction::Register, DomainAction::Transfer], true)
            && $name?->tld?->prices->contains(fn (TldPrice $price) => $price->for($action) !== null);
        abort_unless($isSold, 404);

        return [$name, $name->tld];
    }

    /** A query can also be an array. */
    private function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
