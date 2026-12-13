<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserAccessChangeTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $status = 'Inactive'): array
    {
        return [
            'status' => $status,
            'reason' => 'Approved administrative access change.',
        ];
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);
    }

    public function test_super_admin_can_deactivate_account_and_revoke_sessions(): void
    {
        $actor = $this->superAdmin();

        $target = User::factory()->create([
            'role' => UserRole::User,
            'pnd_access_status' => 'Active',
        ]);

        DB::table('sessions')->insert([
            'id' => 'test-session-target-001',
            'user_id' => $target->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => '',
            'last_activity' => time(),
        ]);

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/access",
                $this->payload()
            )
            ->assertOk()
            ->assertJsonPath('data.status', 'Inactive')
            ->assertJsonPath('data.changed', true);

        $this->assertSame('Inactive', $target->fresh()->pnd_access_status);

        $this->assertDatabaseMissing('sessions', [
            'id' => 'test-session-target-001',
        ]);
    }

    public function test_super_admin_can_reactivate_account(): void
    {
        $actor = $this->superAdmin();

        $target = User::factory()->create([
            'role' => UserRole::User,
            'pnd_access_status' => 'Inactive',
        ]);

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/access",
                $this->payload('Active')
            )
            ->assertOk()
            ->assertJsonPath('data.status', 'Active');

        $this->assertSame('Active', $target->fresh()->pnd_access_status);
    }

    public function test_guest_cannot_change_access(): void
    {
        $target = User::factory()->create();

        $this->patchJson(
            "/super-admin/api/users/{$target->id}/access",
            $this->payload()
        )->assertUnauthorized();
    }

    public function test_regular_user_cannot_change_access(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $target = User::factory()->create();

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/access",
                $this->payload()
            )
            ->assertForbidden();
    }

    public function test_super_admin_account_is_protected(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$actor->id}/access",
                $this->payload()
            )
            ->assertForbidden();
    }

    public function test_reason_is_required(): void
    {
        $actor = $this->superAdmin();
        $target = User::factory()->create();

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/access",
                ['status' => 'Inactive']
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    public function test_archived_account_cannot_change_access(): void
    {
        $actor = $this->superAdmin();

        $target = User::factory()->create([
            'archived_at' => now(),
        ]);

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/access",
                $this->payload()
            )
            ->assertUnprocessable();
    }

    public function test_repeated_status_does_not_count_as_change(): void
    {
        $actor = $this->superAdmin();

        $target = User::factory()->create([
            'pnd_access_status' => 'Inactive',
        ]);

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/access",
                $this->payload()
            )
            ->assertOk()
            ->assertJsonPath('data.changed', false);
    }
}
