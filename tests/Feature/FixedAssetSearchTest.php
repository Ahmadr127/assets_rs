<?php

namespace Tests\Feature;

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
 * Halaman /fixed-assets memakai satu input pencarian teks bebas (`q`) untuk
 * nama asset, lokasi, PIC, dan asset number — bukan dropdown per kolom.
 */
class FixedAssetSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin', 'description' => 'test']
        );

        $role->permissions()->syncWithoutDetaching(
            collect(['manage_fixed_assets', 'view_dashboard'])->map(fn (string $name) => Permission::firstOrCreate(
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

    private function search(string $term): array
    {
        $response = $this->actingAs($this->admin)->get('/fixed-assets?q='.urlencode($term));

        $response->assertOk();

        return $this->names($response->viewData('fixedAssets'));
    }

    public function test_halaman_index_memakai_satu_input_pencarian(): void
    {
        $response = $this->actingAs($this->admin)->get('/fixed-assets');

        $response->assertOk();

        $html = $response->getContent();

        // Satu input teks pencarian biasa.
        $this->assertStringContainsString('name="q"', $html);

        // Dropdown per-kolom untuk nama/kode/asset number/lokasi sudah tidak ada.
        // Komponen filter-dropdown menaruh nama field di konfigurasi Alpine,
        // bukan di atribut <input name="...">.
        preg_match_all("/filterDropdown\(\{\s*name:\s*'([^']+)'/", $html, $matches);
        $filterNames = $matches[1];

        foreach (['nama_fixed_asset', 'kode', 'asset_number', 'location_id'] as $field) {
            $this->assertNotContains($field, $filterNames, "Filter dropdown {$field} seharusnya sudah dihapus.");
        }

        // Filter kategorikal tetap tersedia.
        foreach (['asset_type_id', 'status_id', 'condition_id', 'pic_status'] as $field) {
            $this->assertContains($field, $filterNames);
        }
    }

    public function test_pencarian_mencakup_nama_aset_dan_kode(): void
    {
        $this->makeAsset(['nama_fixed_asset' => 'Ventilator Dewasa', 'kode' => 'AST-VENT-1']);
        $this->makeAsset(['nama_fixed_asset' => 'Monitor Pasien', 'kode' => 'AST-MON-1']);

        $this->assertSame(['Ventilator Dewasa'], $this->search('ventilator'));
        $this->assertSame(['Monitor Pasien'], $this->search('AST-MON-1'));
    }

    public function test_pencarian_mencakup_lokasi_master(): void
    {
        $icu = Location::firstOrCreate(['name' => 'Ruang ICU']);
        $rawat = Location::firstOrCreate(['name' => 'Rawat Inap']);

        $this->makeAsset(['nama_fixed_asset' => 'Aset ICU', 'location_id' => $icu->id]);
        $this->makeAsset(['nama_fixed_asset' => 'Aset Rawat', 'location_id' => $rawat->id]);

        $this->assertSame(['Aset ICU'], $this->search('icu'));
    }

    public function test_pencarian_mencakup_lokasi_teks_legacy(): void
    {
        $this->makeAsset(['nama_fixed_asset' => 'Aset Legacy Lokasi', 'lokasi' => 'Gudang Lama']);
        $this->makeAsset(['nama_fixed_asset' => 'Aset Lain']);

        $this->assertSame(['Aset Legacy Lokasi'], $this->search('gudang'));
    }

    public function test_pencarian_mencakup_pic_teks_dan_user_terhubung(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'user'],
            ['display_name' => 'Pengguna', 'description' => 'test']
        );

        $unit = Unit::create(['kode_unit' => 'U-ICU', 'nama_unit' => 'ICU', 'status_unit' => 'aktif']);

        $pic = User::create([
            'name' => 'Siti Aminah',
            'nama_lengkap' => 'Siti Aminah',
            'nip' => 'NIP-PIC-1',
            'username' => 'siti.aminah',
            'email' => 'siti.aminah@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
            'unit_id' => $unit->id,
        ]);

        $this->makeAsset([
            'nama_fixed_asset' => 'Aset Punya PIC User',
            'pic_user_id' => $pic->id,
            'pic' => 'Siti Aminah',
        ]);

        $this->makeAsset([
            'nama_fixed_asset' => 'Aset PIC Teks Lama',
            'pic' => 'Zr. Legacy',
        ]);

        // Lewat relasi user (nama_lengkap).
        $this->assertSame(['Aset Punya PIC User'], $this->search('Siti Aminah'));

        // Lewat kolom teks legacy.
        $this->assertSame(['Aset PIC Teks Lama'], $this->search('Zr. Legacy'));

        // Lewat username user terhubung.
        $this->assertSame(['Aset Punya PIC User'], $this->search('siti.aminah'));
    }

    public function test_pencarian_mencakup_asset_number(): void
    {
        $this->makeAsset([
            'nama_fixed_asset' => 'Aset Asset Number',
            'asset_number' => 'FAPUK/1655/03257/PO/LOG/11/2026',
        ]);
        $this->makeAsset(['nama_fixed_asset' => 'Aset Tanpa Nomor']);

        $this->assertSame(['Aset Asset Number'], $this->search('03257'));
    }

    public function test_pencarian_tidak_peka_huruf_besar_kecil(): void
    {
        $this->makeAsset(['nama_fixed_asset' => 'KIEV METAL CABINET']);

        $this->assertSame(['KIEV METAL CABINET'], $this->search('kiev metal'));
        $this->assertSame(['KIEV METAL CABINET'], $this->search('KIEV'));
    }

    public function test_pencarian_tetap_menghormati_filter_kategorikal(): void
    {
        $aktif = AssetStatus::firstOrCreate(['slug' => 'aktif'], ['name' => 'Aktif']);
        $maintenance = AssetStatus::firstOrCreate(['slug' => 'maintenance'], ['name' => 'Maintenance']);

        $this->makeAsset([
            'nama_fixed_asset' => 'Monitor Aktif',
            'status_id' => $aktif->id,
        ]);
        $this->makeAsset([
            'nama_fixed_asset' => 'Monitor Maintenance',
            'status_id' => $maintenance->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets?q=monitor&status_id='.$maintenance->id);

        $response->assertOk();
        $this->assertSame(['Monitor Maintenance'], $this->names($response->viewData('fixedAssets')));
    }

    public function test_pencarian_kosong_menampilkan_semua_aset(): void
    {
        $this->makeAsset(['nama_fixed_asset' => 'Aset A']);
        $this->makeAsset(['nama_fixed_asset' => 'Aset B']);

        $response = $this->actingAs($this->admin)->get('/fixed-assets?q=');

        $response->assertOk();
        $this->assertSame(['Aset A', 'Aset B'], $this->names($response->viewData('fixedAssets')));
    }

    public function test_pencarian_tanpa_hasil_tidak_error(): void
    {
        $this->makeAsset(['nama_fixed_asset' => 'Aset A']);

        $this->assertSame([], $this->search('tidak-ada-yang-cocok-xyz'));
    }

    public function test_query_string_pencarian_terbawa_ke_pagination(): void
    {
        $type = AssetType::firstOrCreate(['name' => 'Peralatan Medis']);

        $this->makeAsset([
            'nama_fixed_asset' => 'Monitor Satu',
            'asset_type_id' => $type->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->get('/fixed-assets?q=monitor&asset_type_id='.$type->id);

        $response->assertOk();

        $paginator = $response->viewData('fixedAssets');
        $this->assertStringContainsString('q=monitor', $paginator->url(2));
    }
}
