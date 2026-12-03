<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi user aset.
 *
 * Alur:
 * 1. Cari user di tabel lokal `users` (replika).
 * 2. Bila belum ada, tanya `sistem-user` (db_user) dan verifikasi password ke
 *    hash di sana. Hanya bila password cocok, user disalin (just-in-time sync).
 *    Dengan begitu percobaan login yang gagal tidak meninggalkan baris user.
 * 3. Bila baris lokal sudah ada tetapi hash-nya tidak cocok (mis. sisa
 *    sinkronisasi lama yang memakai password acak), hash sumber tetap dipakai
 *    sebagai pembanding terakhir dan disalin ke lokal setelah berhasil.
 *
 * Password lokal yang sudah ada tidak pernah ditimpa.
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
        $user = $this->verify($credentials);

        Auth::login($user, $remember);

        return $user;
    }

    /**
     * Verifikasi kredensial tanpa membuat sesi.
     *
     * Dipakai login web (lalu `Auth::login`) dan login API (lalu buat token
     * Sanctum), sehingga aturan verifikasi hanya ada di satu tempat.
     *
     * @param  array{login:string, password:string}  $credentials
     *
     * @throws ValidationException
     */
    public function verify(array $credentials): User
    {
        $login = trim($credentials['login']);
        $password = $credentials['password'];

        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $user = User::where($field, $login)->first();

        if ($user) {
            $user = $this->verifyExisting($user, $password);
        } else {
            $user = $this->verifyAgainstSource($login, $password);
        }

        if (! $user) {
            throw ValidationException::withMessages([
                'login' => 'Email/Username atau password salah.',
            ]);
        }

        // Rehash otomatis bila algoritma/cost berubah (perilaku standar Laravel).
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => Hash::make($password)])->saveQuietly();
        }

        return $user;
    }

    public function logout(): void
    {
        Auth::logout();
    }

    /**
     * Verifikasi user yang baris lokalnya sudah ada.
     *
     * Hash lokal diutamakan. Bila tidak cocok, hash sumber dicoba; saat cocok,
     * hash sumber disalin ke lokal supaya login berikutnya tidak lagi
     * bergantung pada koneksi sistem-user.
     *
     * Ini menyembuhkan baris lama hasil sinkronisasi versi sebelumnya yang
     * password-nya berupa string acak (tidak ada yang tahu password-nya).
     * Password lokal yang benar-benar dipakai tidak pernah ditimpa, karena
     * jalur ini hanya berjalan setelah hash lokal gagal diverifikasi.
     */
    private function verifyExisting(User $user, string $password): ?User
    {
        if (Hash::check($password, (string) $user->password)) {
            return $user;
        }

        $sourceHash = $this->sync->sourcePasswordHash((int) $user->getKey());

        if ($sourceHash === null || ! Hash::check($password, $sourceHash)) {
            return null;
        }

        $user->forceFill(['password' => $sourceHash])->saveQuietly();

        Log::info('Login: hash password lokal diselaraskan dengan sistem-user', [
            'user_id' => $user->getKey(),
            'username' => $user->username,
        ]);

        return $user;
    }

    /**
     * Verifikasi user yang belum ada di tabel lokal (just-in-time sync).
     *
     * Password diverifikasi ke hash sumber lebih dulu, lalu user disalin.
     */
    private function verifyAgainstSource(string $login, string $password): ?User
    {
        if (! $this->sync->jitEnabled()) {
            return null;
        }

        $source = $this->sync->sourceUser($login);

        if ($source === null) {
            return null;
        }

        // Baris sumber sudah memuat hash password; tidak perlu query kedua.
        $sourceHash = $source->password ?? null;

        if (! is_string($sourceHash) || $sourceHash === '' || ! Hash::check($password, $sourceHash)) {
            return null;
        }

        return $this->sync->pullUser($source);
    }
}
