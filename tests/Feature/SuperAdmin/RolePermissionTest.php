<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_access_governance_pages(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $this->actingAs($superAdmin)
            ->get('/super-admin/modules')
            ->assertOk();

        $this->actingAs($superAdmin)
            ->getJson('/super-admin/api/roles/permissions')
            ->assertOk();
    }

    public function test_admin_is_denied_governance_access_by_default(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($admin)
            ->get('/super-admin/modules')
            ->assertForbidden();

        $this->actingAs($admin)
            ->getJson('/super-admin/api/modules')
            ->assertForbidden();
    }

    public function test_permission_override_allows_admin_to_view_module_overview(): void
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

    public function test_admin_cannot_modify_role_permissions(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($admin)
            ->patchJson('/super-admin/api/roles/permissions', [
                'role' => 'admin',
                'permission' => 'view_module_overview',
                'allowed' => true,
                'reason' => 'Unauthorized change attempt',
            ])
            ->assertForbidden();
    }

    public function test_super_admin_permission_cannot_be_revoked(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $this->actingAs($superAdmin)
            ->patchJson('/super-admin/api/roles/permissions', [
                'role' => 'super_admin',
                'permission' => 'view_module_overview',
                'allowed' => false,
                'reason' => 'Attempt to revoke protected access',
            ])
            ->assertUnprocessable();
    }
}
