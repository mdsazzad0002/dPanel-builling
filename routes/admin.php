<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AutomationSettingController;
use App\Http\Controllers\Admin\BillingSettingController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CurrencyController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\DomainSettingController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\IpAddressController;
use App\Http\Controllers\Admin\LoginSettingController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\ServerController;
use App\Http\Controllers\Admin\ServerRevokeController;
use App\Http\Controllers\Admin\ServerSyncController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\TldController;
use App\Http\Controllers\Admin\TransferController;
use App\Http\Controllers\Admin\VpsPackageController;
use App\Http\Middleware\LogActivity;
use Illuminate\Support\Facades\Route;

// Staff answer tickets; everything else is for administrators.
Route::middleware(['auth', 'verified', 'staff', LogActivity::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}/replies', [TicketController::class, 'reply'])->name('tickets.reply');
    Route::put('tickets/{ticket}/assignee', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('tickets/{ticket}/close', [TicketController::class, 'close'])->name('tickets.close');
});

Route::middleware(['auth', 'verified', 'staff:admin', LogActivity::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');
    Route::post('servers/{server}/check', [ServerController::class, 'check'])->middleware('throttle:20,1')->name('servers.check');
    Route::post('servers/{server}/packages', [ServerController::class, 'syncPackages'])->middleware('throttle:20,1')->name('servers.packages.sync');
    Route::resource('servers', ServerController::class);
    Route::get('servers/{server}/sync', [ServerSyncController::class, 'show'])->middleware('throttle:30,1')->name('servers.sync.show');
    Route::post('servers/{server}/sync', [ServerSyncController::class, 'store'])->middleware('throttle:10,1')->name('servers.sync.store');
    Route::get('servers/{server}/revoke', [ServerRevokeController::class, 'show'])->name('servers.revoke.show');
    Route::post('servers/{server}/revoke', [ServerRevokeController::class, 'store'])->name('servers.revoke.store');
    Route::post('servers/{server}/revoke/move', [ServerRevokeController::class, 'move'])->middleware('throttle:10,1')->name('servers.revoke.move');
    Route::post('servers/{server}/vps-packages', [VpsPackageController::class, 'store'])->name('servers.vps-packages.store');
    Route::put('servers/{server}/vps-packages/{package}', [VpsPackageController::class, 'update'])->name('servers.vps-packages.update');
    Route::delete('servers/{server}/vps-packages/{package}', [VpsPackageController::class, 'destroy'])->name('servers.vps-packages.destroy');
    Route::post('servers/{server}/ip-addresses', [IpAddressController::class, 'store'])->name('servers.ip-addresses.store');
    Route::delete('servers/{server}/ip-addresses/{address}', [IpAddressController::class, 'destroy'])->name('servers.ip-addresses.destroy');
    Route::resource('plans', PlanController::class)->except('show');
    Route::resource('coupons', CouponController::class)->except('show');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('invoices.payments.store');
    Route::post('payments/{payment}/approve', [PaymentController::class, 'approve'])->name('payments.approve');
    Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');

    Route::post('payments/{payment}/refunds', [RefundController::class, 'store'])->middleware('throttle:10,1')->name('payments.refund');
    Route::post('refunds/{refund}/decide', [RefundController::class, 'decide'])->name('refunds.decide');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::put('customers/{customer}/role', [CustomerController::class, 'role'])->name('customers.role');
    Route::post('customers/{customer}/login', [CustomerController::class, 'login'])->middleware('throttle:20,1')->name('customers.login');
    Route::post('customers/{customer}/credit', [CustomerController::class, 'credit'])->name('customers.credit');
    Route::get('reports', [ReportController::class, 'show'])->name('reports.show');
    Route::get('reports/export', [ReportController::class, 'export'])->middleware('throttle:10,1')->name('reports.export');
    Route::get('activity', ActivityController::class)->name('activity.index');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('services/{service}', [ServiceController::class, 'show'])->name('services.show');
    Route::post('services/{service}/login', [ServiceController::class, 'login'])->middleware('throttle:20,1')->name('services.login');
    Route::post('services/{service}/retry', [ServiceController::class, 'retry'])->name('services.retry');
    Route::post('services/{service}/suspend', [ServiceController::class, 'suspend'])->name('services.suspend');
    Route::post('services/{service}/restore', [ServiceController::class, 'restore'])->name('services.restore');
    Route::post('services/{service}/terminate', [ServiceController::class, 'terminate'])->name('services.terminate');
    Route::post('services/{service}/plan', [ServiceController::class, 'changePlan'])->name('services.plan');

    Route::post('services/{service}/owner', [ServiceController::class, 'changeOwner'])->name('services.owner');
    Route::post('services/{service}/transfers', [TransferController::class, 'store'])->middleware('throttle:20,1')->name('transfers.store');

    Route::get('transfers', [TransferController::class, 'index'])->name('transfers.index');
    Route::post('transfers/{transfer}/again', [TransferController::class, 'again'])->name('transfers.again');
    Route::post('transfers/{transfer}/confirm', [TransferController::class, 'confirm'])->name('transfers.confirm');
    Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');
    Route::post('transfers/{transfer}/close', [TransferController::class, 'close'])->name('transfers.close');

    Route::get('domains', [DomainController::class, 'index'])->name('domains.index');
    Route::get('domains/{domain}', [DomainController::class, 'show'])->name('domains.show');
    Route::post('domains/{domain}/sync', [DomainController::class, 'sync'])->middleware('throttle:20,1')->name('domains.sync');
    Route::post('domains/{domain}/close', [DomainController::class, 'close'])->name('domains.close');
    Route::put('domains/{domain}/nameservers', [DomainController::class, 'nameservers'])->name('domains.nameservers');
    Route::post('domain-orders/{order}/retry', [DomainController::class, 'retry'])->name('domain-orders.retry');
    Route::post('domain-orders/{order}/done', [DomainController::class, 'done'])->name('domain-orders.done');
    Route::resource('tlds', TldController::class)->except('show');
    Route::get('domain-settings', [DomainSettingController::class, 'edit'])->name('domain-settings.edit');
    Route::put('domain-settings', [DomainSettingController::class, 'update'])->name('domain-settings.update');
    Route::put('domain-settings/registrars/{registrar}', [DomainSettingController::class, 'registrar'])->name('domain-settings.registrar');
    Route::post('domain-settings/registrars/{registrar}/test', [DomainSettingController::class, 'test'])->middleware('throttle:10,1')->name('domain-settings.test');

    Route::get('billing', [BillingSettingController::class, 'edit'])->name('billing.edit');
    Route::put('billing', [BillingSettingController::class, 'update'])->name('billing.update');
    Route::post('tax-rates', [TaxRateController::class, 'store'])->name('tax-rates.store');
    Route::delete('tax-rates/{rate}', [TaxRateController::class, 'destroy'])->name('tax-rates.destroy');
    Route::put('billing/gateways/{gateway}', [BillingSettingController::class, 'gateway'])->name('billing.gateway');

    Route::post('currencies/{currency}/main', [CurrencyController::class, 'main'])->name('currencies.main');
    Route::resource('currencies', CurrencyController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::get('automation', [AutomationSettingController::class, 'edit'])->name('automation.edit');
    Route::put('automation', [AutomationSettingController::class, 'update'])->name('automation.update');
    Route::get('emails', [EmailTemplateController::class, 'index'])->name('emails.index');
    Route::get('emails/{template}', [EmailTemplateController::class, 'edit'])->where('template', '[a-z_]+')->name('emails.edit');
    Route::put('emails/{template}', [EmailTemplateController::class, 'update'])->where('template', '[a-z_]+')->name('emails.update');
    Route::delete('emails/{template}', [EmailTemplateController::class, 'destroy'])->where('template', '[a-z_]+')->name('emails.destroy');

    Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    Route::get('login-settings', [LoginSettingController::class, 'edit'])->name('login-settings.edit');
    Route::put('login-settings', [LoginSettingController::class, 'update'])->name('login-settings.update');
});
