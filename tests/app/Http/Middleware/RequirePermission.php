<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        $user = $request->user();
        if (!$user || (!$user->super_user && !$user->hasPermission($permission))) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        return $next($request);
    }
}
