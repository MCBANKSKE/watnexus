<?php

use App\Models\Company;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Live inbox and incoming calls for everyone with access to the company.
Broadcast::channel('company.{companyId}', function ($user, int $companyId) {
    return $user->companies()->where('companies.id', $companyId)->wherePivot('is_active', true)->exists();
});
