<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Impersonation;
use App\Support\LoginTokens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    /** The token only works for the administrator who asked for it, so a copied link is worth nothing. */
    public function start(Request $request, string $token): RedirectResponse
    {
        $found = LoginTokens::use(LoginTokens::CUSTOMER, $token);
        $admin = $request->user();
        abort_if($found === null || $found['by'] !== $admin->id || $found['user']->isStaff(), 404);
        Impersonation::start($request, $admin, $found['user']);

        return to_route('dashboard');
    }

    public function stop(Request $request): RedirectResponse
    {
        $customer = $request->user();
        abort_if(Impersonation::by($request) === null || $customer === null, 404);

        return Impersonation::stop($request) ? to_route('admin.customers.show', $customer) : to_route('login');
    }
}
