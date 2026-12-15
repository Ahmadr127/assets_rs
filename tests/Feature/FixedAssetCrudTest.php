<?php

namespace Tests\Feature;

use App\Models\AssetCondition;
use App\Models\AssetStatus;
use App\Models\AssetType;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R1-07: baseline CRUD aset lewat HTTP.
 *
 * Fokus: kontrak route/controller/request/service/response tetap sama setelah
 * refactor, termasuk aturan D5 (PIC hanya berubah lewat serah terima).
 */
class FixedAssetCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('Admin Aset', 'admin');
    }

    private function makeUser(string $nama, string $roleName = 'user'): User
    {
        static $sequence = 0;
        $sequence++;

        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['display_name' => ucfirst($roleName), 'description' => 'test']
        );

        if ($roleName === 'admin') {
            $permissions = collect(['manage_fixed_assets', 'view_dashboard'])
                ->map(fn (string $name) => Permission::firstOrCreate(
                    ['name' => $name],
                    ['display_name' => $name, 'description' => 'test']
                ));

            $role->permissions()->syncWithoutDetaching($permissions->pluck('id')->all());
        } else {
            $dashboard = Permission::firstOrCreate(
                ['name' => 'view_dashboard'],
                ['display_name' => 'view_dashboard', 'description' => 'test']
            );

            $role->permissions()->syncWithoutDetaching([$dashboard->id]);
        }

        return User::create([
            'name' => $nama,
            'nama_lengkap' => $nama,
            'nip' => 'NIP'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
            'username' => 'crud'.$sequence,
            'email' => 'crud'.$sequence.'@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
        ]);
    }

    /**
     * Status/kondisi default sudah di-seed migration, jadi pakai firstOrCreate.
     */
    private function makeStatus(string $name, string $slug): AssetStatus
    {
        return AssetStatus::firstOrCreate(['slug' => $slug], ['name' => $name]);
    }

    private function makeCondition(string $name, string $slug): AssetCondition
    {
        return AssetCondition::firstOrCreate(['slug' => $slug], ['name' => $name]);
    }

    private function makeAsset(array $attributes = []): FixedAsset
    {
        return FixedAsset::create(array_merge([
            'kode' => 'AST-'.str()->random(8),
            'nama_fixed_asset' => 'Aset Uji',
            'status' => 'aktif',
            'kondisi' => 'baik',
        ], $attributes));
    }

    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'nama_fixed_asset' => 'Monitor Pasien',
            'kode' => 'AST-MON-'.str()->random(5),
            'kode_manual' => 'MAN-'.str()->random(5),
            'taksiran_umur' => 5,
            'nilai_awal' => 7500000,
            'efektif_mulai' => '2026-01-15',
            'asset_type_id_text' => 'Peralatan Medis',
            'location_id_text' => 'ICU',
            'status_id_text' => 'Aktif',
            'condition_id_text' => 'Baik',
            'code_type' => 'ELK-01',
            'serial_number' => 'SN-'.str()->random(6),
            'harus_dicek_fisik' => 1,
        ], $overrides);
    }

    public function test_index_menampilkan_aset_dan_pic_terhubung(): void
    {
        $unit = Unit::create(['kode_unit' => 'U-ICU', 'nama_unit' => 'ICU', 'status_unit' => 'aktif']);
        $pic = $this->makeUser('Perawat ICU');
        $pic->update(['unit_id' => $unit->id]);

        $this->makeAsset([
            'nama_fixed_asset' => 'Ventilator',
            'pic' => $pic->display_name,
            'pic_user_id' => $pic->id,
        ]);

        $response = $this->actingAs($this->admin)->get('/fixed-assets');

        $response->assertOk();
        $response->assertSee('Ventilator');
        $response->assertSee('Perawat ICU');
        $response->assertSee('ICU');
    }

    public function test_filter_status_kondisi_dan_pic_status_bekerja(): void
    {
        $aktif = $this->makeStatus('Aktif', 'aktif');
        $maintenance = $this->makeStatus('Maintenance', 'maintenance');
        $baik = $this->makeCondition('Baik', 'baik');
        $rusak = $this->makeCondition('Rusak Berat', 'rusak_berat');

        $pic = $this->makeUser('Teknisi');

        $this->makeAsset([
            'nama_fixed_asset' => 'Aset Aktif Baik',
            'status_id' => $aktif->id,
            'condition_id' => $baik->id,
            'pic_user_id' => $pic->id,
            'pic' => $pic->display_name,
        ]);

        $this->makeAsset([
            'nama_fixed_asset' => 'Aset Maintenance Rusak',
            'status_id' => $maintenance->id,
            'condition_id' => $rusak->id,
        ]);

        $this->makeAsset([
            'nama_fixed_asset' => 'Aset Legacy Teks',
            'pic' => 'Zr. Legacy',
        ]);

        // Nama aset juga muncul sebagai opsi dropdown filter, jadi asersi
        // dilakukan pada koleksi hasil query, bukan pada HTML mentah.
        $byStatus = $this->actingAs($this->admin)->get('/fixed-assets?status_id='.$maintenance->id);
        $byStatus->assertOk();
        $this->assertSame(
            ['Aset Maintenance Rusak'],
            $this->names($byStatus->viewData('fixedAssets'))
        );

        $byCondition = $this->actingAs($this->admin)->get('/fixed-assets?condition_id='.$rusak->id);
        $byCondition->assertOk();
        $this->assertSame(
            ['Aset Maintenance Rusak'],
            $this->names($byCondition->viewData('fixedAssets'))
        );

        $unlinked = $this->actingAs($this->admin)->get('/fixed-assets?pic_status=unlinked');
        $unlinked->assertOk();
        $this->assertSame(
            ['Aset Legacy Teks'],
            $this->names($unlinked->viewData('fixedAssets'))
        );

        $linked = $this->actingAs($this->admin)->get('/fixed-assets?pic_status=linked');
        $linked->assertOk();
        $this->assertSame(
            ['Aset Aktif Baik'],
            $this->names($linked->viewData('fixedAssets'))
        );
    }

    /**
     * @return array<int, string>
     */
    private function names(mixed $paginator): array
    {
        return collect($paginator->items())
            ->pluck('nama_fixed_asset')
            ->sort()
            ->values()
            ->all();
    }

    public function test_form_create_dan_edit_dapat_dirender(): void
    {
        $asset = $this->makeAsset(['nama_fixed_asset' => 'Aset Form']);

        // Form memakai input teks PIC seperti form lama (bukan user picker).
        $this->actingAs($this->admin)->get('/fixed-assets/create')
            ->assertOk()
            ->assertSee('name="pic"', false)
            ->assertDontSee('userPicker');

        $this->actingAs($this->admin)->get('/fixed-assets/'.$asset->id.'/edit')
            ->assertOk()
            ->assertSee('Aset Form')
            ->assertSee('name="pic"', false);
    }

    public function test_store_membuat_aset_dari_field_teks_master_dan_pic(): void
    {
        $pic = $this->makeUser('PIC Baru Store');
        $status = $this->makeStatus('Aktif', 'aktif');
        $condition = $this->makeCondition('Baik', 'baik');

        $payload = $this->storePayload([
            'status_id' => $status->id,
            'condition_id' => $condition->id,
            'pic_user_id' => $pic->id,
        ]);

        $response = $this->actingAs($this->admin)->post('/fixed-assets', $payload);

        $response->assertRedirect(route('fixed-assets.index'));
        $response->assertSessionHas('success');

        $asset = FixedAsset::where('kode', $payload['kode'])->firstOrFail();

        $this->assertSame('Monitor Pasien', $asset->nama_fixed_asset);
        $this->assertSame($pic->id, $asset->pic_user_id);
        $this->assertSame('PIC Baru Store', $asset->pic);
        $this->assertSame('PIC Baru Store', $asset->pic_display);

        // Master baru dibuat dari field *_text dan kolom legacy ikut terisi.
        $this->assertNotNull($asset->asset_type_id);
        $this->assertSame('Peralatan Medis', AssetType::find($asset->asset_type_id)?->name);
        $this->assertSame('Peralatan Medis', $asset->tipe_fixed_asset);

        $this->assertNotNull($asset->location_id);
        $this->assertSame('ICU', Location::find($asset->location_id)?->name);
        $this->assertSame('ICU', $asset->lokasi);

        $this->assertTrue($asset->harus_dicek_fisik);
        $this->assertSame('2026-01-15', $asset->efektif_mulai->toDateString());
    }

    public function test_store_menolak_pic_yang_tidak_ada_di_tabel_user_aset(): void
    {
        $payload = $this->storePayload(['pic_user_id' => 999999]);

        $response = $this->actingAs($this->admin)->post('/fixed-assets', $payload);

        $response->assertSessionHasErrors('pic_user_id');
        $this->assertDatabaseMissing('fixed_assets', ['kode' => $payload['kode']]);
    }

    public function test_update_mengubah_data_termasuk_teks_pic(): void
    {
        $picLama = $this->makeUser('PIC Lama');

        $asset = $this->makeAsset([
            'nama_fixed_asset' => 'Nama Sebelum',
            'pic' => $picLama->display_name,
            'pic_user_id' => $picLama->id,
        ]);

        $response = $this->actingAs($this->admin)->put('/fixed-assets/'.$asset->id, [
            'nama_fixed_asset' => 'Nama Sesudah',
            'kode' => $asset->kode,
            'pic' => 'PIC Lain',
            'harus_dicek_fisik' => 0,
        ]);

        $response->assertRedirect(route('fixed-assets.index'));
        $response->assertSessionHas('success');

        $asset->refresh();

        $this->assertSame('Nama Sesudah', $asset->nama_fixed_asset);
        $this->assertFalse($asset->harus_dicek_fisik);

        // Form lama: teks PIC bisa diubah dari form edit. Tautan user dilepas
        // karena teks tidak lagi cocok dengan user sebelumnya.
        $this->assertSame('PIC Lain', $asset->pic);
        $this->assertNull($asset->pic_user_id);
        $this->assertSame('PIC Lain', $asset->pic_display);
    }

    public function test_store_menyimpan_teks_pic_dari_form(): void
    {
        $payload = $this->storePayload(['pic' => 'Ns. Penanggung Jawab']);

        $response = $this->actingAs($this->admin)->post('/fixed-assets', $payload);

        $response->assertRedirect(route('fixed-assets.index'));

        $asset = FixedAsset::where('kode', $payload['kode'])->firstOrFail();

        $this->assertSame('Ns. Penanggung Jawab', $asset->pic);
        $this->assertSame('Ns. Penanggung Jawab', $asset->pic_display);
    }

    public function test_show_dan_show_public_menampilkan_aset(): void
    {
        $pic = $this->makeUser('PIC Show');
        $asset = $this->makeAsset([
            'nama_fixed_asset' => 'Aset Show',
            'pic' => $pic->display_name,
            'pic_user_id' => $pic->id,
        ]);

        $this->actingAs($this->admin)->get('/fixed-assets/'.$asset->id)
            ->assertOk()
            ->assertSee('Aset Show')
            ->assertSee('PIC Show');

        $this->get('/asset/'.$asset->id)
            ->assertOk()
            ->assertSee('Aset Show');
    }

    public function test_destroy_menghapus_aset(): void
    {
        $asset = $this->makeAsset(['nama_fixed_asset' => 'Aset Hapus']);

        $response = $this->actingAs($this->admin)->delete('/fixed-assets/'.$asset->id);

        $response->assertRedirect(route('fixed-assets.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('fixed_assets', ['id' => $asset->id]);
    }

    public function test_role_user_tanpa_permission_aset_tidak_bisa_akses(): void
    {
        $userBiasa = $this->makeUser('User Biasa');

        $this->actingAs($userBiasa)->get('/fixed-assets')->assertForbidden();
        $this->actingAs($userBiasa)->get('/fixed-assets/create')->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/fixed-assets')->assertRedirect('/login');
    }
}
