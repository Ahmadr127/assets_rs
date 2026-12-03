<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Versi API dari middleware `permission`.
 *
 * Bedanya: tidak pernah mengarahkan ke /login, tetapi membalas JSON 401/403
 * agar konsumen API (mobile/sistem lain) dapat menangani sendiri.
 */
class CheckApiPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->hasPermission($permission)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin: '.$permission.'.',
            ], 403);
        }

        return $next($request);
    }
}
