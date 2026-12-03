<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menambahkan permission khusus untuk dua fitur yang sebelumnya menumpang
 * pada `manage_fixed_assets`:
 *
 * - Mapping PIC  : halaman review alias PIC lama (`/pic-aliases`) + menu sidebar.
 * - Serah terima : pembuatan/peninjauan dokumen serah terima aset.
 *
 * Permission aksi memakai `group = NULL` (mengikuti `manage_fixed_assets`),
 * sedangkan permission menu memakai `group = 'menu'` agar ikut terpilih oleh
 * logika sidebar/`MenuPermissionSeeder`.
 *
 * Migration ini idempoten: aman dijalankan ulang dan tidak menimpa
 * display_name/description yang sudah disesuaikan manual.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{name:string, display_name:string, description:string, group:?string}>
     */
    private array $permissions = [
        [
            'name' => 'manage_pic_mapping',
            'display_name' => 'Kelola Mapping PIC',
            'description' => 'Meninjau dan memetakan teks PIC lama ke user aset',
            'group' => null,
        ],
        [
            'name' => 'menu_pic_mapping',
            'display_name' => 'Menu Mapping PIC',
            'description' => 'Akses menu Mapping PIC di sidebar',
            'group' => 'menu',
        ],
        [
            'name' => 'manage_asset_handovers',
            'display_name' => 'Kelola Serah Terima Aset',
            'description' => 'Membuat, melihat, dan mencetak dokumen serah terima aset',
            'group' => null,
        ],
        [
            'name' => 'menu_asset_handovers',
            'display_name' => 'Menu Serah Terima Aset',
            'description' => 'Akses tombol dan riwayat serah terima aset',
            'group' => 'menu',
        ],
    ];

    public function up(): void
    {
        $now = now();

        foreach ($this->permissions as $permission) {
            // Hanya buat bila belum ada, supaya kustomisasi manual tidak tertimpa.
            $exists = DB::table('permissions')
                ->where('name', $permission['name'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('permissions')->insert([
                'name' => $permission['name'],
                'display_name' => $permission['display_name'],
                'description' => $permission['description'],
                'group' => $permission['group'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->grantToAdmin();
    }

    public function down(): void
    {
        $names = array_column($this->permissions, 'name');

        $permissionIds = DB::table('permissions')
            ->whereIn('name', $names)
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permission')
                ->whereIn('permission_id', $permissionIds)
                ->delete();

            DB::table('permissions')
                ->whereIn('id', $permissionIds)
                ->delete();
        }
    }

    /**
     * Role admin mendapat seluruh permission baru. Role lain tidak diubah
     * (penentuan akses role `user` masih menunggu keputusan terpisah).
     */
    private function grantToAdmin(): void
    {
        $adminRoleId = DB::table('roles')->where('name', 'admin')->value('id');

        if (! $adminRoleId) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', array_column($this->permissions, 'name'))
            ->pluck('id');

        $now = now();

        foreach ($permissionIds as $permissionId) {
            $alreadyGranted = DB::table('role_permission')
                ->where('role_id', $adminRoleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if ($alreadyGranted) {
                continue;
            }

            DB::table('role_permission')->insert([
                'role_id' => $adminRoleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
