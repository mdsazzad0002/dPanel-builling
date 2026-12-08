<?php

namespace App\Services\Billing;

use App\Enums\Currency;
use App\Models\Credit;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What customers have with us. Every change locks the customer, and before any
 * invoice: two changes in another order could wait for each other.
 */
class CreditLedger
{
    /** @return array<string, int> by currency, without those that are empty */
    public function balances(User $user): array
    {
        return array_filter(array_map(intval(...), $user->credits()->toBase()
            ->selectRaw('currency, sum(amount) as total')->groupBy('currency')->orderBy('currency')->pluck('total', 'currency')->all()));
    }

    public function balance(User $user, Currency $currency): int
    {
        return (int) $user->credits()->where('currency', $currency)->sum('amount');
    }

    /** @param int $amount below zero to take it away; never more than there is */
    public function change(User $user, Currency $currency, int $amount, string $reason, ?User $by = null, ?Payment $payment = null): Credit
    {
        return DB::transaction(function () use ($user, $currency, $amount, $reason, $by, $payment): Credit {
            $user = $this->lock($user->id);
            if ($amount < 0 && $this->balance($user, $currency) + $amount < 0) {
                throw new BillingException(__('The customer does not have that much credit.'));
            }

            return $user->credits()->create([
                'currency' => $currency, 'amount' => $amount, 'reason' => $reason, 'payment_id' => $payment?->id, 'created_by' => $by?->id,
            ]);
        });
    }

    /** Call it in a transaction. */
    public function lock(int $userId): User
    {
        return User::query()->lockForUpdate()->findOrFail($userId);
    }
}
