<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autentikasi API memakai HTTP Basic (username + password).
 *
 * Tidak ada token yang diterbitkan. Setiap request API membawa kredensial
 * Basic dan diverifikasi oleh middleware `auth.api.basic`.
 */
class AuthApiController extends Controller
{
    /**
     * GET /api/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['unit', 'role']);

        return ApiResponse::success(
            (new UserResource($user))->toArray($request),
            'Profil user'
        );
    }
}
