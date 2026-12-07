<?php

namespace App\Http\Controllers\Store;

use App\Enums\BillingCycle;
use App\Enums\PlanCategory;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Tld;
use App\Services\Domains\RegistrarManager;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGateway;
use App\Support\Currencies;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /** Domain endings shown on the home page. */
    private const SHOWN_ENDINGS = 6;

    public function __invoke(Request $request, RegistrarManager $registrars, GatewayManager $gateways): Response
    {
        $plans = Plan::query()->where('is_public', true)->with(['prices', 'servers.packages'])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (Plan $plan) => $plan->canBeMade());
        $currency = Currencies::choose($request);
        $tlds = $registrars->tldsForSale();

        return Inertia::render('store/Home', [
            'plans' => $plans->map(fn (Plan $plan) => [
                ...$plan->only(['id', 'name', 'description', 'is_featured']),
                'category' => $plan->category->value,
                'features' => $plan->features ?? [],
                'limits' => $plan->limits(),
                'prices' => $plan->pricesIn($currency)
                    ->mapWithKeys(fn (PlanPrice $price) => [$price->cycle->value => $price->only(['amount', 'setup_fee'])]),
            ])->filter(fn (array $plan) => $plan['prices']->isNotEmpty())->values(),
            'currency' => $currency->value,
            'currencies' => Currencies::activeCodes(),
            'cycles' => array_map(fn (BillingCycle $cycle) => ['value' => $cycle->value, 'months' => $cycle->months()], BillingCycle::cases()),
            'categories' => array_map(fn (PlanCategory $category) => $category->toArray(), PlanCategory::cases()),
            'sells_domains' => $tlds->isNotEmpty(),
            // Cheapest first is not the point: these are the ones the company put first.
            'endings' => $tlds->map(fn (Tld $tld) => ['tld' => $tld->name, 'register' => $tld->priceIn($currency)?->register])
                ->filter(fn (array $ending) => $ending['register'] !== null)->take(self::SHOWN_ENDINGS)->values(),
            'payment_methods' => array_values(array_map(fn (PaymentGateway $gateway) => $gateway->name(), $gateways->usable($currency))),
        ]);
    }
}
