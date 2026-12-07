<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Support\Impersonation;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Writes down every change that went through. Comes after the middleware that lets people in. */
class LogActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        // Before the change: it can log this user out, or delete what it is about.
        $user = $request->user();
        $impersonator = Impersonation::by($request);
        $response = $next($request);

        // A refused form is a redirect too; it keeps its exception.
        if (! $request->isMethodSafe() && ($response->exception ?? null) === null && $request->route()?->getName() !== null) {
            ActivityLog::record($user, $request->route()->getName(), $this->subject($request), $impersonator);
        }

        return $response;
    }

    private function subject(Request $request): ?string
    {
        $parts = [];
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            if ($value instanceof Model) {
                $label = $value->getAttribute('number') ?? $value->getAttribute('name') ?? $value->getAttribute('plan_name') ?? $value->getAttribute('subject') ?? $value->getAttribute('code');
                $value = '#'.$value->getKey().(is_scalar($label) ? " {$label}" : '');
            }
            $parts[] = "{$name} ".(is_scalar($value) ? $value : '');
        }

        return $parts === [] ? null : implode(', ', $parts);
    }
}
