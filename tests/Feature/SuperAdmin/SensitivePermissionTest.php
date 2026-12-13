<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SensitivePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_cannot_delegate_sensitive_permissions(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        foreach ([
            'view_security_center',
            'view_audit_logs',
            'view_system_health',
            'view_system_settings',
        ] as $permission) {
            $this->actingAs($superAdmin)
                ->patchJson('/super-admin/api/roles/permissions', [
                    'role' => 'admin',
                    'permission' => $permission,
                    'allowed' => true,
                    'reason' => 'Security regression verification',
                ])
                ->assertUnprocessable();
        }
    }

    public function test_legacy_overrides_cannot_unlock_sensitive_pages(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $permissions = [
            'view_security_center' => 'security',
            'view_audit_logs' => 'audit-logs',
            'view_system_health' => 'system-health',
            'view_system_settings' => 'system-settings',
        ];

        foreach ($permissions as $permission => $route) {
            DB::table('role_permission_overrides')->insert([
                'role' => 'admin',
                'permission' => $permission,
                'allowed' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs($admin)
                ->get("/super-admin/{$route}")
                ->assertForbidden();

            $this->actingAs($admin)
                ->getJson("/super-admin/api/{$route}")
                ->assertForbidden();
        }
    }

    public function test_module_overview_remains_delegatable(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        DB::table('role_permission_overrides')->insert([
            'role' => 'admin',
            'permission' => 'view_module_overview',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/super-admin/modules')
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/super-admin/api/modules')
            ->assertOk();
    }
}
