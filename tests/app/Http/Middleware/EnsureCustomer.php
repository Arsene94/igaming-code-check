<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Customer;

class EnsureCustomer
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // Respinge tokenuri de "users" (admin) pe rutele clienților
        if (!$user instanceof Customer) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return $next($request);
    }
}
