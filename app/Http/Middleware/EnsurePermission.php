<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend authorization gate. Usage on a route: ->middleware('permission:inventory.stock-adjustments.create').
 * Several slugs may be given (comma separated); the user needs ANY of them.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$slugs): Response
    {
        $user = $request->user();

        abort_unless($user && $user->isActive(), 403, 'Your account is not active.');

        foreach ($slugs as $slug) {
            if ($user->hasPermission($slug)) {
                return $next($request);
            }
        }

        abort(403, 'You do not have permission to do this.');
    }
}
