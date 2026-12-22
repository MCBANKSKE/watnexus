<?php

use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

// Chat: the page plus the JSON it reads (shared with the mobile app).
Route::get('chat', [Panel\ChatController::class, 'screen'])->name('chat');
Route::prefix('chat')->name('chat.')->controller(Panel\ChatController::class)->group(function () {
    Route::get('numbers', 'numbers')->name('numbers');
    Route::get('conversations', 'index')->name('conversations');
    Route::post('conversations', 'start')->name('start');
    Route::get('conversations/{conversation}', 'show')->name('show');
    Route::patch('conversations/{conversation}', 'update')->name('update');
    Route::get('conversations/{conversation}/messages', 'messages')->name('messages');
    Route::post('conversations/{conversation}/messages', 'reply')->name('reply');
    Route::post('conversations/{conversation}/template', 'sendTemplate')->name('template');
    Route::post('conversations/{conversation}/media', 'sendMedia')->name('media');
    Route::post('conversations/{conversation}/read', 'read')->name('read');
    Route::get('conversations/{conversation}/details', 'details')->name('details');
    Route::post('conversations/{conversation}/block', 'toggleBlocked')->name('block');
    Route::post('conversations/{conversation}/call-permission', 'requestCallPermission')->name('call-permission');
    Route::post('sync-old-chats', 'syncOldChats')->name('sync');
});

// WhatsApp voice calls.
Route::get('calls', [Panel\CallController::class, 'index'])->name('calls');
Route::prefix('calls')->name('calls.')->controller(Panel\CallController::class)->group(function () {
    Route::get('active', 'active')->name('active');
    Route::get('{call}/offer', 'offer')->name('offer');
    Route::get('{call}/answer', 'answer')->name('answer');
    Route::post('{call}/accept', 'accept')->name('accept');
    Route::post('{call}/reject', 'reject')->name('reject');
    Route::post('{call}/hang-up', 'hangUp')->name('hang-up');
    Route::post('start/{conversation}', 'start')->name('start');
});
