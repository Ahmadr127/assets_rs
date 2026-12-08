<?php

namespace Tests\Feature;

use App\Models\AssetCondition;
use App\Models\AssetHandover;
use App\Models\AssetStatus;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * API aset, serah terima, dan user (HTTP Basic username + password).
 *
 * Yang diuji: bentuk response, filter, permission, dan efek samping serah
 * terima (PIC aset berpindah). Logika bisnis serah terima sendiri sudah
 * dicakup test web; di sini fokus pada kontrak API-nya.
 */
class ApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Unit $unit;

    private FixedAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrator', 'description' => 'test']
        );

        $role->permissions()->syncWithoutDetaching(
            collect(['manage_fixed_assets', 'manage_asset_handovers', 'manage_users', 'view_dashboard'])
                ->map(fn (string $name) => Permission::firstOrCreate(
                    ['name' => $name],
                    ['display_name' => $name, 'description' => 'test']
                )->id)->all()
        );

        $this->unit = Unit::create([
            'kode_unit' => 'U-01',
            'nama_unit' => 'Radiologi',
            'status_unit' => 'aktif',
        ]);

        $this->admin = User::create([
            'name' => 'Admin Api',
            'nama_lengkap' => 'Admin Api',
            'nip' => 'NIP-API-1',
            'username' => 'admin.api',
            'email' => 'admin.api@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
            'unit_id' => $this->unit->id,
        ]);

        $location = Location::firstOrCreate(['name' => 'Gedung A']);
        $status = AssetStatus::firstOrCreate(['name' => 'Aktif']);
        $condition = AssetCondition::firstOrCreate(['name' => 'Baik']);
        $type = AssetType::firstOrCreate(['name' => 'Elektronik']);

        $this->asset = FixedAsset::create([
            'kode' => 'AST-API-1',
            'nama_fixed_asset' => 'Monitor Pasien',
            'location_id' => $location->id,
            'status_id' => $status->id,
            'condition_id' => $condition->id,
            'asset_type_id' => $type->id,
            'nilai_awal' => 1500000,
            'efektif_mulai' => '2024-01-15',
            'taksiran_umur' => 5,
            'pic' => 'PIC Lama',
        ]);
    }

    /**
     * Header HTTP Basic: username + password pada setiap request.
     *
     * @return array<string, string>
     */
    private function basicHeaders(User $user, string $password = 'rahasia123'): array
    {
        return [
            'Authorization' => 'Basic '.base64_encode($user->username.':'.$password),
        ];
    }

    private function makeUser(string $username, array $permissions, ?int $unitId = null): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'role-'.$username],
            ['display_name' => $username, 'description' => 'test']
        );

        $role->permissions()->syncWithoutDetaching(
            collect($permissions)->map(fn (string $name) => Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'description' => 'test']
            )->id)->all()
        );

        return User::create([
            'name' => $username,
            'nama_lengkap' => $username,
            'nip' => 'NIP-'.str()->upper(str()->random(6)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
            'unit_id' => $unitId,
        ]);
    }

    public function test_me_mengembalikan_profil_dengan_autentikasi_basic(): void
    {
        $response = $this->getJson('/api/me', $this->basicHeaders($this->admin));

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.username', 'admin.api');
        $response->assertJsonPath('data.unit', 'Radiologi');
        $response->assertJsonStructure(['data' => ['id', 'nama_lengkap', 'username', 'unit']]);
    }

    public function test_autentikasi_basic_gagal_dengan_password_salah(): void
    {
        $response = $this->getJson('/api/me', $this->basicHeaders($this->admin, 'salah'));

        $response->assertStatus(401);
        $response->assertJsonPath('success', false);
    }

    public function test_endpoint_terlindungi_menolak_tanpa_kredensial(): void
    {
        $this->getJson('/api/assets')->assertStatus(401);
        $this->getJson('/api/handovers')->assertStatus(401);
        $this->getJson('/api/users')->assertStatus(401);
    }

    public function test_daftar_aset_memuat_kolom_tabel_yang_diminta(): void
    {
        $response = $this->getJson('/api/assets', $this->basicHeaders($this->admin));

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.0.no', 1);
        $response->assertJsonPath('data.0.kode', 'AST-API-1');
        $response->assertJsonPath('data.0.nama_asset', 'Monitor Pasien');
        $response->assertJsonPath('data.0.tipe', 'Elektronik');
        $response->assertJsonPath('data.0.lokasi', 'Gedung A');
        $response->assertJsonPath('data.0.status', 'Aktif');
        $response->assertJsonPath('data.0.kondisi', 'Baik');
        $response->assertJsonPath('data.0.pic', 'PIC Lama');
        $response->assertJsonPath('data.0.efektif_mulai', '2024-01-15');
        $response->assertJsonPath('data.0.taksiran_umur', 5);

        // Nilai Awal dikirim sebagai angka agar mudah dipakai konsumen.
        $this->assertSame(1500000.0, (float) $response->json('data.0.nilai_awal'));

        $response->assertJsonStructure(['meta' => ['current_page', 'per_page', 'total', 'last_page']]);
    }

    public function test_daftar_aset_bisa_difilter_dan_dicari(): void
    {
        FixedAsset::create(['kode' => 'AST-LAIN', 'nama_fixed_asset' => 'Kursi Tunggu']);

        $headers = $this->basicHeaders($this->admin);

        $this->getJson('/api/assets?q=Monitor', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kode', 'AST-API-1');

        $this->getJson('/api/assets?q=Kursi', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.kode', 'AST-LAIN');
    }

    public function test_daftar_aset_per_tipe_hanya_mengembalikan_tipe_itu(): void
    {
        $type = AssetType::create(['name' => 'F/A PERALATAN KOMPUTER']);
        $computer = FixedAsset::create([
            'kode' => 'AST-KOMP-1',
            'nama_fixed_asset' => 'PC Rakit',
            'asset_type_id' => $type->id,
        ]);

        $headers = $this->basicHeaders($this->admin);

        // Kunci bisa slug, nama tanpa prefiks, atau kata kunci unik.
        foreach (['komputer', 'peralatan-komputer', 'PERALATAN KOMPUTER'] as $key) {
            $this->getJson('/api/assets/tipe/'.$key, $headers)
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('meta.asset_type.id', $type->id)
                ->assertJsonPath('meta.asset_type.name', 'F/A PERALATAN KOMPUTER')
                ->assertJsonPath('data.0.id', $computer->id)
                ->assertJsonPath('data.0.tipe', 'F/A PERALATAN KOMPUTER');
        }

        // Tipe lain tidak ikut terbawa.
        $this->getJson('/api/assets', $headers)->assertJsonPath('meta.total', 2);
    }

    public function test_detail_aset_per_tipe_menolak_aset_tipe_lain(): void
    {
        $type = AssetType::create(['name' => 'F/A PERALATAN KOMPUTER']);
        $computer = FixedAsset::create([
            'kode' => 'AST-KOMP-2',
            'nama_fixed_asset' => 'Laptop',
            'asset_type_id' => $type->id,
        ]);

        $headers = $this->basicHeaders($this->admin);

        $this->getJson('/api/assets/tipe/komputer/'.$computer->id, $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $computer->id)
            ->assertJsonPath('data.tipe', 'F/A PERALATAN KOMPUTER');

        $this->getJson('/api/assets/tipe/komputer/'.$this->asset->id, $headers)
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_tipe_ambigu_dan_tidak_dikenal_menghasilkan_404(): void
    {
        AssetType::create(['name' => 'F/A PERALATAN MEDIS']);
        AssetType::create(['name' => 'F/A PERALATAN UMUM DAN KANTOR']);

        $headers = $this->basicHeaders($this->admin);

        $this->getJson('/api/assets/tipe/peralatan', $headers)->assertNotFound();
        $this->getJson('/api/assets/tipe/tidak-ada', $headers)->assertNotFound();
    }

    public function test_detail_aset_memuat_relasi_dan_pic(): void
    {
        $this->asset->update(['pic_user_id' => $this->admin->id, 'pic' => 'Admin Api']);

        $response = $this->getJson('/api/assets/'.$this->asset->id, $this->basicHeaders($this->admin));

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->asset->id);
        $response->assertJsonPath('data.nama_asset', 'Monitor Pasien');
        $response->assertJsonPath('data.pic_user.id', $this->admin->id);
        $response->assertJsonPath('data.pic_user.unit', 'Radiologi');
        $response->assertJsonPath('data.vendor', null);
        $response->assertJsonStructure(['data' => ['deskripsi', 'serial_number', 'harus_dicek_fisik', 'handover_terakhir']]);
    }

    public function test_detail_aset_tidak_ditemukan_404(): void
    {
        $this->getJson('/api/assets/999999', $this->basicHeaders($this->admin))->assertStatus(404);
    }

    public function test_daftar_user_dan_unit_untuk_serah_terima(): void
    {
        $this->makeUser('pic.baru', ['manage_users'], $this->unit->id);

        $headers = $this->basicHeaders($this->admin);

        $this->getJson('/api/users', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['id', 'nama_lengkap', 'nip', 'username', 'unit', 'unit_id']]]);

        $this->getJson('/api/users?q=pic.baru', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.username', 'pic.baru');

        $this->getJson('/api/units', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.nama_unit', 'Radiologi');
    }

    public function test_buat_serah_terima_memindahkan_pic_aset(): void
    {
        $newPic = $this->makeUser('pic.penerima', ['manage_users'], $this->unit->id);

        $response = $this->postJson(
            '/api/assets/'.$this->asset->id.'/handovers',
            [
                'to_user_id' => $newPic->id,
                'handover_date' => '2026-01-20',
                'notes' => 'Serah terima lewat API',
            ],
            $this->basicHeaders($this->admin)
        );

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.to.user_id', $newPic->id);
        $response->assertJsonPath('data.to.nama', 'pic.penerima');

        // Nomor dokumen mengikuti format BAST/YYYY/0001.
        $this->assertMatchesRegularExpression('#^BAST/2026/\d{4}$#', $response->json('data.document_number'));

        $this->asset->refresh();
        $this->assertSame($newPic->id, $this->asset->pic_user_id);
        $this->assertSame('pic.penerima', $this->asset->pic);

        $this->assertDatabaseHas('asset_handovers', [
            'fixed_asset_id' => $this->asset->id,
            'to_user_id' => $newPic->id,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_perubahan_lewat_api_tercatat_di_audit_log(): void
    {
        $newPic = $this->makeUser('pic.audit', ['manage_users'], $this->unit->id);

        $this->postJson(
            '/api/assets/'.$this->asset->id.'/handovers',
            [
                'to_user_id' => $newPic->id,
                'handover_date' => '2026-01-21',
            ],
            $this->basicHeaders($this->admin)
        )->assertStatus(201);

        $handoverLog = AuditLog::query()
            ->where('auditable_type', AssetHandover::class)
            ->where('event', 'created')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($this->admin->id, $handoverLog->user_id);
        $this->assertSame($this->asset->id, (int) $handoverLog->new_values['fixed_asset_id']);
        $this->assertSame($newPic->id, (int) $handoverLog->new_values['to_user_id']);

        $assetLog = AuditLog::query()
            ->where('auditable_type', FixedAsset::class)
            ->where('auditable_id', (string) $this->asset->id)
            ->where('event', 'updated')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($this->admin->id, $assetLog->user_id);
        $this->assertSame($newPic->id, (int) $assetLog->new_values['pic_user_id']);
        $this->assertSame('pic.audit', $assetLog->new_values['pic']);
    }

    public function test_buat_serah_terima_validasi_input(): void
    {
        $response = $this->postJson(
            '/api/assets/'.$this->asset->id.'/handovers',
            [],
            $this->basicHeaders($this->admin)
        );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['to_user_id', 'handover_date']);
    }

    public function test_riwayat_serah_terima_per_aset_dan_detail(): void
    {
        $newPic = $this->makeUser('pic.riwayat', ['manage_users'], $this->unit->id);

        $this->postJson(
            '/api/assets/'.$this->asset->id.'/handovers',
            ['to_user_id' => $newPic->id, 'handover_date' => '2026-02-01'],
            $this->basicHeaders($this->admin)
        )->assertStatus(201);

        $handover = AssetHandover::firstOrFail();
        $headers = $this->basicHeaders($this->admin);

        $this->getJson('/api/assets/'.$this->asset->id.'/handovers', $headers)
            ->assertOk()
            ->assertJsonPath('data.asset.id', $this->asset->id)
            ->assertJsonPath('data.handovers.0.document_number', $handover->document_number);

        $this->getJson('/api/handovers/'.$handover->id, $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $handover->id)
            ->assertJsonPath('data.asset.id', $this->asset->id)
            ->assertJsonPath('data.from.nama', 'PIC Lama');

        $this->getJson('/api/handovers', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $handover->id);

        $this->getJson('/api/handovers?user_id='.$newPic->id, $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_permission_api_ditegakkan(): void
    {
        // Hanya boleh aset: tidak bisa membuat serah terima.
        $operator = $this->makeUser('operator.api', ['manage_fixed_assets']);

        $headers = $this->basicHeaders($operator);

        $this->getJson('/api/assets', $headers)->assertOk();
        $this->getJson('/api/handovers', $headers)->assertStatus(403);
        $this->getJson('/api/users', $headers)->assertStatus(403);

        $this->postJson('/api/assets/'.$this->asset->id.'/handovers', [
            'to_user_id' => $this->admin->id,
            'handover_date' => '2026-01-01',
        ], $headers)->assertStatus(403);
    }

    public function test_opsi_serah_terima_mengembalikan_master_data(): void
    {
        $this->getJson('/api/handover-options', $this->basicHeaders($this->admin))
            ->assertOk()
            ->assertJsonPath('data.locations.0.name', 'Gedung A')
            ->assertJsonPath('data.conditions.0.name', 'Baik')
            ->assertJsonPath('data.statuses.0.name', 'Aktif');
    }
}
