<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi user & unit dari sistem-user (db_user) ke tabel lokal db_asset.
 *
 * Prinsip:
 * - `db_asset.users` dan `db_asset.units` adalah replika; sumber kebenaran tetap db_user.
 * - Password TIDAK ditimpa agar login assets_rs tetap berjalan sampai cutover B2.
 * - `role_id` lokal dipertahankan (dikelola di assets_rs, tidak ada di sumber).
 * - User yang hilang di sumber tidak dihapus otomatis; hanya dilaporkan.
 */
class UserSyncService
{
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
            $now = now();
            $defaultRoleId = Role::where('name', 'user')->value('id');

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
                $payload = [
                    'name' => $user->nama_lengkap,
                    'nama_lengkap' => $user->nama_lengkap,
                    'nip' => $user->nip,
                    'username' => $user->username,
                    'email' => $user->email,
                    'unit_id' => $user->unit_id,
                    'synced_at' => $now,
                ];

                $existing = $localUsers->get($user->id);

                if ($existing === null) {
                    // Password acak: user belum bisa login sampai cutover auth (B2).
                    // Role default `user`; role lokal tidak pernah ditimpa sinkronisasi.
                    User::forceCreate([
                        'id' => $user->id,
                        'password' => str()->random(32),
                        'role_id' => $defaultRoleId,
                    ] + $payload);
                    $stats['users_created']++;

                    continue;
                }

                if (! $this->userChanged($existing, $user)) {
                    $stats['users_unchanged']++;

                    continue;
                }

                // Password dan role_id lokal sengaja tidak disentuh.
                $existing->update($payload);
                $stats['users_updated']++;
            }
        });

        $this->syncSequences();

        return $stats;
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
