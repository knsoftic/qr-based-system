<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff, roles and permissions are managed by a Super Admin only, so nobody
 * can grant themselves (or a new account) more than they were given.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isSuperAdmin()) {
            return $next($request);
        }

        abort(403, 'Only a Super Admin can do that.');
    }
}
