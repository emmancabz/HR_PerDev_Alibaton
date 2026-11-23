<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserDirectoryAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_super_admin_directory(): void
    {
        $this->getJson('/super-admin/api/users')
            ->assertUnauthorized();
    }

    public function test_super_admin_can_view_accounts_without_sensitive_fields(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $employee = User::factory()->create([
            'role' => UserRole::User,
            'name' => 'Directory Test Employee',
        ]);

        $response = $this->actingAs($superAdmin)
            ->getJson('/super-admin/api/users')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $response->assertJsonFragment([
            'id' => $employee->id,
            'name' => 'Directory Test Employee',
        ]);

        $response->assertDontSee('totp_secret')
            ->assertDontSee('password_recovery_email')
            ->assertDontSee('remember_token')
            ->assertDontSee('password', false);
    }

    public function test_other_roles_cannot_access_super_admin_directory(): void
    {
        foreach ([UserRole::Admin, UserRole::HR, UserRole::User] as $role) {
            $account = User::factory()->create(['role' => $role]);

            $this->actingAs($account)
                ->getJson('/super-admin/api/users')
                ->assertStatus(403);
        }
    }
}
