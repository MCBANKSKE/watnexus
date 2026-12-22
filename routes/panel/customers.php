<?php

use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

Route::post('contacts/bulk', [Panel\ContactController::class, 'bulk'])->name('contacts.bulk');
Route::get('contacts/google', [Panel\GoogleContactsController::class, 'redirect'])->name('contacts.google');
Route::get('contacts/google/callback', [Panel\GoogleContactsController::class, 'callback'])->name('contacts.google.callback');
Route::post('contacts/google/import', [Panel\GoogleContactsController::class, 'import'])->name('contacts.google.import');
Route::delete('contacts/google', [Panel\GoogleContactsController::class, 'discard'])->name('contacts.google.discard');
Route::post('contacts/import', [Panel\ContactController::class, 'import'])->name('contacts.import');
Route::resource('contacts', Panel\ContactController::class)->except('show');

Route::get('contact-lists/{contact_list}/candidates', [Panel\ContactListController::class, 'candidates'])->name('contact-lists.candidates');
Route::post('contact-lists/{contact_list}/attach', [Panel\ContactListController::class, 'attach'])->name('contact-lists.attach');
Route::post('contact-lists/{contact_list}/detach', [Panel\ContactListController::class, 'detach'])->name('contact-lists.detach');
Route::resource('contact-lists', Panel\ContactListController::class)->except('create', 'edit');
