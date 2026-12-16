<?php

namespace Tests\Feature;

use App\Models\FixedAsset;
use App\Models\Permission;
use App\Models\PrintFormat;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R5-04/05/06: smoke halaman setelah RoleController, PermissionController,
 * QRCodeController, dan DashboardController direfaktor.
 */
class RefactoredControllersSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin();
    }

    private function makeAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin', 'description' => 'test']
        );

        $names = ['manage_roles', 'manage_permissions', 'manage_users', 'manage_fixed_assets', 'view_dashboard'];

        $role->permissions()->syncWithoutDetaching(
            collect($names)->map(fn (string $name) => Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'description' => 'test']
            ))->pluck('id')->all()
        );

        return User::create([
            'name' => 'Admin Refactor',
            'nama_lengkap' => 'Admin Refactor',
            'nip' => 'NIPREF001',
            'username' => 'adminref',
            'email' => 'adminref@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
        ]);
    }

    public function test_dashboard_tampil_dengan_statistik_aset(): void
    {
        FixedAsset::create([
            'kode' => 'AST-DASH-1',
            'nama_fixed_asset' => 'Aset Dashboard',
            'status' => 'aktif',
            'kondisi' => 'baik',
            'pic' => 'PIC Legacy',
        ]);

        $response = $this->actingAs($this->admin)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Sistem Manajemen Aset Rumah Sakit');
        $response->assertDontSee('Perpustakaan');
        $response->assertSee('Total Aset');
        $response->assertSee('PIC Belum Terhubung');

        $stats = $response->viewData('statistics');
        $this->assertSame(1, $stats['total_assets']);
        $this->assertSame(0, $stats['assets_with_pic']);
        $this->assertSame(1, $stats['assets_without_pic']);
    }

    public function test_role_crud_bekerja(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'view_dashboard'],
            ['display_name' => 'view_dashboard', 'description' => 'test']
        );

        $this->actingAs($this->admin)->get('/roles')->assertOk();
        $this->actingAs($this->admin)->get('/roles/create')->assertOk();

        $store = $this->actingAs($this->admin)->post('/roles', [
            'name' => 'operator',
            'display_name' => 'Operator',
            'description' => 'Operator aset',
            'permissions' => [$permission->id],
        ]);

        $store->assertRedirect(route('roles.index'));
        $store->assertSessionHas('success');

        $role = Role::where('name', 'operator')->firstOrFail();
        $this->assertTrue($role->permissions->contains($permission));

        $this->actingAs($this->admin)->get('/roles/'.$role->id.'/edit')->assertOk();

        $update = $this->actingAs($this->admin)->put('/roles/'.$role->id, [
            'name' => 'operator',
            'display_name' => 'Operator Aset',
            'description' => 'Diperbarui',
            'permissions' => [],
        ]);

        $update->assertRedirect(route('roles.index'));
        $this->assertSame('Operator Aset', $role->fresh()->display_name);
        $this->assertCount(0, $role->fresh()->permissions);

        // Nama role wajib unik.
        $this->actingAs($this->admin)->post('/roles', [
            'name' => 'operator',
            'display_name' => 'Duplikat',
        ])->assertSessionHasErrors('name');

        $this->actingAs($this->admin)->delete('/roles/'.$role->id)
            ->assertRedirect(route('roles.index'));

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_permission_crud_bekerja(): void
    {
        $this->actingAs($this->admin)->get('/permissions')->assertOk();
        $this->actingAs($this->admin)->get('/permissions/create')->assertOk();

        $store = $this->actingAs($this->admin)->post('/permissions', [
            'name' => 'export_assets',
            'display_name' => 'Export Aset',
            'description' => 'Boleh export',
        ]);

        $store->assertRedirect(route('permissions.index'));
        $permission = Permission::where('name', 'export_assets')->firstOrFail();

        $this->actingAs($this->admin)->get('/permissions/'.$permission->id.'/edit')->assertOk();

        $this->actingAs($this->admin)->put('/permissions/'.$permission->id, [
            'name' => 'export_assets',
            'display_name' => 'Export Data Aset',
        ])->assertRedirect(route('permissions.index'));

        $this->assertSame('Export Data Aset', $permission->fresh()->display_name);

        $this->actingAs($this->admin)->delete('/permissions/'.$permission->id)
            ->assertRedirect(route('permissions.index'));

        $this->assertDatabaseMissing('permissions', ['id' => $permission->id]);
    }

    public function test_qr_code_aset_dan_unduhan_bekerja(): void
    {
        $asset = FixedAsset::create([
            'kode' => 'AST/QR 01',
            'nama_fixed_asset' => 'Aset QR',
            'status' => 'aktif',
            'kondisi' => 'baik',
        ]);

        $image = $this->get('/qr/asset/'.$asset->id.'?format=svg');
        $image->assertOk();
        $this->assertSame('image/svg+xml', $image->headers->get('Content-Type'));
        $this->assertStringContainsString('asset_AST_QR_01_qrcode.svg', (string) $image->headers->get('Content-Disposition'));

        $download = $this->get('/qr/asset/'.$asset->id.'/download');
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        // Parameter di luar rentang ditolak validasi.
        $this->get('/qr/asset/'.$asset->id.'?size=9999')->assertSessionHasErrors('size');
    }

    public function test_qr_generate_url_bebas(): void
    {
        $response = $this->get('/qr/generate?url='.urlencode('https://example.test/aset/1').'&format=svg');

        $response->assertOk();
        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));

        $this->get('/qr/generate')->assertSessionHasErrors('url');
    }

    public function test_halaman_cetak_qr_memakai_format_default(): void
    {
        PrintFormat::create([
            'code' => '6x5',
            'name' => 'Label 6x5',
            'width_cm' => 6,
            'height_cm' => 5,
            'is_default' => true,
            'is_active' => true,
        ]);

        $asset = FixedAsset::create([
            'kode' => 'AST-PRINT-1',
            'nama_fixed_asset' => 'Aset Cetak',
            'status' => 'aktif',
            'kondisi' => 'baik',
        ]);

        $response = $this->get('/qr/asset/'.$asset->id.'/print');

        $response->assertOk();
        $this->assertSame('text/html; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Aset Cetak', $response->getContent());
    }

    public function test_semua_template_cetak_qr_dapat_dirender(): void
    {
        $formats = [
            '6x5' => [6, 5],
            '5x3' => [5, 3],
            '5x2.5' => [5, 2.5],
            '5x2' => [5, 2],
        ];

        foreach ($formats as $code => [$width, $height]) {
            PrintFormat::create([
                'code' => $code,
                'name' => 'Label '.$code,
                'width_cm' => $width,
                'height_cm' => $height,
                'is_default' => $code === '6x5',
                'is_active' => true,
            ]);
        }

        $asset = FixedAsset::create([
            'kode' => 'AST-PRINT-ALL',
            'nama_fixed_asset' => 'Aset Cetak Semua Format',
            'status' => 'aktif',
            'kondisi' => 'baik',
        ]);

        foreach (array_keys($formats) as $code) {
            $response = $this->get('/qr/asset/'.$asset->id.'/print?format='.$code);

            $response->assertOk();
            $this->assertStringContainsString('Aset Cetak Semua Format', $response->getContent());
            $this->assertStringContainsString('<svg', $response->getContent());
            $this->assertStringNotContainsString('QR Code generation failed', $response->getContent());
        }
    }
}
