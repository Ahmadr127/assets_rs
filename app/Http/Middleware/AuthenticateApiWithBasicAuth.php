<?php

namespace App\Http\Middleware;

use App\Services\AuthService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API memakai HTTP Basic (username + password).
 *
 * Tidak ada token dan tidak ada sesi: setiap request membawa header
 * `Authorization: Basic base64(username:password)`. Kredensial diverifikasi
 * lewat jalur yang sama dengan login web (`AuthService::verify`), sehingga
 * aturan password, JIT sync, dan permission tetap konsisten.
 */
class AuthenticateApiWithBasicAuth
{
    public function __construct(private readonly AuthService $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        [$username, $password] = $this->credentials($request);

        if ($username === '' || $password === '') {
            return $this->unauthenticated('Kredensial API diperlukan (username dan password).');
        }

        try {
            $user = $this->auth->verify([
                'login' => $username,
                'password' => $password,
            ]);
        } catch (ValidationException) {
            return $this->unauthenticated('Username atau password salah.');
        }

        // Tanpa login sesi: cukup pasang user pada guard dan request agar
        // `$request->user()`, `auth()->id()`, dan Gate memakai user yang sama.
        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }

    /**
     * @return array{0:string,1:string}
     */
    private function credentials(Request $request): array
    {
        $username = (string) $request->getUser();
        $password = (string) $request->getPassword();

        if ($username !== '' && $password !== '') {
            return [$username, $password];
        }

        // Sebagian konfigurasi Apache/PHP tidak mengisi PHP_AUTH_USER/PW.
        // Fallback: baca dan decode header Authorization secara manual.
        $header = (string) $request->header('Authorization', '');

        if (str_starts_with($header, 'Basic ')) {
            $decoded = base64_decode(substr($header, 6), true);

            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$username, $password] = explode(':', $decoded, 2);
            }
        }

        return [$username, $password];
    }

    private function unauthenticated(string $message): JsonResponse
    {
        return response()
            ->json([
                'success' => false,
                'message' => $message,
            ], 401)
            ->header('WWW-Authenticate', 'Basic realm="assets-rs-api", charset="UTF-8"');
    }
}
