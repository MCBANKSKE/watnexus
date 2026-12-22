<?php

/*
|--------------------------------------------------------------------------
| Company dashboard (/admin) — the WatNexus web app (Inertia + Vue)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('app.')
    ->middleware(['auth', 'company.setup', 'verified', 'role:admin', 'web.company', 'inertia'])
    ->group(function () {
        Route::get('/', Panel\DashboardController::class)->name('dashboard');
        Route::post('payment-method-added', [Panel\DashboardController::class, 'confirmPaymentMethod'])->middleware('company.admin')->name('payment-method-added');

        require __DIR__.'/panel/chat.php';
        require __DIR__.'/panel/customers.php';
        require __DIR__.'/panel/messaging.php';
        require __DIR__.'/panel/whatsapp.php';
        require __DIR__.'/panel/settings.php';
    });
