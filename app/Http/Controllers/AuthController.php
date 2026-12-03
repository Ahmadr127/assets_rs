<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Responses\AuthResponse;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Login lokal memakai tabel users aset (replika sistem-user).
 *
 * Registrasi publik dihapus: user hanya dibuat di aplikasi sistem-user lalu
 * disinkronkan lewat `php artisan users:sync`.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthResponse $response,
    ) {}

    public function showLogin(): View
    {
        return $this->response->loginForm();
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $this->auth->attempt(
            $request->validated(),
            $request->boolean('remember')
        );

        $request->session()->regenerate();

        return $this->response->loggedIn();
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->auth->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->response->loggedOut();
    }
}
