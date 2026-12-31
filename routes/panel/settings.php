<?php

use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

Route::middleware('company.admin')->group(function () {
    Route::get('team', [Panel\TeamController::class, 'index'])->name('team');
    Route::post('team/invitations', [Panel\TeamController::class, 'invite'])->name('team.invite');
    Route::post('team/invitations/{invitation}/resend', [Panel\TeamController::class, 'resend'])->name('team.resend');
    Route::delete('team/invitations/{invitation}', [Panel\TeamController::class, 'revoke'])->name('team.revoke');
    Route::post('team/members', [Panel\TeamController::class, 'add'])->name('team.add');
    Route::patch('team/{user}', [Panel\TeamController::class, 'update'])->name('team.update');
    Route::delete('team/{user}', [Panel\TeamController::class, 'destroy'])->name('team.destroy');
});

Route::middleware('company.admin')->group(function () {
    Route::get('billing', [Panel\BillingController::class, 'index'])->name('billing');
    Route::post('billing/pay', [Panel\BillingController::class, 'pay'])->name('billing.pay');
    Route::get('billing/payments/{payment}', [Panel\BillingController::class, 'check'])->name('billing.check');
    Route::post('billing/plan', [Panel\BillingController::class, 'choosePlan'])->name('billing.plan');
    Route::post('billing/numbers', [Panel\BillingController::class, 'saveNumbers'])->name('billing.numbers');
});

Route::middleware('company.admin')->group(function () {
    Route::get('api-keys', [Panel\ApiKeyController::class, 'index'])->name('api-keys.index');
    Route::post('api-keys', [Panel\ApiKeyController::class, 'store'])->name('api-keys.store');
    Route::post('api-keys/webhook', [Panel\ApiKeyController::class, 'webhook'])->name('api-keys.webhook');
    Route::post('api-keys/{key}/rotate', [Panel\ApiKeyController::class, 'rotate'])->name('api-keys.rotate');
    Route::post('api-keys/{key}/sender', [Panel\ApiKeyController::class, 'sender'])->name('api-keys.sender');
    Route::post('api-keys/{key}/toggle', [Panel\ApiKeyController::class, 'toggle'])->name('api-keys.toggle');
    Route::delete('api-keys/{key}', [Panel\ApiKeyController::class, 'destroy'])->name('api-keys.destroy');
});

Route::get('account', [Panel\AccountController::class, 'edit'])->name('account');
Route::put('account/profile', [Panel\AccountController::class, 'profile'])->name('account.profile');
Route::put('account/password', [Panel\AccountController::class, 'password'])->name('account.password');
Route::delete('account', [Panel\AccountController::class, 'destroy'])->name('account.destroy');
