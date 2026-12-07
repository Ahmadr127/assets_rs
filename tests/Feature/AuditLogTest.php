<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit log otomatis: seluruh event Eloquent created/updated/deleted
 * tercatat, termasuk pelaku dan nilai lama/baru.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_perubahan_model_tercatat_otomatis_dengan_pelaku(): void
    {
        $user = User::factory()->create([
            'username' => 'auditor',
            'nama_lengkap' => 'Auditor',
        ]);

        $this->actingAs($user);

        $location = Location::create(['name' => 'Gudang Audit']);
        $location->update(['name' => 'Gudang Audit Baru']);
        $location->delete();

        $logs = AuditLog::query()
            ->where('auditable_type', Location::class)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $logs);
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('event')->all());
        $this->assertSame($user->id, $logs[0]->user_id);
        $this->assertSame($location->id, (int) $logs[0]->auditable_id);
        $this->assertSame('Gudang Audit', $logs[0]->new_values['name']);
        $this->assertSame('Gudang Audit', $logs[1]->old_values['name']);
        $this->assertSame('Gudang Audit Baru', $logs[1]->new_values['name']);
        $this->assertSame('Gudang Audit Baru', $logs[2]->old_values['name']);
        $this->assertNull($logs[2]->new_values);

        // Audit log tidak boleh mengaudit dirinya sendiri.
        $this->assertSame(
            0,
            AuditLog::query()->where('auditable_type', AuditLog::class)->count()
        );
    }

    public function test_password_dan_token_tidak_disimpan_di_audit_log(): void
    {
        $user = User::create([
            'name' => 'User Rahasia',
            'nama_lengkap' => 'User Rahasia',
            'username' => 'user.rahasia',
            'email' => 'user.rahasia@example.test',
            'password' => 'password-sangat-rahasia',
        ]);

        $log = AuditLog::query()
            ->where('auditable_type', User::class)
            ->where('auditable_id', (string) $user->id)
            ->where('event', 'created')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('[REDACTED]', $log->new_values['password']);
        $this->assertStringNotContainsString('password-sangat-rahasia', json_encode($log->new_values));
    }

    public function test_perubahan_tanpa_user_tetap_tercatat(): void
    {
        $location = Location::create(['name' => 'Gudang Command']);

        $log = AuditLog::query()
            ->where('auditable_type', Location::class)
            ->where('auditable_id', (string) $location->id)
            ->where('event', 'created')
            ->latest('id')
            ->firstOrFail();

        $this->assertNull($log->user_id);
        $this->assertSame('Gudang Command', $log->new_values['name']);
    }

    public function test_perubahan_permission_role_tercatat(): void
    {
        $permission = Permission::create([
            'name' => 'audit.test.permission',
            'display_name' => 'Audit Test',
            'description' => 'test',
        ]);

        $role = Role::create([
            'name' => 'audit-test-role',
            'display_name' => 'Audit Test Role',
        ]);

        app(RoleService::class)->update($role, [
            'name' => $role->name,
            'display_name' => 'Audit Test Role Baru',
            'description' => null,
            'permissions' => [$permission->id],
        ]);

        $log = AuditLog::query()
            ->where('auditable_type', Role::class)
            ->where('auditable_id', (string) $role->id)
            ->where('event', 'updated')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame([$permission->id], $log->new_values['permissions']);
        $this->assertSame([], $log->old_values['permissions']);
    }
}
