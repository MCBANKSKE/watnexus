<?php

/*
|--------------------------------------------------------------------------
| Platform super admin (/super-admin)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\SuperAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('super-admin')
    ->name('sa.')
    ->middleware(['auth', 'role:super_admin', 'inertia'])
    ->group(function () {
    });
