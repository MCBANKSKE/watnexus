<?php

namespace App\Http\Controllers;

use App\Services\Admin\ImpersonationService;

class ImpersonationController extends Controller
{
    /** Return to the super admin account. */
    public function stop(ImpersonationService $impersonation)
    {
        $admin = $impersonation->stop();

        return $admin
            ? redirect('/super-admin/companies')->with('status', 'You are back in your super admin account.')
            : redirect('/');
    }
}
