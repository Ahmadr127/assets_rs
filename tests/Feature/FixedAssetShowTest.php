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
 * Regresi tampilan halaman detail aset:
 * - PIC hanya muncul satu kali (tidak duplikat).
 * - Umur aset berupa bilangan bulat, bukan pecahan float dari Carbon 3.
 */
class FixedAssetShowTest extends TestCase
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
        $location = Location::firstOrCreate(['name' => 'Ruang ICU']);
        $condition = AssetCondition::firstOrCreate(['slug' => 'baik'], ['name' => 'Baik']);
        $status = AssetStatus::firstOrCreate(['slug' => 'aktif'], ['name' => 'Aktif']);

        return FixedAsset::create(array_merge([
            'kode' => 'AST-SHOW-1',
            'nama_fixed_asset' => 'Monitor Uji',
            'location_id' => $location->id,
            'condition_id' => $condition->id,
            'status_id' => $status->id,
            'efektif_mulai' => now()->subDays(6)->toDateString(),
        ], $attributes));
    }

    public function test_umur_aset_bulat_bukan_pecahan(): void
    {
        $asset = $this->makeAsset(['efektif_mulai' => now()->subDays(6)->toDateString()]);

        $this->assertSame('6 hari', $asset->age_display);
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d+/', $asset->age_display);
    }

    public function test_umur_aset_memakai_satuan_yang_sesuai(): void
    {
        $kasus = [
            '0 hari' => now(),
            '29 hari' => now()->subDays(29),
            '1 bln' => now()->subDays(30),
            '2 bln' => now()->subMonths(2),
            '1 thn' => now()->subYear(),
            '2 thn 3 bln' => now()->subYears(2)->subMonths(3),
        ];

        foreach ($kasus as $harapan => $tanggal) {
            $asset = new FixedAsset(['efektif_mulai' => $tanggal]);
            $this->assertSame($harapan, $asset->age_display, 'Umur untuk '.$tanggal->toDateString());
        }
    }

    public function test_umur_aset_kosong_dan_masa_depan(): void
    {
        $this->assertSame('-', (new FixedAsset)->age_display);

        $asset = new FixedAsset(['efektif_mulai' => now()->addDays(10)]);
        $this->assertSame('0 hari', $asset->age_display);
    }

    public function test_halaman_detail_menampilkan_pic_hanya_sekali(): void
    {
        $pic = User::create([
            'name' => 'Siti Aminah',
            'nama_lengkap' => 'Siti Aminah',
            'nip' => 'NIP-PIC',
            'username' => 'siti.aminah',
            'email' => 'siti.aminah@example.test',
            'password' => 'rahasia123',
            'role_id' => Role::firstOrCreate(
                ['name' => 'user'],
                ['display_name' => 'Pengguna', 'description' => 'test']
            )->id,
        ]);

        $asset = $this->makeAsset([
            'pic_user_id' => $pic->id,
            'pic' => 'Siti Aminah',
        ]);

        $response = $this->actingAs($this->admin)->get('/fixed-assets/'.$asset->id);

        $response->assertOk();

        $html = $response->getContent();

        // Label PIC pada blok detail hanya boleh muncul sekali.
        $this->assertSame(1, preg_match_all('/>\s*PIC\s*</', $html));

        // Nama PIC tidak diulang di baris lain.
        $this->assertSame(1, substr_count($html, 'Siti Aminah'));
    }

    public function test_halaman_detail_tidak_menampilkan_umur_pecahan(): void
    {
        $asset = $this->makeAsset(['efektif_mulai' => now()->subDays(6)->toDateString()]);

        $response = $this->actingAs($this->admin)->get('/fixed-assets/'.$asset->id);

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('6 hari', $html);
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d+\s*hari/', $html);
    }
}
