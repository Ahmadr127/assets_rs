<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autentikasi API memakai token Sanctum.
 *
 * Kredensial diverifikasi oleh `AuthService::verify()` — aturan yang sama
 * dengan login web, termasuk just-in-time sync dari sistem-user — lalu
 * diterbitkan Bearer token. Tidak ada sesi yang dibuat.
 */
class AuthApiController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    /**
     * POST /api/login
     *
     * Body: login (username/email), password, device_name (opsional).
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->verify($request->validated());

        // Satu token per perangkat agar bisa dicabut terpisah.
        $device = trim((string) $request->input('device_name', '')) ?: 'api';

        $token = $user->createToken($device);

        $user->load(['unit', 'role']);

        return ApiResponse::success([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user' => (new UserResource($user))->toArray($request),
        ], 'Login berhasil');
    }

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

    /**
     * POST /api/logout
     *
     * Mencabut token yang dipakai pada permintaan ini saja.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Token dicabut');
    }
}
