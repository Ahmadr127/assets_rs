<?php

namespace Tests\Feature;

use App\Models\AssetHandover;
use App\Models\FixedAsset;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\AssetHandoverService;
use App\Services\AuthService;
use App\Services\PicMappingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LocalUserArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function roleId(string $name): int
    {
        $role = Role::firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst($name), 'description' => 'test']
        );

        if ($name === 'admin') {
            $permissions = collect(['manage_users', 'manage_fixed_assets', 'view_dashboard'])
                ->map(fn (string $permission) => \App\Models\Permission::firstOrCreate(
                    ['name' => $permission],
                    ['display_name' => $permission, 'description' => 'test']
                ));

            $role->permissions()->syncWithoutDetaching($permissions->pluck('id')->all());
        }

        return $role->id;
    }

    private function unit(string $nama = 'Rawat Inap'): Unit
    {
        return Unit::create([
            'kode_unit' => 'U'.str()->random(6),
            'nama_unit' => $nama,
            'status_unit' => 'aktif',
        ]);
    }

    private function user(string $nama, ?Unit $unit = null, string $role = 'user'): User
    {
        static $i = 0;
        $i++;

        return User::create([
            'name' => $nama,
            'nama_lengkap' => $nama,
            'nip' => 'NIP'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
            'username' => 'user'.$i,
            'email' => 'user'.$i.'@example.test',
            'password' => 'rahasia123',
            'role_id' => $this->roleId($role),
            'unit_id' => $unit?->id,
        ]);
    }

    private function asset(?User $pic = null): FixedAsset
    {
        return FixedAsset::create([
            'kode' => 'AST-'.str()->random(8),
            'nama_fixed_asset' => 'Aset Uji',
            'pic' => $pic?->display_name,
            'pic_user_id' => $pic?->id,
        ]);
    }

    public function test_pic_user_id_divalidasi_terhadap_tabel_users_lokal(): void
    {
        $user = $this->user('Budi Santoso');

        $valid = validator(
            ['pic_user_id' => $user->id],
            FixedAsset::rules()
        );
        $this->assertTrue($valid->passes(), 'PIC dari tabel users lokal harus lolos validasi.');

        $invalid = validator(
            ['pic_user_id' => $user->id + 999],
            FixedAsset::rules()
        );
        $this->assertTrue($invalid->fails(), 'PIC di luar tabel users harus ditolak.');
    }

    public function test_relasi_pic_user_memakai_model_user_lokal(): void
    {
        $unit = $this->unit('Keperawatan');
        $pic = $this->user('Siti Aminah', $unit);
        $asset = $this->asset($pic);

        $asset->refresh()->load('picUser.unit');

        $this->assertInstanceOf(User::class, $asset->picUser);
        $this->assertSame('Siti Aminah', $asset->picUser->display_name);
        $this->assertSame('Keperawatan', $asset->picUser->unit->nama_unit);
        $this->assertSame('Siti Aminah', $asset->pic_display);
    }

    public function test_pic_display_fallback_ke_teks_lama_bila_belum_terhubung(): void
    {
        $asset = FixedAsset::create([
            'kode' => 'AST-LEGACY',
            'nama_fixed_asset' => 'Aset Legacy',
            'pic' => 'Zr. Dian',
        ]);

        $this->assertNull($asset->pic_user_id);
        $this->assertSame('Zr. Dian', $asset->pic_display);
    }

    public function test_handover_menyimpan_pic_lama_dan_baru_serta_memindahkan_pic(): void
    {
        $unitLama = $this->unit('Gizi');
        $unitBaru = $this->unit('Rawat Jalan');

        $from = $this->user('PIC Lama', $unitLama);
        $to = $this->user('PIC Baru', $unitBaru);

        $asset = $this->asset($from);

        $handover = app(AssetHandoverService::class)->create($asset, [
            'to_user_id' => $to->id,
            'handover_date' => '2026-12-03',
            'notes' => 'uji serah terima',
        ], $from->id);

        $this->assertInstanceOf(AssetHandover::class, $handover);
        $this->assertSame('BAST/2026/0001', $handover->document_number);
        $this->assertSame($from->id, $handover->from_user_id);
        $this->assertSame('PIC Lama', $handover->from_pic_name);
        $this->assertSame($unitLama->id, $handover->from_unit_id);
        $this->assertSame($to->id, $handover->to_user_id);
        $this->assertSame('PIC Baru', $handover->to_pic_name);
        $this->assertSame($unitBaru->id, $handover->to_unit_id);
        $this->assertSame(AssetHandover::STATUS_COMPLETED, $handover->status);

        $asset->refresh();
        $this->assertSame($to->id, $asset->pic_user_id);
        $this->assertSame('PIC Baru', $asset->pic);
    }

    public function test_handover_menolak_pic_baru_yang_sama_dengan_pic_lama(): void
    {
        $pic = $this->user('PIC Sama');
        $asset = $this->asset($pic);

        $this->expectException(ValidationException::class);

        app(AssetHandoverService::class)->create($asset, [
            'to_user_id' => $pic->id,
            'handover_date' => '2026-12-03',
        ], $pic->id);
    }

    public function test_handover_menolak_user_yang_tidak_ada(): void
    {
        $asset = $this->asset();

        $this->expectException(ValidationException::class);

        app(AssetHandoverService::class)->create($asset, [
            'to_user_id' => 999999,
            'handover_date' => '2026-12-03',
        ]);
    }

    public function test_alias_pic_hanya_bisa_mapped_ke_user_lokal(): void
    {
        $user = $this->user('Dewi Lestari');
        $service = app(PicMappingService::class);

        $alias = $service->saveAlias('Zr. Dewi', $user->id, 'mapped');

        $this->assertSame($user->id, $alias->user_id);

        $this->expectException(ValidationException::class);

        $service->saveAlias('Zr. Tidak Ada', 999999, 'mapped');
    }

    public function test_apply_alias_mengisi_pic_user_id_pada_aset_legacy(): void
    {
        $user = $this->user('Rina Wati');
        $asset = FixedAsset::create([
            'kode' => 'AST-ALIAS',
            'nama_fixed_asset' => 'Aset Alias',
            'pic' => 'Zr. Rina',
        ]);

        $service = app(PicMappingService::class);
        $alias = $service->saveAlias('Zr. Rina', $user->id, 'mapped');

        $this->assertSame(1, $service->apply($alias));

        $this->assertSame($user->id, $asset->refresh()->pic_user_id);
    }

    public function test_login_memakai_tabel_users_lokal(): void
    {
        $user = $this->user('Petugas Login');

        $loggedIn = app(AuthService::class)->attempt([
            'login' => $user->username,
            'password' => 'rahasia123',
        ]);

        $this->assertSame($user->id, $loggedIn->id);
        $this->assertTrue(auth()->check());
    }

    public function test_login_menolak_password_salah(): void
    {
        $user = $this->user('Petugas Salah');

        $this->expectException(ValidationException::class);

        app(AuthService::class)->attempt([
            'login' => $user->email,
            'password' => 'password-salah',
        ]);
    }

    public function test_registrasi_publik_tidak_tersedia(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_halaman_users_hanya_menampilkan_user_replika(): void
    {
        $admin = $this->user('Admin Uji', null, 'admin');
        $this->unit('Unit Uji');
        $this->user('User Replika');

        $response = $this->actingAs($admin)->get('/users');

        $response->assertOk();
        $response->assertSee('User Replika');
        $response->assertSee('replika');
    }

    public function test_membuat_user_baru_lewat_ui_ditolak(): void
    {
        $admin = $this->user('Admin Uji 2', null, 'admin');

        // Route create/store user sudah dihapus: user hanya lahir dari users:sync.
        $this->actingAs($admin)->post('/users', [
            'name' => 'User Manual',
            'username' => 'user.manual',
            'email' => 'manual@example.test',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertStatus(405);

        $this->actingAs($admin)->get('/users/create')->assertNotFound();

        $this->assertDatabaseMissing('users', ['username' => 'user.manual']);
    }

    public function test_lookup_users_mengembalikan_user_lokal_dengan_unit(): void
    {
        $admin = $this->user('Admin Lookup', null, 'admin');
        $unit = $this->unit('Laboratorium');
        $this->user('Ahmad Fauzi', $unit);

        $response = $this->actingAs($admin)->getJson('/lookup/users?q=ahmad');

        $response->assertOk();
        $response->assertJsonPath('data.0.nama_lengkap', 'Ahmad Fauzi');
        $response->assertJsonPath('data.0.unit', 'Laboratorium');
    }

    public function test_seeder_hanya_membuat_role_admin_dan_user(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $this->assertSame(
            ['admin', 'user'],
            Role::query()->orderBy('name')->pluck('name')->all()
        );

        // Role user tidak diberi akses kelola aset.
        $userRole = Role::where('name', 'user')->firstOrFail();
        $this->assertFalse($userRole->hasPermission('manage_fixed_assets'));
        $this->assertTrue($userRole->hasPermission('view_dashboard'));
    }
}
