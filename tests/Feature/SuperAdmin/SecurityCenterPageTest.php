<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityCenterPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_security_center(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/security')
            ->assertOk()
            ->assertInertia(fn (Assert $page) =>
                $page->component('SuperAdminSecurity')
            );
    }

    public function test_guest_cannot_view_security_center(): void
    {
        $this->get('/super-admin/security')
            ->assertRedirect('/login');
    }

    public function test_admin_cannot_view_security_center(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/security')
            ->assertForbidden();
    }

    public function test_hr_cannot_view_security_center(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::HR,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/security')
            ->assertForbidden();
    }

    public function test_user_cannot_view_security_center(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/security')
            ->assertForbidden();
    }
}
