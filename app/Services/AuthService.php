<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi user aset.
 *
 * Alur:
 * 1. Cari user di tabel lokal `users` (replika).
 * 2. Bila belum ada, tanya `sistem-user` (db_user) dan salin user tersebut
 *    (just-in-time sync) supaya user yang dibuat di sistem-user bisa langsung
 *    login tanpa menjalankan `php artisan users:sync` manual.
 * 3. Verifikasi password. Untuk user hasil salinan JIT, hash bcrypt dari
 *    sumber dipakai apa adanya (tidak perlu tahu password plaintext).
 *
 * Password lokal yang sudah ada tidak pernah ditimpa oleh login.
 */
class AuthService
{
    public function __construct(private readonly UserSyncService $sync) {}

    /**
     * @param  array{login:string, password:string, remember?:bool|null}  $credentials
     *
     * @throws ValidationException
     */
    public function attempt(array $credentials, bool $remember = false): User
    {
        $login = trim($credentials['login']);

        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $user = User::where($field, $login)->first();

        // JIT sync: user mungkin sudah ada di sistem-user tapi belum tersalin.
        if (! $user) {
            $user = $this->sync->pullUser($login);
        }

        if (! $user || ! $this->passwordMatches($credentials['password'], $user)) {
            throw ValidationException::withMessages([
                'login' => 'Email/Username atau password salah.',
            ]);
        }

        // Rehash otomatis bila algoritma/cost berubah (perilaku standar Laravel).
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => Hash::make($credentials['password'])])->saveQuietly();
        }

        \Illuminate\Support\Facades\Auth::login($user, $remember);

        return $user;
    }

    public function logout(): void
    {
        \Illuminate\Support\Facades\Auth::logout();
    }

    /**
     * Password lokal selalu diutamakan. Bila user baru disalin dari sistem-user
     * dan hash lokal tidak cocok (mis. sumber sudah mengganti password), hash
     * sumber dipakai sebagai pembanding terakhir.
     */
    private function passwordMatches(string $plain, User $user): bool
    {
        if (Hash::check($plain, (string) $user->password)) {
            return true;
        }

        $sourceHash = $this->sourcePasswordHash($user);

        return $sourceHash !== null && Hash::check($plain, $sourceHash);
    }

    /**
     * Ambil hash password dari sumber, hanya bila sumber bisa dihubungi.
     */
    private function sourcePasswordHash(User $user): ?string
    {
        try {
            $hash = DB::connection('shared')
                ->table('users')
                ->where('id', $user->getKey())
                ->value('password');
        } catch (\Throwable) {
            // Koneksi sumber tidak tersedia: login tetap jalan dengan hash lokal.
            return null;
        }

        return is_string($hash) && $hash !== '' ? $hash : null;
    }
}
