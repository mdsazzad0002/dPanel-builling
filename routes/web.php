<?php

use App\Http\Controllers\Client\DashboardController;
use App\Http\Controllers\Client\InvoiceController;
use App\Http\Controllers\Client\ServiceController;
use App\Http\Controllers\Store\CheckoutController;
use App\Http\Controllers\Store\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('order/{plan}', [CheckoutController::class, 'show'])->middleware('throttle:60,1')->name('checkout.show');
    Route::post('order/{plan}', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->middleware('throttle:30,1')->name('invoices.pdf');
    Route::post('invoices/{invoice}/pay/{gateway}', [InvoiceController::class, 'pay'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.pay');
    Route::post('invoices/{invoice}/claim', [InvoiceController::class, 'claim'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.claim');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('services/{service}', [ServiceController::class, 'show'])->whereNumber('service')->name('services.show');
    Route::post('services/{service}/login', [ServiceController::class, 'login'])->whereNumber('service')->middleware('throttle:20,1')->name('services.login');
    Route::post('services/{service}/upgrade', [ServiceController::class, 'upgrade'])->whereNumber('service')->middleware('throttle:10,1')->name('services.upgrade');
});

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
