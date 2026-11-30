<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfessor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check() || ! Auth::user()->isApproved() || ! Auth::user()->isProfessor()) {
            if (Auth::check()) {
                AuditLog::record('privilege.escalation.denied', null, [
                    'route' => $request->route()?->getName(),
                    'method' => $request->method(),
                    'actor_role' => Auth::user()->role,
                ], 'denied', (int) Auth::id());
            }

            abort(403, 'Only professors can access this area.');
        }

        return $next($request);
    }
}
