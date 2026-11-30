<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isApproved() || ! $user->isSuperAdmin()) {
            if ($user) {
                AuditLog::record('privilege.escalation.denied', null, [
                    'route' => $request->route()?->getName(),
                    'method' => $request->method(),
                    'actor_role' => $user->role,
                ], 'denied', (int) $user->getKey());
            }

            abort(403, 'Only super admins can access platform governance.');
        }

        return $next($request);
    }
}
