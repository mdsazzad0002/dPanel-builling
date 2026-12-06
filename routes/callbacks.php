<?php

use App\Http\Controllers\Webhooks\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

/*
| Called by payment gateways, so without session and CSRF check. SSLCommerz
| sends the customer back with a cross-site POST: the browser leaves out the
| session cookie then, and a new session would log the customer out.
*/
Route::match(['GET', 'POST'], 'payments/{reference}/return', [PaymentCallbackController::class, 'back'])->name('payments.return');
Route::post('webhooks/payments/{gateway}', [PaymentCallbackController::class, 'webhook'])->name('payments.webhook');
