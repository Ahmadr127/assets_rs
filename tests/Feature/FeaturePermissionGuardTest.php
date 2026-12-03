<?php

namespace Tests\Feature;

use App\Models\FixedAsset;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Permission baru dipisah dari `manage_fixed_assets`:
 * - `manage_pic_mapping` + `menu_pic_mapping` untuk Mapping PIC
 * - `manage_asset_handovers` + `menu_asset_handovers` untuk Serah Terima
 *
 * Yang diuji di sini adalah sambungan permission ke route dan sidebar, bukan
 * logika bisnis fitur (sudah dicakup test lain).
 */
class FeaturePermissionGuardTest extends TestCase
{
    use RefreshDatabase;

    private FixedAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->asset = FixedAsset::create([
            'kode' => 'AST-PERM-1',
            'nama_fixed_asset' => 'Monitor Izin',
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeUser(string $username, array $permissions, string $roleName = 'operator'): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['display_name' => ucfirst($roleName), 'description' => 'test']
        );

        $ids = collect($permissions)->map(fn (string $name) => Permission::firstOrCreate(
            ['name' => $name],
            ['display_name' => $name, 'description' => 'test']
        )->id)->all();

        $role->permissions()->syncWithoutDetaching($ids);

        return User::create([
            'name' => $username,
            'nama_lengkap' => $username,
            'nip' => 'NIP-'.str()->upper(str()->random(6)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
        ]);
    }

    /**
     * @return list<string>
     */
    private function middlewareOf(string $routeName): array
    {
        $route = Route::getRoutes()->getByName($routeName);

        $this->assertNotNull($route, "Route {$routeName} tidak terdaftar.");

        return $route->gatherMiddleware();
    }

    public function test_route_mapping_pic_memakai_permission_khusus(): void
    {
        foreach (['pic-aliases.index', 'pic-aliases.edit', 'pic-aliases.update', 'pic-aliases.apply'] as $name) {
            $this->assertContains(
                'permission:manage_pic_mapping',
                $this->middlewareOf($name),
                "Route {$name} tidak memakai permission:manage_pic_mapping."
            );
        }
    }

    public function test_route_serah_terima_memakai_permission_khusus(): void
    {
        foreach ([
            'fixed-assets.handovers.index',
            'fixed-assets.handovers.create',
            'fixed-assets.handovers.store',
            'handovers.show',
            'handovers.print',
            'handovers.attachment',
        ] as $name) {
            $this->assertContains(
                'permission:manage_asset_handovers',
                $this->middlewareOf($name),
                "Route {$name} tidak memakai permission:manage_asset_handovers."
            );
        }
    }

    public function test_manage_fixed_assets_saja_tidak_cukup_untuk_mapping_pic_dan_handover(): void
    {
        $operator = $this->makeUser('operator.aset', ['manage_fixed_assets']);

        $this->actingAs($operator)->get('/pic-aliases')->assertForbidden();
        $this->actingAs($operator)->get('/fixed-assets/'.$this->asset->id.'/handovers')->assertForbidden();
        $this->actingAs($operator)->get('/fixed-assets/'.$this->asset->id.'/handovers/create')->assertForbidden();

        // Permission aset lama tetap berjalan.
        $this->actingAs($operator)->get('/fixed-assets')->assertOk();
    }

    public function test_admin_pemegang_permission_baru_bisa_mengakses(): void
    {
        $admin = $this->makeUser('admin.izin', [
            'manage_fixed_assets',
            'manage_pic_mapping',
            'manage_asset_handovers',
            'menu_fixed_assets',
            'menu_pic_mapping',
            'menu_asset_handovers',
            'view_dashboard',
        ], 'admin');

        $this->actingAs($admin)->get('/pic-aliases')->assertOk();
        $this->actingAs($admin)->get('/fixed-assets/'.$this->asset->id.'/handovers')->assertOk();
        $this->actingAs($admin)->get('/fixed-assets/'.$this->asset->id.'/handovers/create')->assertOk();
    }

    public function test_user_tanpa_permission_tidak_melihat_menu_baru_di_sidebar(): void
    {
        $operator = $this->makeUser('operator.menu', [
            'manage_fixed_assets',
            'menu_fixed_assets',
        ]);

        $response = $this->actingAs($operator)->get('/fixed-assets/'.$this->asset->id);

        $response->assertOk();
        $response->assertDontSee('Mapping PIC');
        $response->assertDontSee('Serah Terima');
    }

    public function test_user_dengan_permission_melihat_menu_baru_di_sidebar(): void
    {
        $admin = $this->makeUser('admin.menu', [
            'manage_fixed_assets',
            'manage_pic_mapping',
            'manage_asset_handovers',
            'menu_fixed_assets',
            'menu_pic_mapping',
            'menu_asset_handovers',
            'view_dashboard',
        ], 'admin');

        $response = $this->actingAs($admin)->get('/fixed-assets/'.$this->asset->id);

        $response->assertOk();
        $response->assertSee('Mapping PIC');
        $response->assertSee('Serah Terima');
    }

    public function test_tamu_diarahkan_ke_login_untuk_route_baru(): void
    {
        $this->get('/pic-aliases')->assertRedirect('/login');
        $this->get('/fixed-assets/'.$this->asset->id.'/handovers')->assertRedirect('/login');
    }
}
