<?php

use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

Route::middleware('company.admin')->group(function () {
    Route::post('templates/sync', [Panel\TemplateController::class, 'sync'])->name('templates.sync');
    Route::post('templates/{template}/submit', [Panel\TemplateController::class, 'submit'])->name('templates.submit');
    Route::resource('templates', Panel\TemplateController::class);

    Route::get('campaigns/estimate', [Panel\CampaignController::class, 'estimate'])->name('campaigns.estimate');
    Route::post('campaigns/audience-upload', [Panel\CampaignController::class, 'audienceUpload'])->middleware('throttle:20,1')->name('campaigns.audience-upload');
    Route::get('campaigns/contacts', [Panel\CampaignController::class, 'contactSearch'])->name('campaigns.contacts');
    Route::get('campaigns/{campaign}/stats', [Panel\CampaignController::class, 'stats'])->name('campaigns.stats');
    Route::post('campaigns/{campaign}/send', [Panel\CampaignController::class, 'send'])->name('campaigns.send');
    Route::post('campaigns/{campaign}/cancel-schedule', [Panel\CampaignController::class, 'cancelSchedule'])->name('campaigns.cancel-schedule');
    Route::post('campaigns/{campaign}/duplicate', [Panel\CampaignController::class, 'duplicate'])->name('campaigns.duplicate');
    Route::resource('campaigns', Panel\CampaignController::class);
});

Route::get('history', [Panel\HistoryController::class, 'index'])->name('history');
Route::redirect('conversations', '/admin/history');
