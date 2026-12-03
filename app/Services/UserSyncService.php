<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi user & unit dari sistem-user (db_user) ke tabel lokal db_asset.
 *
 * Prinsip:
 * - `db_asset.users` dan `db_asset.units` adalah replika; sumber kebenaran tetap db_user.
 * - Password lokal yang sudah ada TIDAK ditimpa.
 * - `role_id` lokal dipertahankan (dikelola di assets_rs, tidak ada di sumber).
 * - User yang hilang di sumber tidak dihapus otomatis; hanya dilaporkan.
 *
 * Dua jalur pemakaian:
 * - `sync()`  : salin seluruh user/unit (command `users:sync`, tombol di UI).
 * - `pullUser()` : salin satu user saat login (just-in-time) agar user baru di
 *   sistem-user tidak perlu menunggu command manual dijalankan.
 */
class UserSyncService
{
    private const UNAVAILABLE_CACHE_KEY = 'users-sync:source-unavailable';

    /**
     * Apakah sinkronisasi dari sistem-user diaktifkan.
     */
    public function enabled(): bool
    {
        return (bool) config('users.enabled', true);
    }

    /**
     * Apakah sumber (db_user) bisa dihubungi saat ini.
     *
     * Kegagalan koneksi di-cache sementara agar login tidak menunggu timeout
     * berulang kali ketika database sumber sedang mati.
     */
    public function available(): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        return ! Cache::has(self::UNAVAILABLE_CACHE_KEY);
    }

    private function markUnavailable(\Throwable $exception): void
    {
        $cooldown = (int) config('users.unavailable_cooldown', 60);

        Cache::put(self::UNAVAILABLE_CACHE_KEY, true, now()->addSeconds(max(1, $cooldown)));

        Log::warning('Sinkronisasi user: sumber tidak tersedia', [
            'error' => $exception->getMessage(),
        ]);
    }

    /**
     * Apakah login boleh menarik user dari sistem-user (just-in-time).
     */
    public function jitEnabled(): bool
    {
        return $this->enabled() && (bool) config('users.jit_enabled', true);
    }

    /**
     * Ambil satu baris user dari sistem-user berdasarkan email/username.
     *
     * Hanya membaca; tidak menulis apa pun ke tabel lokal. Pemanggil wajib
     * memverifikasi password lebih dulu sebelum memanggil `pullUser()`, supaya
     * percobaan login yang gagal tidak meninggalkan baris user baru.
     *
     * Mengembalikan null bila user tidak ada di sumber, sinkronisasi dimatikan,
     * atau sumber tidak dapat dihubungi.
     */
    public function sourceUser(string $login): ?object
    {
        if (! $this->available()) {
            return null;
        }

        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        try {
            return DB::connection('shared')
                ->table('users')
                ->where($field, $login)
                ->first();
        } catch (\Throwable $exception) {
            $this->markUnavailable($exception);

            return null;
        }
    }

    /**
     * Salin satu baris sumber ke tabel lokal (just-in-time).
     *
     * Bila user sudah ada (mis. dua login bersamaan), baris lokal dipakai apa
     * adanya sehingga password lokal tidak pernah ditimpa.
     */
    public function pullUser(object $source): ?User
    {
        $existing = User::find($source->id);

        if ($existing) {
            return $existing;
        }

        $this->copyUser($source, password: $this->sourcePassword($source));

        return User::find($source->id);
    }

    /**
     * Hash password user di sistem-user, bila sumber bisa dihubungi.
     *
     * Dipakai login untuk memverifikasi user yang baris lokalnya sudah ada
     * tetapi hash-nya tidak dikenal (mis. sisa sinkronisasi lama yang memakai
     * password acak).
     */
    public function sourcePasswordHash(int $userId): ?string
    {
        if (! $this->available()) {
            return null;
        }

        try {
            $hash = DB::connection('shared')
                ->table('users')
                ->where('id', $userId)
                ->value('password');
        } catch (\Throwable $exception) {
            $this->markUnavailable($exception);

            return null;
        }

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    /**
     * @return array<string, int>
     */
    public function sync(bool $dryRun = false): array
    {
        $stats = [
            'units_created' => 0,
            'units_updated' => 0,
            'units_unchanged' => 0,
            'users_created' => 0,
            'users_updated' => 0,
            'users_unchanged' => 0,
            'users_missing' => 0,
        ];

        $sourceUnits = DB::connection('shared')->table('units')->orderBy('id')->get();
        $sourceUsers = DB::connection('shared')->table('users')->orderBy('id')->get();

        $localUnits = Unit::query()->get()->keyBy('id');
        $localUsers = User::query()->get()->keyBy('id');

        $stats['users_missing'] = $localUsers->keys()
            ->diff($sourceUsers->pluck('id'))
            ->count();

        if ($dryRun) {
            foreach ($sourceUnits as $unit) {
                $existing = $localUnits->get($unit->id);
                $stats[$existing === null
                    ? 'units_created'
                    : ($this->unitChanged($existing, $unit) ? 'units_updated' : 'units_unchanged')]++;
            }

            foreach ($sourceUsers as $user) {
                $existing = $localUsers->get($user->id);
                $stats[$existing === null
                    ? 'users_created'
                    : ($this->userChanged($existing, $user) ? 'users_updated' : 'users_unchanged')]++;
            }

            return $stats;
        }

        DB::transaction(function () use ($sourceUnits, $sourceUsers, $localUnits, $localUsers, &$stats) {
            foreach ($sourceUnits as $unit) {
                $payload = [
                    'kode_unit' => $unit->kode_unit,
                    'nama_unit' => $unit->nama_unit,
                    'deskripsi_unit' => $unit->deskripsi_unit,
                    'status_unit' => $unit->status_unit,
                ];

                $existing = $localUnits->get($unit->id);

                if ($existing === null) {
                    Unit::forceCreate(['id' => $unit->id] + $payload);
                    $stats['units_created']++;

                    continue;
                }

                if (! $this->unitChanged($existing, $unit)) {
                    $stats['units_unchanged']++;

                    continue;
                }

                $existing->update($payload);
                $stats['units_updated']++;
            }

            foreach ($sourceUsers as $user) {
                $existing = $localUsers->get($user->id);

                if ($existing === null) {
                    // Password: hash dari sumber disalin apa adanya agar user
                    // dapat langsung login. Bila sumber tidak punya password,
                    // dipakai password acak (tidak bisa login).
                    $this->copyUser($user, password: $this->sourcePassword($user));
                    $stats['users_created']++;

                    continue;
                }

                if (! $this->userChanged($existing, $user)) {
                    $stats['users_unchanged']++;

                    continue;
                }

                // Password dan role_id lokal sengaja tidak disentuh.
                $existing->update($this->userPayload($user));
                $stats['users_updated']++;
            }
        });

        $this->syncSequences();

        return $stats;
    }

    /**
     * Kolom replika yang selalu disalin dari sumber.
     *
     * @return array<string, mixed>
     */
    private function userPayload(object $source): array
    {
        return [
            'name' => $source->nama_lengkap,
            'nama_lengkap' => $source->nama_lengkap,
            'nip' => $source->nip,
            'username' => $source->username,
            'email' => $source->email,
            'unit_id' => $source->unit_id,
            'synced_at' => now(),
        ];
    }

    /**
     * Hash password dari sumber, bila kolomnya tersedia.
     */
    private function sourcePassword(object $source): ?string
    {
        $hash = $source->password ?? null;

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    /**
     * Buat user lokal dari baris sumber.
     *
     * ID disalin apa adanya agar referensi (PIC, handover) tetap konsisten.
     * Password yang diberikan adalah hash jadi; bila null dipakai string acak
     * sehingga user tersebut belum bisa login.
     */
    private function copyUser(object $source, ?string $password = null): User
    {
        return User::forceCreate([
            'id' => $source->id,
            'password' => $password ?? str()->random(32),
            'role_id' => $this->defaultRoleId(),
        ] + $this->userPayload($source));
    }

    /**
     * Role default untuk user hasil sinkronisasi.
     *
     * Role aset hanya dua (`admin`, `user`) dan dikelola di assets_rs. Bila
     * seeder belum pernah dijalankan, role `user` dibuat di sini agar user baru
     * tidak tersalin tanpa role sama sekali.
     */
    private function defaultRoleId(): ?int
    {
        return Role::firstOrCreate(
            ['name' => 'user'],
            ['display_name' => 'Pengguna', 'description' => 'Role untuk pengguna umum']
        )->id;
    }

    private function unitChanged(Unit $existing, object $source): bool
    {
        return $existing->kode_unit !== $source->kode_unit
            || $existing->nama_unit !== $source->nama_unit
            || $existing->deskripsi_unit !== $source->deskripsi_unit
            || $existing->status_unit !== $source->status_unit;
    }

    private function userChanged(User $existing, object $source): bool
    {
        return $existing->nama_lengkap !== $source->nama_lengkap
            || $existing->nip !== $source->nip
            || $existing->username !== $source->username
            || $existing->email !== $source->email
            || (int) $existing->unit_id !== (int) $source->unit_id;
    }

    /**
     * Id user/unit disalin apa adanya dari sumber, sehingga sequence lokal harus
     * dinaikkan agar insert berikutnya tidak bertabrakan.
     */
    private function syncSequences(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['users', 'units'] as $table) {
            DB::statement(
                "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1))"
            );
        }
    }
}
