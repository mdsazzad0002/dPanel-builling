<?php

use App\Http\Controllers\Auth\PhoneController;
use App\Http\Controllers\Auth\SocialLoginController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::prefix('auth/{provider}')->name('social.')->middleware('throttle:20,1')->group(function () {
    Route::get('login', [SocialLoginController::class, 'login'])->middleware('guest')->name('login');
    Route::get('callback', [SocialLoginController::class, 'callback'])->name('callback');

    Route::middleware('auth')->group(function () {
        Route::get('confirm', [SocialLoginController::class, 'confirm'])->name('confirm');
        Route::get('connect', [SocialLoginController::class, 'connect'])->middleware(RequirePassword::class)->name('connect');
        Route::delete('/', [SocialLoginController::class, 'disconnect'])->middleware(RequirePassword::class)->name('disconnect');
    });
});

Route::middleware('auth')->prefix('phone')->name('phone.')->group(function () {
    Route::get('/', [PhoneController::class, 'edit'])->name('edit');
    Route::post('/', [PhoneController::class, 'send'])->middleware('throttle:10,1')->name('send');
    Route::post('verify', [PhoneController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
    Route::delete('/', [PhoneController::class, 'cancel'])->name('cancel');
});
