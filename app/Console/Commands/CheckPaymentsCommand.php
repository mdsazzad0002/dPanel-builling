<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payments\GatewayException;
use App\Services\Payments\PaymentChecker;
use Illuminate\Console\Command;

class CheckPaymentsCommand extends Command
{
    protected $signature = 'billing:check-payments';

    protected $description = 'Ask the gateways about unfinished payments, in case a callback got lost';

    public function handle(PaymentChecker $checker): int
    {
        $payments = Payment::query()->where('status', PaymentStatus::Pending)->where('created_at', '<', now()->subMinutes(5))->lazyById(100);

        foreach ($payments as $payment) {
            try {
                $payment = $checker->check($payment);
                // Without a transaction no money is on its way.
                if ($payment->status === PaymentStatus::Pending && $payment->transaction_id === null && $payment->created_at->lessThan(now()->subDay())) {
                    $checker->giveUp($payment);
                }
            } catch (GatewayException $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
