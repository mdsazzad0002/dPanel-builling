<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaxRate;
use App\Support\Countries;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TaxRateController extends Controller
{
    /** @return list<mixed> for a percentage such as "7.5" */
    public static function rules(): array
    {
        return ['bail', 'required', 'string', 'regex:'.Money::PATTERN, function (string $attribute, string $value, Closure $fail): void {
            if (Money::toMinor($value) > 10000) {
                $fail(__('The tax cannot be more than 100%.'));
            }
        }];
    }

    /** The same country again changes its tax. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', Rule::in(Countries::codes())],
            'name' => ['nullable', 'string', 'max:30'],
            'rate' => self::rules(),
        ]);
        TaxRate::query()->updateOrCreate(['country' => $data['country']], ['name' => $data['name'] ?? null, 'rate' => Money::toMinor($data['rate'])]);

        return $this->done();
    }

    public function destroy(TaxRate $rate): RedirectResponse
    {
        $rate->delete();

        return $this->done();
    }

    private function done(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.billing.edit');
    }
}
