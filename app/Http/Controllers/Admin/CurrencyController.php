<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CurrencyRate;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGateway;
use App\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CurrencyController extends Controller
{
    public function index(GatewayManager $gateways): Response
    {
        $names = fn (Currency $currency) => array_values(array_map(fn (PaymentGateway $gateway) => $gateway->name(), $gateways->usable($currency)));

        return Inertia::render('admin/Currencies', [
            'main' => ['code' => Currencies::main()->value, 'gateways' => $names(Currencies::main())],
            'rates' => CurrencyRate::query()->orderBy('code')->get()->map(fn (CurrencyRate $rate) => [
                ...$rate->only(['code', 'is_active']),
                'rate' => rtrim(rtrim($rate->rate, '0'), '.'),
                'gateways' => $names(Currency::from($rate->code)),
            ]),
            'available' => array_values(array_diff(array_column(Currency::cases(), 'value'), array_column(Currencies::all(), 'value'))),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', Rule::enum(Currency::class), Rule::notIn(array_column(Currencies::all(), 'value'))],
            'rate' => $this->rate(),
        ], $this->messages());
        CurrencyRate::query()->create($data);

        return $this->done(__(':currency added. Choose under Payment settings who takes it.', ['currency' => $data['code']]));
    }

    public function update(Request $request, CurrencyRate $currency): RedirectResponse
    {
        $data = $request->validate(['rate' => $this->rate()], $this->messages());
        $currency->update([...$data, 'is_active' => $request->boolean('is_active')]);

        return $this->done(__(':currency saved.', ['currency' => $currency->code]));
    }

    public function main(CurrencyRate $currency): RedirectResponse
    {
        Currencies::makeMain($currency);

        return $this->done(__(':currency is the main currency now.', ['currency' => $currency->code]));
    }

    public function destroy(CurrencyRate $currency): RedirectResponse
    {
        if ($this->isUsed($currency->code)) {
            return $this->done(__('Customers or coupons still use :currency. Switch it off instead.', ['currency' => $currency->code]), 'error');
        }
        $currency->delete();

        return $this->done(__(':currency removed.', ['currency' => $currency->code]));
    }

    /** Upgrades and domain renewals need its rate. */
    private function isUsed(string $code): bool
    {
        return Service::query()->where('currency', $code)->where('status', '!=', ServiceStatus::Terminated)->exists()
            || Domain::query()->where('currency', $code)->where('status', '!=', DomainStatus::Closed)->exists()
            || Invoice::query()->where('currency', $code)->where('status', InvoiceStatus::Unpaid)->exists()
            || Coupon::query()->where('currency', $code)->exists();
    }

    /** @return list<string> */
    private function rate(): array
    {
        return ['bail', 'required', 'string', 'regex:/^\d{1,10}(\.\d{1,12})?$/D', 'regex:/[1-9]/'];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['rate.regex' => __('Enter a rate above 0, like 120 or 0.0085.')];
    }

    private function done(string $message, string $type = 'success'): RedirectResponse
    {
        Currencies::forget();
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.currencies.index');
    }
}
