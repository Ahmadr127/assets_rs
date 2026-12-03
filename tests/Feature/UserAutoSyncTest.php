<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\AuthService;
use App\Services\UserSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Sinkronisasi user tanpa command line:
 * - JIT saat login: user baru di sistem-user langsung bisa masuk.
 * - Tombol "Sinkronkan" di halaman Users untuk menarik seluruh user.
 *
 * Koneksi `shared` diganti ke SQLite sementara agar test tidak pernah membaca
 * atau menulis ke database sistem-user yang sebenarnya.
 */
class UserAutoSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $sharedDbPath;

    protected function setUp(): void
    {
        parent::setUp();

        // Database "sistem-user" tiruan.
        $this->sharedDbPath = tempnam(sys_get_temp_dir(), 'shared_').'.sqlite';
        touch($this->sharedDbPath);

        config([
            'database.connections.shared' => [
                'driver' => 'sqlite',
                'database' => $this->sharedDbPath,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'users.enabled' => true,
            'users.jit_enabled' => true,
            'users.unavailable_cooldown' => 60,
        ]);

        DB::purge('shared');

        $this->createSourceSchema();
    }

    protected function tearDown(): void
    {
        DB::purge('shared');

        if (is_file($this->sharedDbPath)) {
            @unlink($this->sharedDbPath);
        }

        parent::tearDown();
    }

    private function createSourceSchema(): void
    {
        $schema = DB::connection('shared')->getSchemaBuilder();

        $schema->create('units', function ($table) {
            $table->id();
            $table->string('kode_unit');
            $table->string('nama_unit');
            $table->text('deskripsi_unit')->nullable();
            $table->string('status_unit')->default('aktif');
        });

        $schema->create('users', function ($table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('nip')->nullable();
            $table->string('username');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('unit_id')->nullable();
        });
    }

    private function seedSourceUser(array $attributes = []): int
    {
        return (int) DB::connection('shared')->table('users')->insertGetId(array_merge([
            'nama_lengkap' => 'Perawat Baru',
            'nip' => 'NIP-SRC-1',
            'username' => 'perawat.baru',
            'email' => 'perawat.baru@sistem-user.test',
            'password' => Hash::make('rahasia-sistem-user'),
            'unit_id' => null,
        ], $attributes));
    }

    private function makeAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin', 'description' => 'test']
        );

        $role->permissions()->syncWithoutDetaching(
            collect(['manage_users', 'view_dashboard'])->map(fn (string $name) => Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'description' => 'test']
            ))->pluck('id')->all()
        );

        return User::create([
            'name' => 'Admin Uji',
            'nama_lengkap' => 'Admin Uji',
            'nip' => 'NIP-ADM',
            'username' => 'admin.uji',
            'email' => 'admin.uji@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
        ]);
    }

    public function test_user_baru_di_sistem_user_bisa_langsung_login(): void
    {
        $sourceId = $this->seedSourceUser();

        $response = $this->post('/login', [
            'login' => 'perawat.baru',
            'password' => 'rahasia-sistem-user',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        // User tersalin ke tabel lokal dengan ID yang sama seperti sumber.
        $user = User::find($sourceId);
        $this->assertNotNull($user);
        $this->assertSame('Perawat Baru', $user->nama_lengkap);
        $this->assertSame('perawat.baru', $user->username);
        $this->assertSame('user', $user->role?->name);
        $this->assertNotNull($user->synced_at);

        // Hash dari sumber dipakai apa adanya, sehingga login berikutnya lokal.
        $this->assertTrue(Hash::check('rahasia-sistem-user', $user->password));
    }

    public function test_user_tidak_dikenal_tetap_ditolak(): void
    {
        $this->seedSourceUser();

        $this->post('/login', [
            'login' => 'tidak.ada',
            'password' => 'apa-saja',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_password_salah_ditolak_walau_user_ada_di_sumber(): void
    {
        $sourceId = $this->seedSourceUser();

        $this->post('/login', [
            'login' => 'perawat.baru',
            'password' => 'password-salah',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
        // Tidak ada baris baru yang tersalin: percobaan gagal tidak meninggalkan user.
        $this->assertSame(0, User::where('username', 'perawat.baru')->count());
    }

    public function test_sumber_mati_tidak_menggagalkan_login_user_lokal(): void
    {
        $lokal = User::create([
            'name' => 'User Lokal',
            'nama_lengkap' => 'User Lokal',
            'nip' => 'NIP-LOKAL',
            'username' => 'user.lokal',
            'email' => 'user.lokal@example.test',
            'password' => 'rahasia123',
            'role_id' => Role::firstOrCreate(
                ['name' => 'user'],
                ['display_name' => 'User', 'description' => 'test']
            )->id,
        ]);

        // Arahkan koneksi shared ke file yang tidak ada.
        config(['database.connections.shared.database' => '/tidak/ada/db.sqlite']);
        DB::purge('shared');

        $result = app(AuthService::class)->attempt([
            'login' => $lokal->username,
            'password' => 'rahasia123',
        ]);

        $this->assertSame($lokal->id, $result->id);
        $this->assertTrue(auth()->check());
    }

    public function test_login_tidak_menimpa_password_lokal_yang_sudah_ada(): void
    {
        // User sumber sengaja memakai ID berbeda dari baris lokal.
        $this->seedSourceUser(['id' => 999]);

        // User sudah ada lokal dengan password berbeda (password lokal menang).
        $lokal = User::create([
            'name' => 'Perawat Baru',
            'nama_lengkap' => 'Perawat Baru',
            'nip' => 'NIP-SRC-1',
            'username' => 'perawat.baru',
            'email' => 'perawat.baru@sistem-user.test',
            'password' => 'password-lokal',
            'role_id' => Role::firstOrCreate(
                ['name' => 'user'],
                ['display_name' => 'User', 'description' => 'test']
            )->id,
        ]);

        $hashLokal = $lokal->refresh()->password;

        $this->post('/login', [
            'login' => 'perawat.baru',
            'password' => 'password-lokal',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame($hashLokal, User::find($lokal->id)->password);
        $this->assertSame(1, User::where('username', 'perawat.baru')->count());
        // Baris sumber tidak ikut tersalin karena user sudah ada lokal.
        $this->assertNull(User::find(999));
    }

    public function test_password_lokal_yang_tidak_dikenal_diganti_hash_sumber_setelah_login_berhasil(): void
    {
        $sourceId = $this->seedSourceUser();

        // Simulasi sisa sinkronisasi lama: baris lokal ada dengan password acak
        // (hash dari string acak) sehingga tidak ada yang bisa login dengannya.
        $lokal = User::create([
            'name' => 'Perawat Baru',
            'nama_lengkap' => 'Perawat Baru',
            'nip' => 'NIP-SRC-1',
            'username' => 'perawat.baru',
            'email' => 'perawat.baru@sistem-user.test',
            'password' => str()->random(32),
            'role_id' => Role::firstOrCreate(
                ['name' => 'user'],
                ['display_name' => 'User', 'description' => 'test']
            )->id,
        ]);

        $this->assertFalse(Hash::check('rahasia-sistem-user', $lokal->refresh()->password));

        $this->post('/login', [
            'login' => 'perawat.baru',
            'password' => 'rahasia-sistem-user',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        // Hash sumber disalin, sehingga login berikutnya tidak perlu db_user.
        $this->assertTrue(Hash::check('rahasia-sistem-user', User::find($lokal->id)->password));
        $this->assertSame(1, User::where('username', 'perawat.baru')->count());
    }

    public function test_tombol_sinkronkan_menarik_seluruh_user(): void
    {
        $unitId = DB::connection('shared')->table('units')->insertGetId([
            'kode_unit' => 'U-ICU',
            'nama_unit' => 'ICU',
            'status_unit' => 'aktif',
        ]);

        $this->seedSourceUser(['unit_id' => $unitId, 'username' => 'satu']);
        $this->seedSourceUser(['username' => 'dua', 'email' => 'dua@example.test']);
        $this->seedSourceUser(['username' => 'tiga', 'email' => 'tiga@example.test']);

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->post('/users/sync');

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $this->assertSame(3, User::whereNotNull('synced_at')->count());
        $this->assertSame(1, Unit::where('kode_unit', 'U-ICU')->count());

        // Sinkronisasi kedua tidak membuat duplikat.
        $this->actingAs($admin)->post('/users/sync')->assertSessionHas('success');
        $this->assertSame(3, User::whereNotNull('synced_at')->count());
    }

    public function test_tombol_sinkronkan_gagal_dengan_pesan_jelas_bila_sumber_mati(): void
    {
        config(['database.connections.shared.database' => '/tidak/ada/db.sqlite']);
        DB::purge('shared');

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->post('/users/sync');

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('error');
    }

    public function test_sinkronisasi_bisa_dinonaktifkan_lewat_config(): void
    {
        config(['users.enabled' => false]);

        $this->seedSourceUser();

        $this->expectException(ValidationException::class);

        app(AuthService::class)->attempt([
            'login' => 'perawat.baru',
            'password' => 'rahasia-sistem-user',
        ]);
    }

    public function test_jit_tidak_dipanggil_untuk_user_lokal_yang_sudah_ada(): void
    {
        $admin = $this->makeAdmin();

        // Sumber sengaja diarahkan ke tempat tak ada; login lokal harus tetap sukses.
        config(['database.connections.shared.database' => '/tidak/ada/db.sqlite']);
        DB::purge('shared');

        $this->post('/login', [
            'login' => $admin->username,
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_sumber_mati_hanya_dicoba_sekali_dalam_masa_tenggang(): void
    {
        config(['users.unavailable_cooldown' => 300]);

        // Sumber diarahkan ke tempat tak ada.
        config(['database.connections.shared.database' => '/tidak/ada/db.sqlite']);
        DB::purge('shared');

        // Percobaan pertama: gagal menghubungi sumber, lalu cooldown dipasang.
        $this->post('/login', [
            'login' => 'perawat.baru',
            'password' => 'apa-saja',
        ])->assertSessionHasErrors('login');

        $this->assertTrue(Cache::has('users-sync:source-unavailable'));
        $this->assertFalse(app(UserSyncService::class)->available());

        // Selama cooldown, sumber tidak disentuh lagi.
        $this->assertNull(app(UserSyncService::class)->sourceUser('perawat.baru'));
    }

    public function test_login_dibatasi_throttle(): void
    {
        $this->seedSourceUser();

        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', [
                'login' => 'perawat.baru',
                'password' => 'password-salah',
            ])->assertSessionHasErrors('login');
        }

        // Percobaan ke-11 harus ditolak oleh throttle, bukan oleh validasi.
        $this->post('/login', [
            'login' => 'perawat.baru',
            'password' => 'password-salah',
        ])->assertStatus(429);
    }
}
