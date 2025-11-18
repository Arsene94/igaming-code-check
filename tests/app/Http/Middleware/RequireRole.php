<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireRole
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        $user = $request->user();
        if (!$user || (!$user->super_user && !$user->hasRole($roles))) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        return $next($request);
    }
}
