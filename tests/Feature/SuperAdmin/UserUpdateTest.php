<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Updated Employee',
            'email' => 'updated.employee@example.com',
            'department' => 'Information Technology',
            'position' => 'IT Specialist',
        ], $overrides);
    }

    public function test_super_admin_can_update_account_details(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $originalPassword = $target->password;

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}",
                $this->payload()
            )
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Employee')
            ->assertJsonPath('data.department', 'Information Technology');

        $target->refresh();

        $this->assertSame('updated.employee@example.com', $target->email);
        $this->assertSame('IT Specialist', $target->position);
        $this->assertSame($originalPassword, $target->password);
        $this->assertSame(UserRole::User, $target->role);
    }

    public function test_guest_cannot_update_account(): void
    {
        $target = User::factory()->create();

        $this->patchJson(
            "/super-admin/api/users/{$target->id}",
            $this->payload()
        )->assertUnauthorized();
    }

    public function test_regular_user_cannot_update_account(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $target = User::factory()->create();

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}",
                $this->payload()
            )
            ->assertForbidden();
    }

    public function test_super_admin_account_cannot_be_edited(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$admin->id}",
                $this->payload()
            )
            ->assertForbidden();
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create();
        $existing = User::factory()->create();

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}",
                $this->payload(['email' => strtoupper($existing->email)])
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_archived_account_cannot_be_edited(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create([
            'archived_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}",
                $this->payload()
            )
            ->assertUnprocessable();
    }

    public function test_role_and_password_cannot_be_changed_through_edit_endpoint(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $originalPassword = $target->password;

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}",
                $this->payload([
                    'role' => 'super_admin',
                    'password' => 'unauthorized-password',
                ])
            )
            ->assertOk();

        $target->refresh();

        $this->assertSame(UserRole::User, $target->role);
        $this->assertSame($originalPassword, $target->password);
    }
}
