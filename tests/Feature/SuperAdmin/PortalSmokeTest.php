<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_pages_are_accessible(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $pages = [
            '/super-admin/dashboard',
            '/super-admin/users',
            '/super-admin/roles',
            '/super-admin/security',
            '/super-admin/audit-logs',
            '/super-admin/system-health',
            '/super-admin/system-settings',
            '/super-admin/modules',
        ];

        foreach ($pages as $page) {
            $this->actingAs($actor)
                ->get($page)
                ->assertOk();
        }
    }

    public function test_super_admin_apis_return_successful_json(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $apis = [
            '/super-admin/api/dashboard',
            '/super-admin/api/security',
            '/super-admin/api/audit-logs',
            '/super-admin/api/system-health',
            '/super-admin/api/system-settings',
            '/super-admin/api/modules',
        ];

        foreach ($apis as $api) {
            $this->actingAs($actor)
                ->getJson($api)
                ->assertOk()
                ->assertJsonStructure(['data']);
        }
    }

    public function test_regular_user_cannot_access_super_admin_pages(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/dashboard')
            ->assertRedirect(route(UserRole::User->dashboardRouteName()));

        $this->actingAs($actor)
            ->getJson('/super-admin/api/modules')
            ->assertForbidden();
    }

    public function test_module_overview_contains_all_six_modules(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/modules')
            ->assertOk()
            ->assertJsonCount(6, 'data.modules');
    }
}
