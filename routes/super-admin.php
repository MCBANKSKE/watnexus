<?php

use App\Http\Controllers\SuperAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('super-admin')->name('sa.')->middleware(['auth', 'role:super_admin', 'inertia'])->group(function () {
    Route::get('/', SuperAdmin\OverviewController::class)->name('overview');
    Route::get('health', [SuperAdmin\HealthController::class, 'index'])->name('health');
    Route::post('health/retry/{uuid?}', [SuperAdmin\HealthController::class, 'retry'])->name('health.retry');
    Route::delete('health/jobs/{uuid}', [SuperAdmin\HealthController::class, 'forget'])->name('health.forget');

    $slugs = implode('|', array_keys(\App\SuperAdmin\Registry::RESOURCES));
    Route::controller(SuperAdmin\ResourceController::class)->where(['resource' => $slugs])->group(function () {
        Route::get('{resource}', 'index')->name('index');
        Route::get('{resource}/create', 'create')->name('create');
        Route::post('{resource}', 'store')->name('store');
        Route::post('{resource}/bulk/{action}', 'bulk')->name('bulk');
        Route::get('{resource}/{id}', 'show')->name('show');
        Route::get('{resource}/{id}/edit', 'edit')->name('edit');
        Route::put('{resource}/{id}', 'update')->name('update');
        Route::post('{resource}/{id}/actions/{action}', 'action')->name('action');
    });
});
