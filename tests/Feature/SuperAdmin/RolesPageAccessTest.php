<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RolesPageAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_roles_page(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) =>
                $page->component('SuperAdminRoles')
            );
    }

    public function test_guest_cannot_view_roles_page(): void
    {
        $this->get('/super-admin/roles')
            ->assertRedirect('/login');
    }

    public function test_admin_cannot_view_roles_page(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/roles')
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_hr_cannot_view_roles_page(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::HR,
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/roles')
            ->assertRedirect(route('hr.dashboard'));
    }

    public function test_regular_user_cannot_view_roles_page(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/roles')
            ->assertRedirect(route('user.dashboard'));
    }

    public function test_admin_cannot_access_roles_page_as_json(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/roles')
            ->assertForbidden();
    }
}
