<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isApproved() || ! in_array($user->role, User::ROLES, true)) {
            abort(403, 'This account is not authorized to access the application.');
        }

        if ($user->must_change_password
            && ! $request->routeIs('password.first-login', 'password.first-login.update')) {
            if ($request->expectsJson()) {
                abort(403, 'Change your temporary password before continuing.');
            }

            return redirect()->route('password.first-login');
        }

        return $next($request);
    }
}
