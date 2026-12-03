<?php

namespace Tests\Feature;

use App\Models\AssetCondition;
use App\Models\AssetStatus;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Form serah terima memakai searchable select untuk semua dropdown:
 * PIC baru, lokasi, kondisi, dan status aset.
 *
 * Penting: endpoint lookup harus dirender sebagai URL relatif. Bila absolut,
 * URL mengikuti APP_URL sehingga fetch dari host lain (mis. 127.0.0.1:8000)
 * gagal dan picker tampak tidak berfungsi.
 */
class HandoverSearchSelectTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FixedAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin', 'description' => 'test']
        );

        $role->permissions()->syncWithoutDetaching(
            collect(['manage_fixed_assets', 'manage_asset_handovers', 'view_dashboard'])->map(fn (string $name) => Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'description' => 'test']
            ))->pluck('id')->all()
        );

        $this->admin = User::create([
            'name' => 'Admin Uji',
            'nama_lengkap' => 'Admin Uji',
            'nip' => 'NIP-ADM',
            'username' => 'admin.uji',
            'email' => 'admin.uji@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
        ]);

        $location = Location::firstOrCreate(['name' => 'Ruang ICU']);
        $condition = AssetCondition::firstOrCreate(['slug' => 'baik'], ['name' => 'Baik']);
        $status = AssetStatus::firstOrCreate(['slug' => 'aktif'], ['name' => 'Aktif']);

        $this->asset = FixedAsset::create([
            'kode' => 'AST-HO-1',
            'nama_fixed_asset' => 'Monitor Uji',
            'location_id' => $location->id,
            'condition_id' => $condition->id,
            'status_id' => $status->id,
        ]);
    }

    public function test_form_serah_terima_tidak_memakai_select_biasa(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets/'.$this->asset->id.'/handovers/create');

        $response->assertOk();

        $html = $response->getContent();

        // Semua dropdown dirender sebagai komponen searchable select.
        $this->assertStringNotContainsString('<select', $html);
        $this->assertSame(4, substr_count($html, 'searchSelect({'));
    }

    public function test_form_serah_terima_memuat_field_yang_dibutuhkan(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets/'.$this->asset->id.'/handovers/create');

        $html = $response->getContent();

        foreach (['to_user_id', 'location_id', 'condition_id', 'status_id', 'handover_date'] as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $html, "Field {$field} tidak ada di form.");
        }
    }

    public function test_picker_pic_memakai_url_lookup_relatif(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets/'.$this->asset->id.'/handovers/create');

        $html = $response->getContent();

        // URL relatif: tidak bergantung pada APP_URL.
        $this->assertStringContainsString('\/lookup\/users', $html);
        $this->assertStringNotContainsString('http://localhost/lookup/users', $html);
    }

    public function test_pilihan_lokasi_dan_status_dirender_ke_komponen(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets/'.$this->asset->id.'/handovers/create');

        $html = $response->getContent();

        $this->assertStringContainsString('Ruang ICU', $html);
        $this->assertStringContainsString('Baik', $html);
        $this->assertStringContainsString('Aktif', $html);
    }

    public function test_nilai_terpilih_mengikuti_data_aset(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets/'.$this->asset->id.'/handovers/create');

        $html = $response->getContent();

        // initialValue diisi dari data aset sehingga dropdown menampilkan nilai sekarang.
        $this->assertStringContainsString('initialValue: &quot;'.$this->asset->location_id.'&quot;', $html);
        $this->assertStringContainsString('initialValue: &quot;'.$this->asset->condition_id.'&quot;', $html);
        $this->assertStringContainsString('initialValue: &quot;'.$this->asset->status_id.'&quot;', $html);
    }

    public function test_store_serah_terima_tetap_berjalan_dengan_field_tersebut(): void
    {
        $to = User::create([
            'name' => 'Perawat Baru',
            'nama_lengkap' => 'Perawat Baru',
            'nip' => 'NIP-NEW',
            'username' => 'perawat.baru',
            'email' => 'perawat.baru@example.test',
            'password' => 'rahasia123',
            'role_id' => Role::firstOrCreate(
                ['name' => 'user'],
                ['display_name' => 'Pengguna', 'description' => 'test']
            )->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->post('/fixed-assets/'.$this->asset->id.'/handovers', [
                'to_user_id' => $to->id,
                'handover_date' => '2026-12-04',
                'location_id' => $this->asset->location_id,
                'condition_id' => $this->asset->condition_id,
                'status_id' => $this->asset->status_id,
                'notes' => 'Uji serah terima',
            ]);

        $response->assertRedirect();

        $this->assertSame($to->id, $this->asset->refresh()->pic_user_id);
        $this->assertDatabaseHas('asset_handovers', [
            'fixed_asset_id' => $this->asset->id,
            'to_user_id' => $to->id,
        ]);
    }
}
