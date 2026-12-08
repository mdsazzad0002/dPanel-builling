<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** An administrator in a customer's account may not change how that customer logs in, and leaves a trace. */
class GuardImpersonation
{
    private const CLOSED = ['settings/profile', 'settings/password', 'user/*', 'phone', 'phone/*', 'auth/*'];

    public function __construct(private readonly LogActivity $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Impersonation::by($request) === null || $request->user() === null || $request->isMethodSafe()) {
            return $next($request);
        }
        if ($request->is(...self::CLOSED)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Only the customer can change this.')]);

            return back(303);
        }

        return $this->log->handle($request, $next);
    }
}
