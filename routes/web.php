<?php

use App\Http\Controllers\Client\DashboardController;
use App\Http\Controllers\Client\DnsController;
use App\Http\Controllers\Client\DomainController;
use App\Http\Controllers\Client\InvoiceController;
use App\Http\Controllers\Client\SearchController;
use App\Http\Controllers\Client\ServiceController;
use App\Http\Controllers\Client\TicketController;
use App\Http\Controllers\Store\CheckoutController;
use App\Http\Controllers\Store\DomainCheckoutController;
use App\Http\Controllers\Store\DomainSearchController;
use App\Http\Controllers\Store\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
// Every search asks the registrars.
Route::get('domains/search', DomainSearchController::class)->middleware('throttle:20,1')->name('domains.search');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');

    Route::get('order/{plan}', [CheckoutController::class, 'show'])->middleware('throttle:60,1')->name('checkout.show');
    Route::post('order/{plan}', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->middleware('throttle:30,1')->name('invoices.pdf');
    Route::post('invoices/{invoice}/pay/{gateway}', [InvoiceController::class, 'pay'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.pay');
    Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.credit');
    Route::post('invoices/{invoice}/claim', [InvoiceController::class, 'claim'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.claim');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('services/{service}', [ServiceController::class, 'show'])->whereNumber('service')->name('services.show');
    Route::post('services/{service}/login', [ServiceController::class, 'login'])->whereNumber('service')->middleware('throttle:20,1')->name('services.login');
    Route::post('services/{service}/power', [ServiceController::class, 'power'])->whereNumber('service')->middleware('throttle:20,1')->name('services.power');
    Route::post('services/{service}/upgrade', [ServiceController::class, 'upgrade'])->whereNumber('service')->middleware('throttle:10,1')->name('services.upgrade');

    Route::prefix('services/{service}/dns')->whereNumber('service')->name('services.dns.')->middleware('throttle:60,1')->group(function () {
        Route::get('/', [DnsController::class, 'index'])->name('index');
        Route::get('{zone}', [DnsController::class, 'show'])->where('zone', '[A-Za-z0-9-]+')->name('show');
        Route::post('{zone}/records', [DnsController::class, 'store'])->where('zone', '[A-Za-z0-9-]+')->name('store');
        Route::put('{zone}/records/{record}', [DnsController::class, 'update'])->where('zone', '[A-Za-z0-9-]+')->whereNumber('record')->name('update');
        Route::delete('{zone}/records/{record}', [DnsController::class, 'destroy'])->where('zone', '[A-Za-z0-9-]+')->whereNumber('record')->name('destroy');
    });

    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('tickets', [TicketController::class, 'store'])->middleware('throttle:10,1')->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('tickets/{ticket}/replies', [TicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:10,1')->name('tickets.reply');
    Route::post('tickets/{ticket}/close', [TicketController::class, 'close'])->whereNumber('ticket')->name('tickets.close');

    Route::get('domains/order', [DomainCheckoutController::class, 'show'])->middleware('throttle:60,1')->name('domains.order.show');
    Route::post('domains/order', [DomainCheckoutController::class, 'store'])->middleware('throttle:10,1')->name('domains.order.store');
    Route::get('domains', [DomainController::class, 'index'])->name('domains.index');
    Route::prefix('domains/{domain}')->whereNumber('domain')->name('domains.')->group(function () {
        Route::get('/', [DomainController::class, 'show'])->name('show');
        Route::middleware('throttle:10,1')->group(function () {
            Route::put('nameservers', [DomainController::class, 'nameservers'])->name('nameservers');
            Route::put('auto-renew', [DomainController::class, 'autoRenew'])->name('auto-renew');
            Route::post('renew', [DomainController::class, 'renew'])->name('renew');
            // With these two a thief could take the domain away.
            Route::put('lock', [DomainController::class, 'lock'])->middleware('password.confirm')->name('lock');
            Route::post('code', [DomainController::class, 'code'])->middleware('password.confirm')->name('code');
        });
    });
});

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
