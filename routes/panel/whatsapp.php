<?php

use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

Route::middleware('company.admin')->group(function () {
    Route::get('phone-numbers', [Panel\PhoneNumberController::class, 'index'])->name('phone-numbers.index');
    Route::get('phone-numbers/{number}/chat-link', [Panel\PhoneNumberController::class, 'chatLink'])->name('phone-numbers.chat-link');
    Route::post('phone-numbers/{number}/calling', [Panel\PhoneNumberController::class, 'calling'])->name('phone-numbers.calling');
    Route::post('phone-numbers/{number}/default', [Panel\PhoneNumberController::class, 'makeDefault'])->name('phone-numbers.default');
    Route::post('phone-numbers/{number}/sync-old-chats', [Panel\PhoneNumberController::class, 'syncOldChats'])->name('phone-numbers.sync');
    Route::delete('phone-numbers/{number}', [Panel\PhoneNumberController::class, 'destroy'])->name('phone-numbers.destroy');
});

Route::middleware('company.admin')->group(function () {
    Route::get('whatsapp-accounts', [Panel\WhatsAppAccountController::class, 'index'])->name('whatsapp-accounts.index');
    Route::post('whatsapp-accounts', [Panel\WhatsAppAccountController::class, 'store'])->name('whatsapp-accounts.store');
    Route::put('whatsapp-accounts/{account}', [Panel\WhatsAppAccountController::class, 'update'])->name('whatsapp-accounts.update');
    Route::delete('whatsapp-accounts/{account}', [Panel\WhatsAppAccountController::class, 'destroy'])->name('whatsapp-accounts.destroy');
    Route::post('whatsapp-accounts/{account}/test', [Panel\WhatsAppAccountController::class, 'test'])->name('whatsapp-accounts.test');
    Route::post('whatsapp-accounts/{account}/sync', [Panel\WhatsAppAccountController::class, 'sync'])->name('whatsapp-accounts.sync');
    Route::post('whatsapp-accounts/{account}/disconnect', [Panel\WhatsAppAccountController::class, 'disconnect'])->name('whatsapp-accounts.disconnect');
    Route::post('whatsapp-accounts/{account}/numbers', [Panel\WhatsAppAccountController::class, 'addNumber'])->name('whatsapp-accounts.add-number');
    Route::post('phone-numbers/{number}/send-code', [Panel\WhatsAppAccountController::class, 'sendCode'])->name('phone-numbers.send-code');
    Route::post('phone-numbers/{number}/verify', [Panel\WhatsAppAccountController::class, 'verify'])->name('phone-numbers.verify');
    Route::post('phone-numbers/{number}/deregister', [Panel\WhatsAppAccountController::class, 'deregister'])->name('phone-numbers.deregister');
    Route::get('business-profile', [Panel\BusinessProfileController::class, 'edit'])->name('business-profile');
    Route::post('business-profile', [Panel\BusinessProfileController::class, 'update'])->name('business-profile.update');
});
