<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CouponController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/coupons/Index', [
            'coupons' => Coupon::query()->withCount('uses')->latest('id')->get()->map(fn (Coupon $coupon) => [
                ...$coupon->only(['id', 'code', 'percent', 'amount', 'currency', 'max_uses', 'is_active', 'uses_count']),
                'expires_at' => $coupon->expires_at?->toIso8601String(),
                'is_expired' => $coupon->expires_at?->isPast() ?? false,
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Coupon, __('Coupon added.'));
    }

    public function edit(Coupon $coupon): Response
    {
        return $this->form($coupon);
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        return $this->save($request, $coupon, __('Coupon saved.'));
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Coupon deleted.')]);

        return to_route('admin.coupons.index');
    }

    private function save(Request $request, Coupon $coupon, string $message): RedirectResponse
    {
        $request->merge(['code' => mb_strtoupper($request->string('code')->trim()->toString())]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/D', Rule::unique('coupons', 'code')->ignore($coupon->id)],
            // "percent", or the currency of a fixed amount.
            'type' => ['required', Rule::in(['percent', ...array_column(Currencies::all(), 'value')])],
            'value' => ['required', 'string', $request->input('type') === 'percent' ? 'regex:/^([1-9]\d?|100)$/D' : 'regex:'.Money::PATTERN],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'once_per_client' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $isPercent = $data['type'] === 'percent';
        if (! $isPercent && Money::toMinor($data['value']) === 0) {
            throw ValidationException::withMessages(['value' => __('The discount must be more than zero.')]);
        }

        $coupon->fill([
            'code' => $data['code'],
            'percent' => $isPercent ? (int) $data['value'] : null,
            'amount' => $isPercent ? null : Money::toMinor($data['value']),
            'currency' => $isPercent ? null : $data['type'],
            'expires_at' => isset($data['expires_on']) ? Date::parse($data['expires_on'])->endOfDay() : null,
            'max_uses' => $data['max_uses'] ?? null,
            'once_per_client' => $request->boolean('once_per_client'),
            'is_active' => $request->boolean('is_active'),
        ])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.coupons.index');
    }

    private function form(?Coupon $coupon): Response
    {
        return Inertia::render('admin/coupons/Edit', [
            'coupon' => $coupon === null ? null : [
                ...$coupon->only(['id', 'code', 'max_uses', 'once_per_client', 'is_active']),
                'type' => $coupon->currency->value ?? 'percent',
                'value' => $coupon->percent !== null ? (string) $coupon->percent : Money::toDecimal((int) $coupon->amount),
                'expires_on' => $coupon->expires_at?->toDateString(),
            ],
            'currencies' => array_column(Currencies::all(), 'value'),
        ]);
    }
}
